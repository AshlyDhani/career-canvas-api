<?php

use App\Domains\Candidate\Models\CandidateProfile;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('returns an empty profile scaffold for a new candidate', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->getJson('/api/candidate/profile')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.headline', null)
        ->assertJsonStructure(['data' => ['id', 'user_id', 'skills', 'contact' => ['name', 'email', 'phone']]]);
});

it('upserts the profile including the private contact block', function () {
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/candidate/profile', [
        'headline' => 'Senior Laravel Engineer',
        'skills' => ['PHP', 'Laravel', 'PostgreSQL'],
        'availability' => '1 month',
        'contact' => [
            'name' => 'Tendai Moyo',
            'email' => 'tendai@example.com',
            'phone' => '+263 77 123 4567',
        ],
    ])->assertOk()
        ->assertJsonPath('data.headline', 'Senior Laravel Engineer')
        ->assertJsonPath('data.skills', ['PHP', 'Laravel', 'PostgreSQL'])
        ->assertJsonPath('data.contact.email', 'tendai@example.com');

    $profile = CandidateProfile::where('user_id', $user->id)->firstOrFail();
    expect($profile->contact_email)->toBe('tendai@example.com');
});

it('rejects a salary max below the salary min', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->putJson('/api/candidate/profile', [
        'salary_min' => 3000,
        'salary_max' => 1000,
    ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('does not leak contact columns through default model serialization', function () {
    $profile = CandidateProfile::factory()->create();

    // The hidden guarantee that the public resource relies on.
    expect($profile->toArray())
        ->not->toHaveKey('contact_email')
        ->not->toHaveKey('contact_phone');
});
