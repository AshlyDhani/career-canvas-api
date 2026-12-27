<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/** Create an employer user that already has a profile, and act as them. */
function actingEmployer(): EmployerProfile
{
    $user = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    return $profile;
}

it('creates a job post as a draft and ignores a client-set status', function () {
    actingEmployer();

    $this->postJson('/api/employer/job-posts', [
        'title' => 'Senior Backend Engineer',
        'description' => 'Build the platform API.',
        'status' => 'live', // must be ignored
        'employment_type' => 'full_time',
        'hub' => 'zimbabwe',
    ])->assertCreated()
        ->assertJsonPath('data.title', 'Senior Backend Engineer')
        ->assertJsonPath('data.status', 'draft');
});

it('runs a post through submit → admin approve → live (DoD: post a job pending approval)', function () {
    $profile = actingEmployer();

    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id]);

    // Employer submits → pending approval.
    $this->postJson("/api/employer/job-posts/{$post->id}/submit")
        ->assertOk()->assertJsonPath('data.status', 'pending');

    // Admin approves → live.
    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson("/api/employer/job-posts/{$post->id}/approve")
        ->assertOk()->assertJsonPath('data.status', 'live');

    expect($post->fresh()->approved_at)->not->toBeNull();
});

it('stops an employer from touching another employer\'s post', function () {
    $mine = actingEmployer();
    $theirs = JobPost::factory()->create(); // different employer

    $this->patchJson("/api/employer/job-posts/{$theirs->id}", ['title' => 'Hijacked'])
        ->assertStatus(403);
});

it('lists only the acting employer\'s posts', function () {
    $profile = actingEmployer();
    JobPost::factory()->count(2)->create(['employer_profile_id' => $profile->id]);
    JobPost::factory()->count(3)->create(); // noise from other employers

    $this->getJson('/api/employer/job-posts')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('adds and enforces required screening questions', function () {
    $profile = actingEmployer();
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);

    $this->postJson("/api/employer/job-posts/{$post->id}/screening-questions", [
        'question' => 'Do you have a valid work permit?',
        'type' => 'boolean',
        'is_required' => true,
    ])->assertCreated()->assertJsonPath('data.is_required', true);

    // A candidate omitting the required answer is rejected.
    Sanctum::actingAs(User::factory()->candidate()->create());
    $this->postJson("/api/job-posts/{$post->id}/apply", ['cover_letter' => 'Hi'])
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('shows a post salary on the public listing exactly as the employer typed it', function () {
    $profile = actingEmployer();
    $post = JobPost::factory()->create([
        'employer_profile_id' => $profile->id, 'hub' => 'zimbabwe',
        'salary_min' => 800, 'salary_max' => 1200, 'salary_currency' => 'USD', 'salary_period' => 'month',
    ]);

    $job = app(App\Domains\Employer\Services\JobPostSyndicationService::class)->publish($post);

    // 800 means USD 800, not 800 cents.
    expect($job->salary_display)->toBe('USD 800 - 1,200 / month')
        ->and($job->salary_min)->toBe(800)
        ->and($job->salary_max)->toBe(1200);
});
