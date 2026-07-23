<?php

use App\Domains\Admin\Models\JobReport;
use App\Domains\Admin\Models\ModerationItem;

require_once __DIR__.'/../Monetization/StreamDHelpers.php';

it('lets anyone report a job and enqueues a moderation item', function () {
    $this->postJson('/api/job-reports', [
        'job_type' => 'listing',
        'job_id' => 42,
        'reason' => 'scam',
        'details' => 'Asks for a registration fee.',
    ])->assertCreated()->assertJsonPath('data.status', 'pending');

    expect(JobReport::count())->toBe(1);

    $item = ModerationItem::where('type', 'job_report')->first();
    expect($item)->not->toBeNull()
        ->and($item->priority)->toBe(2); // scam is higher priority
});

it('lets an admin action a reported job', function () {
    $report = JobReport::factory()->create();

    streamDAdmin();
    $this->postJson("/api/admin/job-reports/{$report->id}/review", [
        'decision' => 'action',
        'note' => 'Confirmed scam, job pulled.',
    ])->assertOk()->assertJsonPath('data.status', 'actioned');

    expect($report->fresh()->reviewed_at)->not->toBeNull();
});

it('lets an admin resolve a moderation item once', function () {
    $item = ModerationItem::factory()->create();

    streamDAdmin();
    $this->postJson("/api/admin/moderation/{$item->id}/resolve", ['decision' => 'approve'])
        ->assertOk()->assertJsonPath('data.status', 'approved');

    // A second resolve is an invalid transition.
    $this->postJson("/api/admin/moderation/{$item->id}/resolve", ['decision' => 'reject'])
        ->assertStatus(422)->assertJsonPath('error.code', 'INVALID_STATE');
});

it('shows scam reports ahead of others in the queue via priority', function () {
    ModerationItem::factory()->create(['priority' => 1]);
    ModerationItem::factory()->create(['priority' => 2]);

    streamDAdmin();
    $this->getJson('/api/admin/moderation?status=pending')
        ->assertOk()
        ->assertJsonPath('data.0.priority', 2);
});
