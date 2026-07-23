<?php

use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Monetization\Models\ContactAccessPurchase;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/StreamDHelpers.php';

/*
| Contact-access purchases are the PAID half of Stream C's consent gate. Paying
| never bypasses consent — the candidate must have accepted the unlock first.
*/

it('refuses a contact-access purchase without the candidate\'s consent', function () {
    $profile = streamDEmployer();
    streamDGiveCredits($profile->user, 100);
    $candidate = streamDCandidate();

    // No accepted unlock exists → purchase is blocked.
    $this->postJson('/api/employer/contact-access', [
        'candidate_user_id' => $candidate->id,
        'pay_with' => 'credits',
    ])->assertStatus(422)->assertJsonPath('error.code', 'CONSENT_REQUIRED');

    expect(ContactAccessPurchase::count())->toBe(0);
});

it('activates access immediately when consent exists and paid with credits', function () {
    $profile = streamDEmployer();
    streamDGiveCredits($profile->user, 100);
    $candidate = streamDCandidate();

    ContactUnlockRequest::factory()->accepted()->create([
        'employer_profile_id' => $profile->id,
        'candidate_user_id' => $candidate->id,
    ]);

    $this->postJson('/api/employer/contact-access', [
        'candidate_user_id' => $candidate->id,
        'pay_with' => 'credits',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.is_active', true);

    // 100 - 5 (contact_access credit cost).
    $this->getJson('/api/employer/credits')->assertOk()->assertJsonPath('data.balance', 95);
});

it('activates a pay-by-payment purchase only once the admin confirms it', function () {
    $profile = streamDEmployer();
    $candidate = streamDCandidate();

    ContactUnlockRequest::factory()->accepted()->create([
        'employer_profile_id' => $profile->id,
        'candidate_user_id' => $candidate->id,
    ]);

    $res = $this->postJson('/api/employer/contact-access', [
        'candidate_user_id' => $candidate->id,
        'pay_with' => 'payment',
        'method' => 'mobile_money',
        'reference' => 'ECO-777',
    ])->assertCreated()->assertJsonPath('data.purchase.status', 'pending');

    $paymentId = $res->json('data.payment.id');

    // Confirm the payment → purchase flips to active.
    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/admin/payments/{$paymentId}/confirm")->assertOk();

    $purchase = ContactAccessPurchase::where('candidate_user_id', $candidate->id)->first();
    expect($purchase->status->value)->toBe('active')
        ->and($purchase->isActive())->toBeTrue();
});
