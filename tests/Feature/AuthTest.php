<?php

use App\Domains\Shared\Enums\Role;
use App\Models\User;

it('registers a candidate and returns a bearer token', function () {
    $response = $this->postJson('/api/auth/register', [
        'name' => 'Tanaka Moyo',
        'email' => 'tanaka@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.email', 'tanaka@example.com')
        ->assertJsonPath('data.user.role', 'candidate')
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['user' => ['id', 'name', 'email', 'role'], 'token']]);

    expect(User::where('email', 'tanaka@example.com')->exists())->toBeTrue();
    // Password must never be echoed back.
    $response->assertJsonMissingPath('data.user.password');
});

it('lets a user register as an employer', function () {
    $this->postJson('/api/auth/register', [
        'name' => 'Acme Recruiter',
        'email' => 'hr@acme.co.zw',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'role' => 'employer',
    ])->assertCreated()->assertJsonPath('data.user.role', 'employer');
});

it('rejects self-assigning the admin role', function () {
    $this->postJson('/api/auth/register', [
        'name' => 'Sneaky',
        'email' => 'sneaky@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'role' => 'admin',
    ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('rejects duplicate email registration', function () {
    User::factory()->create(['email' => 'dupe@example.com']);

    $this->postJson('/api/auth/register', [
        'name' => 'Dupe',
        'email' => 'dupe@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('logs in with valid credentials and returns a token', function () {
    User::factory()->create([
        'email' => 'jane@example.com',
        'password' => 'Password123!',
    ]);

    $this->postJson('/api/auth/login', [
        'email' => 'jane@example.com',
        'password' => 'Password123!',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['user' => ['id', 'email', 'role'], 'token']]);
});

it('rejects login with a wrong password', function () {
    User::factory()->create([
        'email' => 'jane@example.com',
        'password' => 'Password123!',
    ]);

    $this->postJson('/api/auth/login', [
        'email' => 'jane@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('returns the authenticated user from /api/me', function () {
    $user = User::factory()->admin()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.role', Role::Admin->value);
});

it('blocks /api/me without a token', function () {
    $this->getJson('/api/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('revokes the token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

    // The token row is deleted — the real revocation guarantee.
    expect($user->tokens()->count())->toBe(0);

    // The AuthManager singleton memoised the user during the logout request
    // (in production each request is a fresh container); forget the guard so
    // the next request re-resolves and proves the revoked token is rejected.
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/me')->assertStatus(401);
});
