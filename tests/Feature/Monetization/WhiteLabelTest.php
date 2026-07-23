<?php

use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Models\Payment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/StreamDHelpers.php';

/*
| §5.1 white-label: confirming a `white_label` payment flips the embed "Powered
| by" branding flag off for the paying employer. Stream D owns this flag.
*/

it('leaves embed branding on for a free-tier employer', function () {
    $profile = streamDEmployer();

    expect($profile->resolvedEmbedSettings()['branding'])->toBeTrue();
});

it('flips embed branding off when a white-label payment is confirmed', function () {
    $profile = streamDEmployer();

    $payment = Payment::factory()
        ->forPurpose(PaymentPurpose::WhiteLabel)
        ->create(['user_id' => $profile->user_id, 'amount' => 5000]);

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/admin/payments/{$payment->id}/confirm")->assertOk();

    expect($profile->fresh()->resolvedEmbedSettings()['branding'])->toBeFalse();
});
