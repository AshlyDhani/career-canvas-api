<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lets an employer create and read their company profile', function () {
    $user = User::factory()->employer()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/employer/profile', [
        'company_name' => 'Sunrise Mining Ltd',
        'description' => 'A Harare-based mining group.',
        'website' => 'https://sunrise.co.zw',
        'contact_email' => 'jobs@sunrise.co.zw',
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.company_name', 'Sunrise Mining Ltd')
        ->assertJsonPath('data.verification_status', 'pending')
        ->assertJsonPath('data.is_verified', false);

    $this->getJson('/api/employer/profile')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'Sunrise Mining Ltd');
});

it('never leaks the embed token in the profile payload', function () {
    $user = User::factory()->employer()->create();
    EmployerProfile::factory()->withEmbedToken()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->getJson('/api/employer/profile')
        ->assertOk()
        ->assertJsonMissingPath('data.embed_token');
});

it('forbids a second profile per employer', function () {
    $user = User::factory()->employer()->create();
    EmployerProfile::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson('/api/employer/profile', ['company_name' => 'Dupe Co'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('blocks candidates from the employer dashboard', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->getJson('/api/employer/profile')->assertStatus(403)
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('blocks the employer dashboard without a token', function () {
    $this->getJson('/api/employer/profile')->assertStatus(401)
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});
