<?php

use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Models\Payment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/StreamDHelpers.php';

it('records a submitted payment as pending and ignores a client-set status', function () {
    $profile = streamDEmployer();

    $this->postJson('/api/payments', [
        'purpose' => PaymentPurpose::CreditTopup->value,
        'method' => 'bank_transfer',
        'amount' => 5000,
        'status' => 'confirmed', // must be ignored
        'metadata' => ['credits' => 50],
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.user_id', $profile->user_id);
});

it('forbids viewing another user\'s payment', function () {
    $mine = streamDEmployer();
    $theirs = Payment::factory()->create();

    $this->getJson("/api/payments/{$theirs->id}")->assertStatus(403);
});

it('only lists the acting user\'s own payments', function () {
    $profile = streamDEmployer();
    Payment::factory()->count(2)->create(['user_id' => $profile->user_id]);
    Payment::factory()->count(3)->create(); // other users

    $this->getJson('/api/payments')->assertOk()->assertJsonCount(2, 'data');
});

it('lets an admin confirm a pending payment once, then rejects re-confirmation', function () {
    $employer = User::factory()->employer()->create();
    $payment = Payment::factory()->create(['user_id' => $employer->id]);

    streamDAdmin();

    $this->postJson("/api/admin/payments/{$payment->id}/confirm", ['admin_note' => 'Verified in bank statement'])
        ->assertOk()->assertJsonPath('data.status', 'confirmed');

    // Second confirm is an invalid state transition.
    $this->postJson("/api/admin/payments/{$payment->id}/confirm")
        ->assertStatus(422)->assertJsonPath('error.code', 'INVALID_STATE');
});

it('grants credits when a credit top-up payment is confirmed', function () {
    $employer = User::factory()->employer()->create();
    $payment = Payment::factory()
        ->forPurpose(PaymentPurpose::CreditTopup)
        ->create(['user_id' => $employer->id, 'metadata' => ['credits' => 40]]);

    streamDAdmin();
    $this->postJson("/api/admin/payments/{$payment->id}/confirm")->assertOk();

    Sanctum::actingAs($employer);
    $this->getJson('/api/employer/credits')->assertOk()->assertJsonPath('data.balance', 40);
});

it('blocks a non-admin from confirming payments', function () {
    $payment = Payment::factory()->create();
    streamDEmployer(); // employer, not admin

    $this->postJson("/api/admin/payments/{$payment->id}/confirm")->assertStatus(403);
});
