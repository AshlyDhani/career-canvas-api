<?php

use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\Cv;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * The consent-critical contract (docs/BACKEND_PLAN.md §5): contact details are
 * NEVER serialized in public/anonymous responses, and identity is masked unless
 * the CV is explicitly `visible`.
 */
function makeCvFor(User $user, string $visibility): Cv
{
    CandidateProfile::factory()->for($user)->create([
        'contact_name' => 'Real Name',
        'contact_email' => 'real@example.com',
        'headline' => 'Senior Engineer',
    ]);

    return Cv::factory()->for($user)->create(['visibility' => $visibility]);
}

it('never exposes contact details on a visible CV preview', function () {
    $owner = User::factory()->candidate()->create();
    $cv = makeCvFor($owner, 'visible');

    Sanctum::actingAs(User::factory()->employer()->create());

    $response = $this->getJson("/api/candidate/cvs/{$cv->id}/preview")->assertOk();

    // Visible → name revealed, but contact is still withheld (unlock is Stream C).
    $response->assertJsonPath('data.name', 'Real Name')
        ->assertJsonMissingPath('data.contact');

    expect($response->json('data'))->not->toHaveKey('contact');
    expect(json_encode($response->json()))->not->toContain('real@example.com');
});

it('masks the name on an anonymous CV preview', function () {
    $owner = User::factory()->candidate()->create();
    $cv = makeCvFor($owner, 'anonymous');

    Sanctum::actingAs(User::factory()->employer()->create());

    $this->getJson("/api/candidate/cvs/{$cv->id}/preview")
        ->assertOk()
        ->assertJsonPath('data.name', null)
        ->assertJsonPath('data.ref', 'ZW-'.str_pad((string) $owner->id, 4, '0', STR_PAD_LEFT))
        ->assertJsonMissingPath('data.contact');
});

it('hides a hidden CV from everyone but the owner', function () {
    $owner = User::factory()->candidate()->create();
    $cv = makeCvFor($owner, 'hidden');

    // A different user gets a 404 (existence not revealed).
    Sanctum::actingAs(User::factory()->employer()->create());
    $this->getJson("/api/candidate/cvs/{$cv->id}/preview")->assertNotFound();

    // The owner can still preview their own hidden CV.
    Sanctum::actingAs($owner);
    $this->getJson("/api/candidate/cvs/{$cv->id}/preview")->assertOk();
});
