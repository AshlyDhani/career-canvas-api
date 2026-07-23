<?php

use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Models\FeaturedPlacement;

require_once __DIR__.'/StreamDHelpers.php';

it('features an employer\'s own post by spending credits', function () {
    $profile = streamDEmployer();
    streamDGiveCredits($profile->user, 100);
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id, 'is_featured' => false]);

    $this->postJson('/api/employer/featured-placements', [
        'placeable_type' => 'job_post',
        'placeable_id' => $post->id,
        'placement_type' => 'featured',
    ])->assertCreated()->assertJsonPath('data.status', 'active');

    expect($post->fresh()->is_featured)->toBeTrue();

    // Credits were debited (100 - 10 featured cost).
    $this->getJson('/api/employer/credits')->assertOk()->assertJsonPath('data.balance', 90);
});

it('forbids featuring another employer\'s post', function () {
    $profile = streamDEmployer();
    streamDGiveCredits($profile->user, 100);
    $theirs = JobPost::factory()->create(); // different employer

    $this->postJson('/api/employer/featured-placements', [
        'placeable_type' => 'job_post',
        'placeable_id' => $theirs->id,
    ])->assertStatus(403);
});

it('exposes only currently-live placements on the public feed', function () {
    FeaturedPlacement::factory()->count(2)->create(['hub' => 'zimbabwe']);
    FeaturedPlacement::factory()->expired()->create(['hub' => 'zimbabwe']);
    FeaturedPlacement::factory()->create(['hub' => 'remote']);

    $this->getJson('/api/featured-placements?hub=zimbabwe')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});
