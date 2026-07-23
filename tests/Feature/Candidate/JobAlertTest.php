<?php

use App\Domains\Candidate\Models\JobAlert;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('creates a per-hub job alert', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/job-alerts', [
        'hub' => 'remote',
        'keywords' => 'laravel',
        'filters' => ['category' => 'Technology', 'level' => 'Senior'],
        'frequency' => 'weekly',
    ])->assertCreated()
        ->assertJsonPath('data.hub', 'remote')
        ->assertJsonPath('data.frequency', 'weekly')
        ->assertJsonPath('data.filters.category', 'Technology');
});

it('rejects an invalid hub or frequency', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/job-alerts', ['hub' => 'zimbabwe', 'frequency' => 'hourly'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');

    $this->postJson('/api/candidate/job-alerts', ['hub' => 'atlantis'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('updates and deletes only the owner’s alert', function () {
    $owner = User::factory()->candidate()->create();
    $alert = JobAlert::factory()->for($owner)->create();

    Sanctum::actingAs(User::factory()->candidate()->create());
    $this->putJson("/api/candidate/job-alerts/{$alert->id}", ['is_active' => false])->assertNotFound();

    Sanctum::actingAs($owner);
    $this->putJson("/api/candidate/job-alerts/{$alert->id}", ['is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);
    $this->deleteJson("/api/candidate/job-alerts/{$alert->id}")->assertOk();
    expect(JobAlert::find($alert->id))->toBeNull();
});
