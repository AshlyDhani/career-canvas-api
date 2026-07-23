<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Models\AdPlacement;
use App\Domains\Monetization\Models\FeaturedPlacement;

require_once __DIR__.'/../Monetization/StreamDHelpers.php';

it('rejects an employer and a job, writing audit entries', function () {
    $profile = EmployerProfile::factory()->create();
    $post = JobPost::factory()->pending()->create(['employer_profile_id' => $profile->id]);

    streamDAdmin();

    $this->postJson("/api/admin/employers/{$profile->id}/reject")
        ->assertOk()->assertJsonPath('data.verification_status', 'rejected');
    $this->postJson("/api/admin/jobs/{$post->id}/reject")
        ->assertOk()->assertJsonPath('data.status', 'draft');

    expect(AdminAction::whereIn('action', ['reject_employer', 'reject_job'])->count())->toBe(2);
});

it('updates and deletes an ad slot', function () {
    $ad = AdPlacement::factory()->create(['slot' => 'home_top']);

    streamDAdmin();

    $this->patchJson("/api/admin/ad-placements/{$ad->id}", ['position' => 5, 'is_active' => false])
        ->assertOk()->assertJsonPath('data.position', 5);

    $this->deleteJson("/api/admin/ad-placements/{$ad->id}")->assertOk();
    expect(AdPlacement::count())->toBe(0);
});

it('lets an admin grant a complimentary featured placement and cancel it', function () {
    $profile = streamDEmployer();
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id, 'is_featured' => false]);

    streamDAdmin();

    $res = $this->postJson('/api/admin/featured-placements', [
        'placeable_type' => 'job_post',
        'placeable_id' => $post->id,
        'days' => 7,
    ])->assertCreated()->assertJsonPath('data.status', 'active');

    expect($post->fresh()->is_featured)->toBeTrue();

    $placementId = $res->json('data.id');
    $this->postJson("/api/admin/featured-placements/{$placementId}/cancel")
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    // Badge dropped once no live placement remains.
    expect($post->fresh()->is_featured)->toBeFalse();
    expect(FeaturedPlacement::find($placementId)->status->value)->toBe('cancelled');
});
