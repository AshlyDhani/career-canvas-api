<?php

use App\Domains\Admin\Models\AnalyticsEvent;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Models\AdPlacement;
use App\Domains\Monetization\Models\Payment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/StreamDHelpers.php';

// ── Ad placements ────────────────────────────────────────────────────────────

it('lets an admin create an ad slot and serves it publicly', function () {
    streamDAdmin();

    $this->postJson('/api/admin/ad-placements', [
        'slot' => 'home_top',
        'type' => 'adsense',
        'adsense_client' => 'ca-pub-123',
        'adsense_slot' => '9988',
    ])->assertCreated();

    // Public feed returns the live slot.
    $this->getJson('/api/ad-placements?slot=home_top')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slot', 'home_top');
});

it('omits inactive ads from the public feed and scopes by hub', function () {
    AdPlacement::factory()->create(['slot' => 'jobs_sidebar', 'hub' => 'zimbabwe']);
    AdPlacement::factory()->inactive()->create(['slot' => 'jobs_sidebar']);
    AdPlacement::factory()->create(['slot' => 'jobs_sidebar', 'hub' => 'remote']);

    // zimbabwe + global (null hub); the remote-only ad is excluded.
    $this->getJson('/api/ad-placements?slot=jobs_sidebar&hub=zimbabwe')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('blocks a non-admin from managing ad slots', function () {
    streamDEmployer();

    $this->postJson('/api/admin/ad-placements', ['slot' => 'x', 'type' => 'house'])
        ->assertStatus(403);
});

// ── Pricing ──────────────────────────────────────────────────────────────────

it('publishes the price book', function () {
    $this->getJson('/api/monetization/pricing')
        ->assertOk()
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonPath('data.prices.featured_placement', 1000);
});

// ── CV-writing lead ──────────────────────────────────────────────────────────

it('captures a CV-writing lead as an analytics event', function () {
    $this->postJson('/api/cv-writing-leads', [
        'name' => 'Tendai Ncube',
        'email' => 'tendai@example.com',
        'phone' => '+263771234567',
        'hub' => 'zimbabwe',
    ])->assertCreated();

    $event = AnalyticsEvent::where('event_type', 'cv_writing_lead')->first();
    expect($event)->not->toBeNull()
        ->and($event->hub)->toBe('zimbabwe')
        ->and($event->metadata['email'])->toBe('tendai@example.com');
});

// ── Premium templates ────────────────────────────────────────────────────────

it('lists only the premium templates the user has paid for', function () {
    $candidate = User::factory()->candidate()->create();

    // Confirmed premium-template payment for template 7.
    Payment::factory()->forPurpose(PaymentPurpose::PremiumTemplate)->confirmed()
        ->create(['user_id' => $candidate->id, 'payable_type' => 'cv_template', 'payable_id' => 7]);
    // A pending one for template 9 must NOT count.
    Payment::factory()->forPurpose(PaymentPurpose::PremiumTemplate)
        ->create(['user_id' => $candidate->id, 'payable_type' => 'cv_template', 'payable_id' => 9]);

    Sanctum::actingAs($candidate);
    $this->getJson('/api/me/premium-templates')
        ->assertOk()
        ->assertJsonPath('data.template_ids', [7]);
});
