<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/StreamDHelpers.php';

/*
| Stream D Definition of Done (docs/BACKEND_PLAN.md §5):
|   1. mark a job featured after a confirmed payment
|   2. admin approves a pending employer + job
*/

it('DoD 1: marks a job featured only after the payment is confirmed', function () {
    $profile = streamDEmployer();
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id, 'is_featured' => false]);

    // Employer submits a manual payment to feature the post.
    $create = $this->postJson('/api/payments', [
        'purpose' => PaymentPurpose::FeaturedPlacement->value,
        'method' => 'mobile_money',
        'reference' => 'ECO-12345',
        'amount' => 1000,
        'payable_type' => 'job_post',
        'payable_id' => $post->id,
        'metadata' => ['placement_type' => 'featured', 'hub' => 'zimbabwe'],
    ])->assertCreated()->assertJsonPath('data.status', 'pending');

    $paymentId = $create->json('data.id');

    // Still not featured — payment is only pending.
    expect($post->fresh()->is_featured)->toBeFalse();
    expect(FeaturedPlacement::count())->toBe(0);

    // Admin confirms → fulfilment features the post.
    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/admin/payments/{$paymentId}/confirm")
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed');

    expect($post->fresh()->is_featured)->toBeTrue();

    $placement = FeaturedPlacement::where('placeable_type', 'job_post')
        ->where('placeable_id', $post->id)->first();
    expect($placement)->not->toBeNull()
        ->and($placement->status->value)->toBe('active')
        ->and($placement->isLive())->toBeTrue();
});

it('DoD 2: admin approves a pending employer and a pending job', function () {
    // A pending employer + a pending direct post.
    $profile = EmployerProfile::factory()->create(); // verification_status = pending
    $post = JobPost::factory()->pending()->create(['employer_profile_id' => $profile->id]);

    streamDAdmin();

    // Approve the employer → verified badge.
    $this->postJson("/api/admin/employers/{$profile->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.verification_status', 'verified');
    expect($profile->fresh()->verified_at)->not->toBeNull();

    // Approve the job → live.
    $this->postJson("/api/admin/jobs/{$post->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.status', 'live');
    expect($post->fresh()->approved_at)->not->toBeNull();
});
