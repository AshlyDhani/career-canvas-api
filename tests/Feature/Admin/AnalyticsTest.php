<?php

use App\Domains\Admin\Models\AnalyticsEvent;

require_once __DIR__.'/../Monetization/StreamDHelpers.php';

it('records an allow-listed public analytics event', function () {
    $this->postJson('/api/analytics/events', [
        'event_type' => 'job_view',
        'hub' => 'cruise-ship',
        'subject_type' => 'job_listing',
        'subject_id' => 5,
    ])->assertCreated();

    $event = AnalyticsEvent::first();
    expect($event->event_type)->toBe('job_view')
        ->and($event->hub)->toBe('cruise-ship');
});

it('rejects an event type that is not on the public allow-list', function () {
    $this->postJson('/api/analytics/events', ['event_type' => 'cv_writing_lead'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('summarises events segmented by hub for an admin', function () {
    AnalyticsEvent::factory()->ofType('job_view')->inHub('zimbabwe')->count(3)->create();
    AnalyticsEvent::factory()->ofType('job_view')->inHub('remote')->count(2)->create();
    AnalyticsEvent::factory()->ofType('search')->inHub('zimbabwe')->count(1)->create();

    streamDAdmin();
    $this->getJson('/api/admin/analytics')
        ->assertOk()
        ->assertJsonPath('data.total', 6)
        ->assertJsonPath('data.by_hub.zimbabwe', 4)
        ->assertJsonPath('data.by_hub.remote', 2)
        ->assertJsonPath('data.by_event.job_view.total', 5)
        ->assertJsonPath('data.by_event.job_view.by_hub.zimbabwe', 3);
});

it('blocks a non-admin from the analytics summary', function () {
    streamDEmployer();

    $this->getJson('/api/admin/analytics')->assertStatus(403);
});
