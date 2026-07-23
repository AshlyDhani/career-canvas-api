<?php

use App\Domains\Employer\Models\JobPost;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/StreamDHelpers.php';

it('starts an employer at a zero balance', function () {
    streamDEmployer();

    $this->getJson('/api/employer/credits')->assertOk()->assertJsonPath('data.balance', 0);
});

it('lets an admin grant credits, raising the balance and writing a ledger entry', function () {
    $employer = User::factory()->employer()->create();

    streamDAdmin();
    $this->postJson('/api/admin/credits/grant', [
        'user_id' => $employer->id,
        'amount' => 25,
        'note' => 'Launch promo',
    ])->assertCreated()->assertJsonPath('data.balance_after', 25);

    Sanctum::actingAs($employer);
    $this->getJson('/api/employer/credits')->assertOk()->assertJsonPath('data.balance', 25);
    $this->getJson('/api/employer/credits/ledger')->assertOk()->assertJsonCount(1, 'data');
});

it('rejects a credit spend that would overdraw the balance', function () {
    $profile = streamDEmployer(); // zero balance
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id]);

    $this->postJson('/api/employer/featured-placements', [
        'placeable_type' => 'job_post',
        'placeable_id' => $post->id,
    ])->assertStatus(422)->assertJsonPath('error.code', 'INSUFFICIENT_CREDITS');
});
