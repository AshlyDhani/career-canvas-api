<?php

use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Notifications\ContactUnlockRequested;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/**
 * The consent contract (BACKEND_PLAN §5): employers NEVER auto-receive contact
 * info. Request → candidate notified → accept/decline → contact revealed only
 * on acceptance, server-enforced.
 */
it('walks the full unlock consent flow end-to-end (DoD)', function () {
    Notification::fake();

    $employerUser = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $employerUser->id]);
    $candidate = User::factory()->candidate()->create(['email' => 'talent@example.com']);

    // 1. Employer requests contact — nothing is revealed, candidate is notified.
    Sanctum::actingAs($employerUser);
    $create = $this->postJson('/api/employer/contact-unlocks', [
        'candidate_user_id' => $candidate->id,
        'message' => 'We loved your CV.',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.candidate.contact', null); // masked

    Notification::assertSentTo($candidate, ContactUnlockRequested::class);
    $unlockId = $create->json('data.id');

    // 2. Employer still cannot see contact while pending.
    $this->getJson('/api/employer/contact-unlocks')
        ->assertOk()
        ->assertJsonPath('data.0.candidate.contact', null);

    // 3. Candidate accepts.
    Sanctum::actingAs($candidate);
    $this->postJson("/api/candidate/contact-unlocks/{$unlockId}/respond", ['decision' => 'accept'])
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted');

    // 4. NOW the employer sees the contact.
    Sanctum::actingAs($employerUser);
    $this->getJson('/api/employer/contact-unlocks')
        ->assertOk()
        ->assertJsonPath('data.0.status', 'accepted')
        ->assertJsonPath('data.0.candidate.contact.email', 'talent@example.com');
});

it('keeps contact masked when the candidate declines', function () {
    $employerUser = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $employerUser->id]);
    $candidate = User::factory()->candidate()->create();

    Sanctum::actingAs($employerUser);
    $unlockId = $this->postJson('/api/employer/contact-unlocks', ['candidate_user_id' => $candidate->id])
        ->json('data.id');

    Sanctum::actingAs($candidate);
    $this->postJson("/api/candidate/contact-unlocks/{$unlockId}/respond", ['decision' => 'decline'])
        ->assertOk()->assertJsonPath('data.status', 'declined');

    Sanctum::actingAs($employerUser);
    $this->getJson('/api/employer/contact-unlocks')
        ->assertJsonPath('data.0.candidate.contact', null);
});

it('only lets the addressed candidate respond', function () {
    $candidate = User::factory()->candidate()->create();
    $unlock = ContactUnlockRequest::factory()->create([
        'candidate_user_id' => $candidate->id,
    ]);

    $intruder = User::factory()->candidate()->create();
    Sanctum::actingAs($intruder);
    $this->postJson("/api/candidate/contact-unlocks/{$unlock->id}/respond", ['decision' => 'accept'])
        ->assertStatus(403);
});

it('masks applicant contact in the inbox until an unlock is accepted', function () {
    $employerUser = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $employerUser->id]);
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $candidate = User::factory()->candidate()->create(['email' => 'applicant@example.com']);

    Application::factory()->create([
        'job_post_id' => $post->id,
        'candidate_user_id' => $candidate->id,
    ]);

    Sanctum::actingAs($employerUser);

    // Applying does NOT unlock contact.
    $this->getJson('/api/employer/applications')
        ->assertOk()
        ->assertJsonPath('data.0.candidate.contact_unlocked', false)
        ->assertJsonPath('data.0.candidate.contact', null);

    // Accept an unlock, then contact appears in the inbox.
    ContactUnlockRequest::factory()->accepted()->create([
        'employer_profile_id' => $profile->id,
        'candidate_user_id' => $candidate->id,
    ]);

    $this->getJson('/api/employer/applications')
        ->assertJsonPath('data.0.candidate.contact_unlocked', true)
        ->assertJsonPath('data.0.candidate.contact.email', 'applicant@example.com');
});
