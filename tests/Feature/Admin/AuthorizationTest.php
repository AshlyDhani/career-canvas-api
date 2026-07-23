<?php

use App\Domains\Monetization\Models\Payment;

require_once __DIR__.'/../Monetization/StreamDHelpers.php';

it('requires authentication for the payer endpoints', function () {
    $this->getJson('/api/payments')->assertStatus(401);
    $this->postJson('/api/payments', [])->assertStatus(401);
});

it('requires authentication for the admin console', function () {
    $this->getJson('/api/admin/payments')->assertStatus(401);
});

it('keeps employer-only endpoints off-limits to candidates', function () {
    Laravel\Sanctum\Sanctum::actingAs(streamDCandidate());

    $this->getJson('/api/employer/credits')->assertStatus(403);
});

it('lets an admin reach employer-scoped endpoints (admins pass every role check)', function () {
    streamDAdmin();

    // Admin has no employer profile, so the guard passes but resolution 404s —
    // the point is the 403 gate does NOT fire for an admin.
    $this->getJson('/api/employer/credits')->assertOk()->assertJsonPath('data.balance', 0);
});

it('allows an admin to list all payments regardless of owner', function () {
    Payment::factory()->count(3)->create();

    streamDAdmin();
    $this->getJson('/api/admin/payments')->assertOk()->assertJsonCount(3, 'data');
});
