<?php

use App\Domains\Candidate\Models\ApplicationTracker;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('walks an application through the full pipeline', function () {
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);

    $id = $this->postJson('/api/candidate/applications', [
        'job_title' => 'Backend Engineer',
        'company_name' => 'Fintech Co',
        'hub' => 'zimbabwe',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'saved')
        ->assertJsonPath('data.applied_at', null)
        ->json('data.id');

    // Saved → Applied stamps applied_at automatically.
    $this->putJson("/api/candidate/applications/{$id}", ['status' => 'applied'])
        ->assertOk()
        ->assertJsonPath('data.status', 'applied');
    expect(ApplicationTracker::find($id)->applied_at)->not->toBeNull();

    foreach (['interview', 'offer', 'rejected'] as $stage) {
        $this->putJson("/api/candidate/applications/{$id}", ['status' => $stage])
            ->assertOk()
            ->assertJsonPath('data.status', $stage);
    }
});

it('filters tracker entries by status', function () {
    $user = User::factory()->candidate()->create();
    ApplicationTracker::factory()->for($user)->create(['status' => 'saved']);
    ApplicationTracker::factory()->for($user)->create(['status' => 'interview']);
    Sanctum::actingAs($user);

    $this->getJson('/api/candidate/applications?status=interview')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'interview');
});

it('rejects an invalid status', function () {
    $user = User::factory()->candidate()->create();
    $entry = ApplicationTracker::factory()->for($user)->create();
    Sanctum::actingAs($user);

    $this->putJson("/api/candidate/applications/{$entry->id}", ['status' => 'ghosted'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('requires a job title when adding to the tracker', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/applications', ['company_name' => 'X'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});
