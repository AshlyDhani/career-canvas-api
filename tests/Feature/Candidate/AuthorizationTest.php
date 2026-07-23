<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('blocks unauthenticated access to candidate endpoints', function () {
    $this->getJson('/api/candidate/profile')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('forbids an employer from the candidate area', function () {
    Sanctum::actingAs(User::factory()->employer()->create());

    $this->getJson('/api/candidate/profile')
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'FORBIDDEN');

    $this->postJson('/api/candidate/cvs', ['title' => 'X', 'template_key' => 'ats-classic'])
        ->assertStatus(403);
});

it('allows a candidate through', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->getJson('/api/candidate/profile')->assertOk();
});
