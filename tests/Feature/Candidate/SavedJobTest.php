<?php

use App\Domains\Candidate\Models\SavedJob;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('saves a job, is idempotent, and filters by hub', function () {
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/candidate/saved-jobs', [
        'job_id' => 501,
        'hub' => 'cruise-ship',
        'job_title' => 'Deck Steward',
        'company_name' => 'Ocean Lines',
    ])->assertCreated()->assertJsonPath('data.hub', 'cruise-ship');

    // Saving the same job again updates rather than duplicating (200, not 201).
    $this->postJson('/api/candidate/saved-jobs', [
        'job_id' => 501,
        'hub' => 'cruise-ship',
    ])->assertOk();

    $this->postJson('/api/candidate/saved-jobs', ['job_id' => 777, 'hub' => 'remote'])->assertCreated();

    expect(SavedJob::where('user_id', $user->id)->count())->toBe(2);

    $this->getJson('/api/candidate/saved-jobs?hub=remote')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.job_id', 777);
});

it('treats the same job id from different sources as distinct saves', function () {
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);

    // Aggregated listing and a direct employer post can share an id space.
    $this->postJson('/api/candidate/saved-jobs', [
        'job_id' => 42, 'job_source' => 'listing', 'hub' => 'zimbabwe',
    ])->assertCreated()->assertJsonPath('data.job_source', 'listing');

    $this->postJson('/api/candidate/saved-jobs', [
        'job_id' => 42, 'job_source' => 'post', 'hub' => 'zimbabwe',
    ])->assertCreated()->assertJsonPath('data.job_source', 'post');

    expect(SavedJob::where('user_id', $user->id)->count())->toBe(2);
});

it('defaults job_source to listing and rejects an unknown source', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/saved-jobs', ['job_id' => 9, 'hub' => 'remote'])
        ->assertCreated()->assertJsonPath('data.job_source', 'listing');

    $this->postJson('/api/candidate/saved-jobs', ['job_id' => 9, 'hub' => 'remote', 'job_source' => 'linkedin'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('rejects a saved job with an invalid hub', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/saved-jobs', ['job_id' => 1, 'hub' => 'mars'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('unsaves only the owner’s own saved job', function () {
    $owner = User::factory()->candidate()->create();
    $saved = SavedJob::factory()->for($owner)->create();

    Sanctum::actingAs(User::factory()->candidate()->create());
    $this->deleteJson("/api/candidate/saved-jobs/{$saved->id}")->assertNotFound();

    Sanctum::actingAs($owner);
    $this->deleteJson("/api/candidate/saved-jobs/{$saved->id}")->assertOk();
    expect(SavedJob::find($saved->id))->toBeNull();
});
