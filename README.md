# 🔐 SAGC API — Authentication System and Profile Management

A RESTful API built with **Laravel 12** providing JWT-based authentication, OAuth 2.0 sign-in, and user profile management. It is the backend for the [sagc_vue](https://github.com/Sami-Regragui-Work/sagc_vue) Vue frontend — start this API first, then the frontend (see [Frontend Pairing](#frontend-pairing-sagc_vue)).

---

## 📋 Table of Contents

-   [Overview](#overview)
-   [Key Features](#key-features)
-   [Technologies Used](#technologies-used)
-   [Architecture & Data Model](#architecture--data-model)
-   [Project Structure](#project-structure)
-   [Getting Started](#getting-started)
-   [Frontend Pairing (sagc_vue)](#frontend-pairing-sagc_vue)
-   [Special / Unusual Parts](#special--unusual-parts)
-   [API Endpoints](#api-endpoints)
-   [Verification](#verification)
-   [Testing](#testing)
-   [Troubleshooting](#troubleshooting)
-   [Author](#author)
-   [License](#license)

---

## <div id="overview">🎯 Overview</div>

SAGC API is a single-resource Laravel application: everything revolves around the `User` account. A client registers or logs in (with email/password or via OAuth), receives a signed JWT, and then reads, updates, or deletes its own profile by sending that token as a Bearer credential. There are no roles, no admin area, and no other domain resources in the codebase.

**Main objectives:**

-   Stateless authentication with JWT (register, login, refresh, logout).
-   OAuth 2.0 sign-in through Laravel Socialite, ending in the same JWT.
-   Self-service profile management (personal details, password change, account deletion).
-   Interactive API documentation served by Swagger UI.

---

## <div id="key-features">🛠 Key Features</div>

**1. Email/Password Authentication (JWT)**

-   Registration with a unique `username` (max 50 chars), unique `email`, and a confirmed password of at least 8 characters; a DiceBear avatar URL seeded with the username is generated automatically.
-   Login returns a Bearer JWT (`tymon/jwt-auth`, HS256); invalid credentials return `401`.
-   Token refresh and logout (logout blacklists the token; the blacklist is enabled in `config/jwt.php`).
-   Token lifetime is 60 minutes by default (`JWT_TTL`), refreshable within 20,160 minutes / 14 days (`JWT_REFRESH_TTL`).
-   Unauthenticated calls to protected routes return a JSON `401 {"message": "Unauthorized"}` (custom exception renderer in `bootstrap/app.php`).

**2. OAuth 2.0 Sign-In**

-   `GET /api/auth/<provider>/redirect` starts a stateless Socialite flow with `openid`, `email`, and `profile` scopes and an account picker (`prompt=select_account`).
-   The callback finds or creates the user by email, stores `oauth_provider`/`oauth_id`, marks the email verified, and redirects to the frontend at `http://localhost:8080/` with `token` and `user` query parameters (this frontend URL is hard-coded in the OAuth controller).

**3. Profile Management**

-   Fetch the authenticated profile (`GET /api/me`).
-   Partial update (`PATCH /api/me`) of username, email, first/last name, phone, country, address, city, postal code, birthdate, bio, and avatar URL — username/email uniqueness is enforced against other users.
-   Password change (`PATCH /api/me/password`) requiring the current password plus a confirmed new password (min 8 chars); a wrong current password returns `422`.
-   Account deletion (`DELETE /api/me`), which logs the user out and deletes the row.

**4. Avatar Proxy**

-   Public `GET /api/avatar-proxy?url=<image-url>` fetches a remote avatar server-side, caches it for one day, and serves it with `Cache-Control: public, max-age=86400`.
-   A missing URL, a failed fetch, or any exception returns an empty `204` response instead of an error.
-   See [Special / Unusual Parts](#special--unusual-parts) for why this exists and its caveats.

**5. API Documentation**

-   Swagger UI (via `darkaonline/l5-swagger`) at `/api/documentation`, backed by the committed OpenAPI file `storage/api-docs/api-docs.yaml` (YAML format, `L5_FORMAT_TO_USE_FOR_DOCS=yaml`, regeneration on request disabled).
-   The committed spec documents register, login, logout, refresh, and the `/me` routes; the OAuth 2.0 and avatar-proxy routes are not in the spec.
-   A ready-to-import Postman collection (`postman_collection.json`) covers the same auth/account endpoints: set `baseUrl`, register or login, and copy the returned token into the `token` collection variable.

**6. Validation**

-   Dedicated Form Requests (`RegisterRequest`, `LoginRequest`, `UpdateProfileRequest`, `UpdatePasswordRequest`) with custom messages for the main registration/login failures; invalid payloads return Laravel's standard `422` JSON.

> Not present in the code: password-reset endpoints (only the default `password_reset_tokens` table/config), email-verification flow, roles/permissions, file uploads, and queues/jobs (no `jobs` migration).

---

## <div id="technologies-used">💻 Technologies Used</div>

Versions below are the exact constraints from `composer.json` / `package.json`, with the locked version from `composer.lock` / `package-lock.json` where relevant.

**Backend (Composer)**

-   **PHP** `^8.2`
-   **Laravel Framework** `^12.0` (locked `v12.54.1`)
-   **tymon/jwt-auth** `^2.3` (locked `2.3.0`) — JWT authentication guard
-   **laravel/socialite** `^5.26` (locked `v5.26.1`) — OAuth 2.0
-   **darkaonline/l5-swagger** `^8.6` (locked `8.6.5`) — Swagger UI / OpenAPI
-   **laravel/tinker** `^2.10.1`
-   **MySQL** — default connection in `.env.example` (no MySQL version is pinned in the repo)

**Frontend assets in this repo (npm, only for the default welcome page)**

-   **Vite** `^7.0.7` (locked `7.3.1`) with **laravel-vite-plugin** `^2.0.0` (locked `2.1.0`)
-   **Tailwind CSS** `^4.0.0` (locked `4.2.1`) via **@tailwindcss/vite** `^4.0.0`
-   **axios** `^1.11.0`, **concurrently** `^9.0.1`

**Development / testing (Composer `require-dev`)**

-   **Pest** `^4.4` (locked `v4.4.1`) with **pest-plugin-laravel** `^4.1`
-   **Laravel Pint** `^1.24`, **Laravel Pail** `^1.2.2`, **Laravel Sail** `^1.41`, **Faker** `^1.23`, **Mockery** `^1.6`, **Collision** `^8.6`

---

## <div id="architecture--data-model">🏗️ Architecture & Data Model</div>

The app follows the standard Laravel layering, with no service/repository layer — controllers talk directly to Eloquent:

```
HTTP request
  → routes/api.php            (route + auth:api middleware for protected routes)
  → Form Request              (validation: app/Http/Requests/*)
  → API Controller            (app/Http/Controllers/Api/*)
  → Eloquent model            (app/Models/User.php)
  → UserResource              (JSON shaping: app/Http/Resources/UserResource.php)
  → JSON response
```

-   **Auth guard:** `config/auth.php` defines an `api` guard using the `jwt` driver and the Eloquent `users` provider; controllers call `Auth::shouldUse('api')`. The `User` model implements `Tymon\JWTAuth\Contracts\JWTSubject` (identifier = primary key, no custom claims).
-   **Password handling:** the `password` attribute uses Laravel's `hashed` cast, and is hidden from serialization along with `remember_token`.
-   **Responses:** auth/profile endpoints return `{ message, token?, type?, user? }`, where `user` is a `UserResource` (id, username, email, profile fields, `birthdate` as `Y-m-d`, timestamps as `Y-m-d H:i:s`, `oauth_provider`; never the password or `oauth_id`).

**Data model** — one domain table, `users`, built by five migrations, plus Laravel's default support tables. There are no Eloquent relationships, because there is only one model.

| Table | Created by | Contents |
|---|---|---|
| `users` | `0001_01_01_000000_create_users_table`, then altered | `id`, `username` (string 50, unique — renamed from `name` by `2026_03_10_125046`), `email` (unique), `email_verified_at` (nullable), `password`, `remember_token`, timestamps; profile fields from `2026_03_10_134155`: `first_name`, `last_name`, `phone`, `country`, `address`, `city`, `postal_code` (all nullable strings), `birthdate` (nullable date), `bio` (nullable text), `avatar_url` (nullable string 500); OAuth fields from `2026_04_02_161019`: `oauth_provider`, `oauth_id` (both nullable strings) |
| `password_reset_tokens` | default users migration | `email` (primary), `token`, `created_at` — unused by any endpoint |
| `sessions` | default users migration | backs `SESSION_DRIVER=database` |
| `cache`, `cache_locks` | `0001_01_01_000001_create_cache_table` | back `CACHE_STORE=database` (also stores the JWT blacklist and cached avatars) |

> Note: `.env.example` sets `QUEUE_CONNECTION=database`, but there is no `jobs` table migration and no job classes — do not rely on queued work.

---

## <div id="project-structure">📁 Project Structure</div>

```
📦 sagc_api
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/
│   │   │   │   ├── AuthController.php         # register / login / logout / refresh
│   │   │   │   ├── AvatarProxyController.php  # cached remote-avatar proxy
│   │   │   │   ├── (OAuth controller)     # Socialite redirect + callback
│   │   │   │   └── ProfileController.php      # me / update / password / delete
│   │   │   └── Controller.php
│   │   ├── Requests/                          # Login, Register, UpdateProfile, UpdatePassword
│   │   └── Resources/
│   │       └── UserResource.php               # public user JSON shape
│   ├── Models/
│   │   └── User.php                           # sole model, implements JWTSubject
│   └── Providers/
│       └── AppServiceProvider.php
├── bootstrap/
│   ├── app.php                                # routing, /up health check, 401 JSON renderer
│   └── providers.php
├── config/                                    # auth (jwt guard), jwt, l5-swagger, services (OAuth provider), database, …
├── database/
│   ├── factories/UserFactory.php
│   ├── migrations/                            # users, cache, username rename, profile + oauth fields
│   └── seeders/DatabaseSeeder.php             # one test user (test@example.com)
├── public/index.php
├── resources/                                 # welcome page assets (css/js/views) + l5-swagger view
├── routes/
│   ├── api.php                                # all API routes (prefixed with /api)
│   ├── console.php
│   └── web.php                                # GET / → welcome view
├── storage/api-docs/api-docs.yaml             # committed OpenAPI specification
├── tests/                                     # Pest: 8-step auth scenario + example tests
├── postman_collection.json                    # Postman collection for the auth/account endpoints
├── .env.example
├── composer.json / composer.lock
├── package.json / package-lock.json
├── phpunit.xml                                # tests run on in-memory SQLite
└── vite.config.js
```

---

## <div id="getting-started">🚀 Getting Started</div>

These steps take a fresh clone to a running API using only this README. Docker/Sail is not required.

### Prerequisites

-   **PHP `^8.2`** (check with `php -v`) with the extensions Laravel and this app need: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml` (check with `php -m`).
-   **Composer** (check with `composer --version`).
-   **MySQL** server running locally (the default in `.env.example`; no version is pinned). You need a MySQL user allowed to create/use a database.
-   **Git**.
-   **Node.js `^20.19.0 || >=22.12.0` and npm** — optional, only to build the welcome-page assets with Vite 7 (the API itself does not need Node).

### 1. Clone and install PHP dependencies

```bash
git clone https://github.com/Sami-Regragui-Work/sagc_api.git
cd sagc_api
composer install
```

### 2. Create the environment file

```bash
cp .env.example .env
```

### 3. Configure `.env`

Edit `.env` and set at least the values below. Use your own local values — the placeholders shown here are not real credentials, and `.env` must never be committed.

```env
APP_NAME=Laravel
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sagc_api
DB_USERNAME=your_mysql_user
DB_PASSWORD=your_mysql_password

SESSION_DRIVER=database
CACHE_STORE=database

L5_SWAGGER_GENERATE_ALWAYS=false
L5_FORMAT_TO_USE_FOR_DOCS=yaml

# Only needed for OAuth sign-in (see step 7); leave empty otherwise
PROVIDER_CLIENT_ID=
PROVIDER_CLIENT_SECRET=
the provider redirect URI env var="http://localhost:8000/api/auth/<provider>/callback"
```

Notes:

-   `.env.example` already defaults `DB_DATABASE=sagc_api`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, and `DB_USERNAME=root`; change the username/password to match your MySQL setup.
-   Do **not** copy a `JWT_SECRET` value from anywhere — generate your own in the next step.
-   `SESSION_DRIVER=database` and `CACHE_STORE=database` require the `sessions`/`cache` tables, which the migrations create in step 5.

### 4. Generate the application key and JWT secret

```bash
php artisan key:generate
php artisan jwt:secret
```

`key:generate` fills `APP_KEY`; `jwt:secret` fills `JWT_SECRET`, which signs every token. Both are required before login/registration will work.

### 5. Create the database and run migrations

Create the (empty) database in MySQL, using the same name as `DB_DATABASE`:

```sql
CREATE DATABASE sagc_api CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then create the tables:

```bash
php artisan migrate
```

Optionally seed one test user (`test@example.com`, factory password `password`):

```bash
php artisan db:seed
```

Seeding is not required — you can also register through the API (see [Verification](#verification)).

### 6. Link storage (standard step, optional here)

```bash
php artisan storage:link
```

No endpoint uploads or serves local files (avatars are external URLs), so this is harmless but not strictly required.

### 7. (Optional) Configure OAuth 2.0

Only needed if you want OAuth sign-in; email/password auth works without it.

1.  In the OAuth provider's developer console, create an OAuth 2.0 Web client.
2.  Add this exact authorized redirect URI: the backend OAuth callback URL (exact value in `.env.example`)
3.  Put the client ID/secret in `.env` as the provider client ID/secret env vars and keep the provider redirect URI env var matching the URI above.
4.  After a successful callback the API redirects the browser to `http://localhost:8080/?token=...&user=...`, so the [sagc_vue](https://github.com/Sami-Regragui-Work/sagc_vue) frontend (or anything listening on port 8080) must be running to receive the token. This URL is hard-coded in the OAuth controller.

### 8. (Optional) Build frontend assets

Only affects the default welcome page at `/`:

```bash
npm install
npm run build     # one-off production build
# or: npm run dev # Vite dev server with hot reload
```

### 9. Run the API (backend first)

```bash
php artisan serve
```

The API is now available at **http://localhost:8000/api**, Swagger UI at **http://localhost:8000/api/documentation**, the welcome page at **http://localhost:8000/**, and the health check at **http://localhost:8000/up**. Use `php artisan serve --port=8001` if port 8000 is taken (then update `APP_URL` and the OAuth redirect URI to match).

**Startup order for the full stack:** MySQL → this backend (`php artisan serve`, port 8000) → verify `http://localhost:8000/up` → then start the [sagc_vue](https://github.com/Sami-Regragui-Work/sagc_vue) frontend (expected on port 8080).

---

## <div id="frontend-pairing-sagc_vue">🔗 Frontend Pairing (sagc_vue)</div>

This API pairs with the Vue frontend in [Sami-Regragui-Work/sagc_vue](https://github.com/Sami-Regragui-Work/sagc_vue). The connection contract, as implemented in this codebase:

-   **API base URL:** `http://localhost:8000/api` (all routes in `routes/api.php` are served under the `/api` prefix). The frontend should point its HTTP client at this base URL in local development.
-   **Authentication:** stateless Bearer JWT — no cookies, no Sanctum, no CSRF token. The frontend obtains a token from `POST /api/register` or `POST /api/login` (JSON body, token in the JSON response), or from the OAuth flow below, then sends `Authorization: Bearer <token>` on every protected call (`/api/me`, `/api/logout`, `/api/refresh`, …). Tokens expire after 60 minutes by default and can be renewed via `POST /api/refresh`.
-   **CORS:** this repo contains **no `config/cors.php`** and no CORS middleware customization in `bootstrap/app.php`, so cross-origin behavior is whatever Laravel's framework default provides — there is no project-level allow-list of frontend origins to configure here. Because auth travels in the `Authorization` header rather than cookies, the frontend does not need credentialed (cookie) requests.
-   **OAuth sign-in handoff:** the frontend sends the browser to `the backend OAuth redirect endpoint`; after provider consent, the callback redirects the browser back to the hard-coded frontend origin **`http://localhost:8080/`** with `?token=<jwt>&user=<url-encoded JSON>` (or `?error=OAuth authentication failed`). The frontend is therefore expected to run on port **8080** locally and to read the token/user from the query string on load.
-   **Avatars:** profile payloads carry an external `avatar_url` (DiceBear for password accounts, the provider avatar URL for OAuth accounts). The frontend can load it directly or through `GET /api/avatar-proxy?url=<url-encoded avatar_url>` (see below).
-   **Startup order:** start MySQL, then this backend (`php artisan serve` → port 8000), confirm `http://localhost:8000/up` responds, and only then start sagc_vue (port 8080) following its own README. If the backend is down or on a different port, login/register and the OAuth redirect will fail from the frontend.

---

## <div id="special--unusual-parts">✨ Special / Unusual Parts</div>

Beyond the standard Laravel auth scaffolding, four things in this codebase are unusual and worth knowing before changing them:

**1. The avatar proxy (`AvatarProxyController`) — the main special part.**
`GET /api/avatar-proxy?url=...` is a public, unauthenticated endpoint that fetches an arbitrary caller-supplied image URL server-side (`Http::get`), base64-caches the body + content type for one day under `avatar_<md5(url)>` in the database cache, and re-serves it with `Cache-Control: public, max-age=86400`. Its practical purpose in the sagc_vue pairing is to display remote avatars (notably OAuth provider profile pictures, which can be blocked or rate-limited when hot-linked from another origin) through the API's own origin, with caching. Failure handling is deliberately silent: missing `url`, a non-successful upstream response, or any exception all return an empty `204` (with a `Log::warning`), so the frontend simply shows no image instead of an error. Honest caveat: as written it will fetch **any** URL a caller passes, with no allow-list, authentication, or content-type validation — that is an SSRF-shaped surface, so review/restrict it before exposing this API publicly in production.

**2. OAuth 2.0 hands the JWT to the frontend through the redirect URL.**
Instead of a code-exchange endpoint, `the OAuth controller::callback()` redirects to `http://localhost:8080/?token=<jwt>&user=<url-encoded user JSON>` — the token and the full user object travel in the query string, and the frontend origin/port is hard-coded (no `.env` variable). Accounts are matched/created by email only (`firstOrCreate` on `email`); a newly created OAuth account gets a placeholder password (`oauth-temp`, hashed by the model's `hashed` cast), a generated username like `first_last_<last 6 chars of provider account ID>`, and `email_verified_at = now()`. On failure it redirects to `http://localhost:8080/?error=OAuth authentication failed` and logs the exception.

**3. Generated DiceBear avatars on registration.**
Password registrations (and factory users) get `avatar_url = https://api.dicebear.com/7.x/avataaars/png?seed=<username>` automatically — no upload, no local file. Combined with the proxy above, avatars are always remote URLs in this system.

**4. Hand-maintained Swagger spec.**
Swagger UI is served from the committed `storage/api-docs/api-docs.yaml`, but there are **no OpenAPI annotations anywhere in `app/`** and `L5_SWAGGER_GENERATE_ALWAYS=false`. The YAML is therefore maintained by hand (and currently omits the OAuth and avatar-proxy routes); running `php artisan l5-swagger:generate` would regenerate from non-existent annotations and can overwrite it — back the file up first.

---

## <div id="api-endpoints">📡 API Endpoints</div>

Base URL: `http://localhost:8000/api`. Protected routes require the header `Authorization: Bearer <token>`.

**Public routes — no token required**

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/register` | Create an account (`username`, `email`, `password`, `password_confirmation`); returns `201` with `token` + `user` |
| POST | `/api/login` | Log in (`email`, `password`); returns `token`, `type: bearer`, `user`; `401` on bad credentials |
| GET | the OAuth redirect endpoint (see `routes/api.php`) | Redirect the browser to the provider's consent screen |
| GET | the OAuth callback endpoint (see `routes/api.php`) | OAuth callback; creates/finds the user and redirects to `http://localhost:8080/` with `token` + `user` |
| GET | `/api/avatar-proxy?url=<image-url>` | Proxy + 1-day-cache a remote avatar image; empty `204` when missing/unfetchable |

**Protected routes — `Authorization: Bearer <token>` required**

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/logout` | Invalidate (blacklist) the current token |
| POST | `/api/refresh` | Issue a new token for the current session |
| GET | `/api/me` | Get the authenticated user's profile |
| PATCH | `/api/me` | Partially update profile fields (see Key Features) |
| PATCH | `/api/me/password` | Change password (`current_password`, `new_password`, `new_password_confirmation`) |
| DELETE | `/api/me` | Log out and delete the account |

**Other routes**

| Method | Endpoint | Description |
|---|---|---|
| GET | `/` | Default Laravel welcome page |
| GET | `/up` | Laravel health check |
| GET | `/api/documentation` | Swagger UI (spec: `storage/api-docs/api-docs.yaml`) |

---

## <div id="verification">✅ Verification</div>

With `php artisan serve` running, exercise the main flow with `curl`:

**1. Health check**

```bash
curl -i http://localhost:8000/up
```

**2. Register a user** (expect `201` with a `token` and `user` object)

```bash
curl -i -X POST http://localhost:8000/api/register \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"username":"johndoe","email":"john@example.com","password":"password123","password_confirmation":"password123"}'
```

**3. Log in and capture the token**

```bash
curl -s -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email":"john@example.com","password":"password123"}'

TOKEN="paste_the_token_from_the_response_here"
```

**4. Fetch and update the profile** (expect `200` with the updated `user`)

```bash
curl -s http://localhost:8000/api/me \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"

curl -s -X PATCH http://localhost:8000/api/me \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"first_name":"John","last_name":"Doe","city":"Salé","bio":"Hello"}'
```

**5. Confirm protected routes reject missing tokens** (expect `401 {"message":"Unauthorized"}`)

```bash
curl -i http://localhost:8000/api/me -H "Accept: application/json"
```

**6. Refresh, then log out** (after logout the old token is blacklisted and `/api/me` returns `401`)

```bash
curl -s -X POST http://localhost:8000/api/refresh \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"

curl -s -X POST http://localhost:8000/api/logout \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

**7. Avatar proxy** (expect image bytes with a `Cache-Control` header; omitting `url` returns `204`)

```bash
curl -i "http://localhost:8000/api/avatar-proxy?url=https%3A%2F%2Fapi.dicebear.com%2F7.x%2Favataaars%2Fpng%3Fseed%3Djohndoe" -o avatar.png
curl -i "http://localhost:8000/api/avatar-proxy"
```

**8. Swagger UI** — open http://localhost:8000/api/documentation, call `POST /register` or `POST /login` with **Try it out**, copy the `token`, click **Authorize**, enter `Bearer <your_token>`, and the protected routes can then be tried from the browser.

**9. Full stack with the frontend** — with the backend still running, start [sagc_vue](https://github.com/Sami-Regragui-Work/sagc_vue) (expected at http://localhost:8080) and log in from the UI; for OAuth sign-in, confirm the browser returns to `http://localhost:8080/?token=...` after consent.

---

## <div id="testing">🧪 Testing</div>

Tests use Pest 4 and run against an in-memory SQLite database (configured in `phpunit.xml`), so MySQL is not needed for the test suite:

```bash
composer test
# equivalent to: php artisan config:clear && php artisan test
```

Coverage: `tests/Feature/AuthScenarioTest.php` runs the full 8-step scenario end to end — register (201, duplicate rejected), login (401 on bad credentials), `GET /me`, `PATCH /me`, password change (422 on wrong current password), re-login with the new password, token refresh + logout blacklist (the logged-out token then gets `401`), and account deletion — asserting the exact response messages and status codes at each step. The two skeleton example tests remain. `RefreshDatabase` is enabled in `tests/Pest.php`, and the scenario sets a testing-only JWT secret in `beforeEach`, so no `.env` secret is needed to run the suite. OAuth 2.0 and the avatar proxy are not covered by automated tests.

---

## <div id="troubleshooting">🛠️ Troubleshooting</div>

-   **`401 {"message":"Unauthorized"}` on protected routes** — the `Authorization: Bearer <token>` header is missing, malformed, expired (default lifetime 60 minutes — call `POST /api/refresh` within the 14-day refresh window or log in again), or the token was blacklisted by logout.
-   **`401 {"message":"Invalid credentials"}` on login** — wrong email/password pair; note OAuth-created accounts have no usable password, so they must sign in through the OAuth provider.
-   **`422` validation errors** — read the `errors` object in the response: common causes are a taken `username`/`email`, a password under 8 characters, or a missing/mismatched `password_confirmation` (same for `new_password_confirmation`).
-   **JWT errors such as "Secret is not set"** — run `php artisan jwt:secret` so `JWT_SECRET` exists in `.env`, then restart `php artisan serve`.
-   **`SQLSTATE[HY000] [1049] Unknown database`** — create the database first (step 5) or fix `DB_DATABASE` in `.env`.
-   **`SQLSTATE[HY000] [2002] Connection refused` / access denied** — MySQL is not running, or `DB_HOST`/`DB_PORT`/`DB_USERNAME`/`DB_PASSWORD` in `.env` do not match your server.
-   **"Base table or view not found" for `sessions` or `cache`** — migrations have not run against this database; run `php artisan migrate` (the database session/cache drivers depend on those tables).
-   **OAuth sign-in fails or lands on an error** — check that the provider client ID/secret env vars are set, that the authorized redirect URI in the OAuth provider's developer console exactly matches `the provider redirect URI env var` (the backend OAuth callback URL (exact value in `.env.example`)), and that sagc_vue is listening on `http://localhost:8080/` to receive the final redirect. Details are logged via `Log::error('OAuth sign-in failed: ...')` in `storage/logs/`.
-   **Frontend cannot reach the API** — confirm the backend was started first and answers at `http://localhost:8000/up`, that the frontend targets base URL `http://localhost:8000/api`, and that it sends the token as an `Authorization: Bearer` header (there is no cookie/CSRF flow). This repo ships no `config/cors.php`, so there is no project CORS allow-list to adjust; if a browser still blocks cross-origin calls in your environment, that is framework-default behavior to override explicitly rather than a setting present in this code.
-   **Swagger UI is empty or outdated** — the UI serves the committed `storage/api-docs/api-docs.yaml` (`L5_SWAGGER_GENERATE_ALWAYS=false`). There are no OpenAPI annotations in `app/`, so running `php artisan l5-swagger:generate` would regenerate the spec from annotations that do not exist and can overwrite the hand-maintained YAML — back it up before regenerating, or edit the YAML directly.
-   **Avatar proxy returns `204`** — by design when `url` is missing, the remote fetch fails, or an exception occurs; check `storage/logs/` for `Avatar proxy` warnings. Note the endpoint fetches arbitrary caller-supplied URLs without authentication — review this before exposing it publicly in production.
-   **Port 8000 already in use** — run `php artisan serve --port=8001` and update `APP_URL`, the OAuth redirect URI, and the frontend's API base URL accordingly.
-   **Config changes seem ignored** — run `php artisan config:clear` after editing `.env`.

---

## <div id="author">👤 Author</div>

Sami Regragui

Frontend companion repository: [sagc_vue](https://github.com/Sami-Regragui-Work/sagc_vue)

---

## <div id="license">📄 License</div>

MIT, as declared in `composer.json` (the Laravel skeleton license). No separate `LICENSE` file is present in this repository.

---

**Tech stack:** PHP ^8.2 | Laravel 12 | MySQL | JWT (tymon/jwt-auth) | OAuth 2.0 (Socialite) | Swagger UI (L5-Swagger) | Pest
**Goal:** A clean, stateless authentication and profile-management API for the sagc_vue frontend.
