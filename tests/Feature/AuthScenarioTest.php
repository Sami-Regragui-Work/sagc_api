<?php

beforeEach(function () {
    config(['jwt.secret' => 'testing-only-jwt-secret-for-phpunit']);
});

test('8-step auth and account scenario', function () {
    // Protected route without a token -> 401. Checked first: simulated
    // requests share one app instance, and the JWT guard keeps the token
    // issued by register/login, so a later tokenless call would still
    // look authenticated in tests (real HTTP requests do not share state).
    $this->getJson('/api/me')->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthorized');

    // 1. Register -> 201 + token
    $register = $this->postJson('/api/register', [
        'username' => 'johndoe',
        'email' => 'john@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);
    $register->assertCreated()
        ->assertJsonPath('message', 'Account created successfully')
        ->assertJsonPath('user.username', 'johndoe')
        ->assertJsonStructure(['token', 'user']);

    // Duplicate registration is rejected.
    $this->postJson('/api/register', [
        'username' => 'johndoe',
        'email' => 'john@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertUnprocessable();

    // 2. Login with wrong credentials -> 401, then correct -> 200 + token
    $this->postJson('/api/login', [
        'email' => 'john@example.com',
        'password' => 'wrong-password',
    ])->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials');

    $login = $this->postJson('/api/login', [
        'email' => 'john@example.com',
        'password' => 'password123',
    ]);
    $login->assertOk()
        ->assertJsonPath('message', 'Login successful')
        ->assertJsonPath('type', 'bearer');
    $token = $login->json('token');
    $auth = ['Authorization' => "Bearer {$token}"];

    // 3. Fetch profile
    $this->getJson('/api/me', $auth)->assertOk()
        ->assertJsonPath('message', 'Profile fetched successfully')
        ->assertJsonPath('user.email', 'john@example.com');

    // 4. Update profile
    $this->patchJson('/api/me', ['first_name' => 'John', 'city' => 'Salé'], $auth)
        ->assertOk()
        ->assertJsonPath('message', 'Profile updated successfully')
        ->assertJsonPath('user.first_name', 'John');

    // 5. Change password (wrong current password first)
    $this->patchJson('/api/me/password', [
        'current_password' => 'not-the-password',
        'new_password' => 'newpassword456',
        'new_password_confirmation' => 'newpassword456',
    ], $auth)->assertUnprocessable()
        ->assertJsonPath('message', 'Current password is incorrect');

    $this->patchJson('/api/me/password', [
        'current_password' => 'password123',
        'new_password' => 'newpassword456',
        'new_password_confirmation' => 'newpassword456',
    ], $auth)->assertOk()
        ->assertJsonPath('message', 'Password updated successfully');

    // 6. Old password no longer works, new one does
    $this->postJson('/api/login', [
        'email' => 'john@example.com',
        'password' => 'password123',
    ])->assertUnauthorized();

    $token = $this->postJson('/api/login', [
        'email' => 'john@example.com',
        'password' => 'newpassword456',
    ])->assertOk()->json('token');
    $auth = ['Authorization' => "Bearer {$token}"];

    // 7. Refresh, then logout blacklists the token
    $refreshed = $this->postJson('/api/refresh', [], $auth);
    $refreshed->assertOk()
        ->assertJsonPath('message', 'Token refreshed successfully')
        ->assertJsonPath('type', 'bearer');
    $token = $refreshed->json('token');
    $auth = ['Authorization' => "Bearer {$token}"];

    // Simulate a fresh HTTP request: simulated requests share one app
    // instance, and the JWT guard still holds the pre-refresh token, so
    // without this logout would blacklist that token instead of the
    // refreshed one sent in the Authorization header.
    app('tymon.jwt')->unsetToken();
    auth()->forgetGuards();

    $this->postJson('/api/logout', [], $auth)->assertOk()
        ->assertJsonPath('message', 'Logout successfull');
    $this->getJson('/api/me', $auth)->assertUnauthorized();

    // 8. Log in again and delete the account
    $token = $this->postJson('/api/login', [
        'email' => 'john@example.com',
        'password' => 'newpassword456',
    ])->assertOk()->json('token');

    $this->deleteJson('/api/me', [], ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('message', 'Account deleted successfully');

    $this->assertDatabaseMissing('users', ['email' => 'john@example.com']);
    $this->postJson('/api/login', [
        'email' => 'john@example.com',
        'password' => 'newpassword456',
    ])->assertUnauthorized();
});
