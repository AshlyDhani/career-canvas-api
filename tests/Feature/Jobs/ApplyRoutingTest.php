<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Models\ScreeningQuestion;
use App\Domains\Jobs\Enums\ApplyMethod;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * Apply routing - what the "Apply Now" button on a job page should do.
 *
 * Three routes, in precedence order: a syndicated employer post takes the
 * in-platform form, a listing whose source spelled out how to apply shows those
 * instructions, and anything else falls back to the external link.
 */
it('routes a listing with a How to Apply block to its instructions', function () {
    $job = Job::factory()->create([
        'description' => "Duties\n\nHow to Apply\n\nEmail your CV to hr@example.co.zw by 30 July.",
        'apply_url' => 'https://source.example/listing',
    ])->syncApplyRouting();
    $job->save();

    $this->getJson("/api/jobs/{$job->slug}")
        ->assertOk()
        ->assertJsonPath('data.apply.method', ApplyMethod::Instructions->value)
        ->assertJsonPath('data.apply.instructions', 'Email your CV to hr@example.co.zw by 30 July.');
});

it('prefers instructions over the external link', function () {
    // apply_url is still exposed as a fallback, but it must not be the route.
    $job = Job::factory()->create([
        'description' => "How to Apply\n\nEmail hr@example.co.zw",
        'apply_url' => 'https://source.example/listing',
    ])->syncApplyRouting();
    $job->save();

    $this->getJson("/api/jobs/{$job->slug}")
        ->assertJsonPath('data.apply.method', ApplyMethod::Instructions->value)
        ->assertJsonPath('data.apply.url', 'https://source.example/listing');
});

it('falls back to the external link when the source only gave one', function () {
    $job = Job::factory()->create([
        'description' => "Duties\n\nHow to Apply\n\nClick to Apply",
        'apply_url' => 'https://source.example/listing',
    ])->syncApplyRouting();
    $job->save();

    $this->getJson("/api/jobs/{$job->slug}")
        ->assertJsonPath('data.apply.method', ApplyMethod::External->value)
        ->assertJsonPath('data.apply.url', 'https://source.example/listing');
});

it('reports none when there is no route at all', function () {
    $job = Job::factory()->create([
        'description' => 'Just a description.',
        'apply_url' => null,
    ])->syncApplyRouting();
    $job->save();

    $this->getJson("/api/jobs/{$job->slug}")
        ->assertJsonPath('data.apply.method', ApplyMethod::None->value)
        ->assertJsonPath('data.apply.instructions', null)
        ->assertJsonPath('data.apply.url', null);
});

it('routes a syndicated employer post to the in-platform form with its screening questions', function () {
    $post = liveJobPost();

    ScreeningQuestion::create([
        'job_post_id' => $post->id,
        'question' => 'How many years of Laravel do you have?',
        'type' => 'text',
        'is_required' => true,
        'position' => 0,
    ]);

    $job = Job::where('job_post_id', $post->id)->firstOrFail();

    $this->getJson("/api/jobs/{$job->slug}")
        ->assertOk()
        ->assertJsonPath('data.apply.method', ApplyMethod::Internal->value)
        ->assertJsonPath('data.apply.job_post_id', $post->id)
        ->assertJsonPath('data.apply.screening_questions.0.question', 'How many years of Laravel do you have?')
        ->assertJsonPath('data.apply.screening_questions.0.is_required', true);
});

it('lets a candidate apply through the form the job page points at', function () {
    $post = liveJobPost();
    $job = Job::where('job_post_id', $post->id)->firstOrFail();

    $postId = $this->getJson("/api/jobs/{$job->slug}")->json('data.apply.job_post_id');

    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson("/api/job-posts/{$postId}/apply", [
        'cover_letter' => 'I would like to be considered.',
    ])->assertCreated();

    expect($post->applications()->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Syndication - an employer post appearing in (and leaving) the public feed
|--------------------------------------------------------------------------
*/

it('publishes a listing when a post goes live and withdraws it when the post closes', function () {
    $post = liveJobPost();

    $this->getJson("/api/jobs/{$post->slug}")->assertOk();

    $post->update(['status' => 'closed']);

    // The row survives (links and analytics keep working) but leaves the feed.
    $this->getJson("/api/jobs/{$post->slug}")->assertNotFound();
    expect(Job::where('job_post_id', $post->id)->first()->status)->toBe(JobStatus::Closed);
});

it('keeps one listing per post no matter how often the post is saved', function () {
    $post = liveJobPost();

    $post->update(['title' => 'Renamed Role']);
    $post->update(['title' => 'Renamed Again']);

    expect(Job::where('job_post_id', $post->id)->count())->toBe(1)
        ->and(Job::where('job_post_id', $post->id)->first()->title)->toBe('Renamed Again');
});

it('does not syndicate a draft or pending post', function (string $status) {
    $post = liveJobPost();
    $post->update(['status' => $status]);

    $this->getJson("/api/jobs/{$post->slug}")->assertNotFound();
})->with(['draft', 'pending']);

it('detaches the listing when a post is hard-deleted so no dead form is offered', function () {
    $post = liveJobPost();

    $post->forceDelete();

    $job = Job::withoutGlobalScopes()->where('slug', $post->slug)->first();

    expect($job->job_post_id)->toBeNull()
        ->and($job->apply_method)->not->toBe(ApplyMethod::Internal);
});

/** A live, admin-approved post - the only kind that reaches the public feed. */
function liveJobPost(array $attributes = []): JobPost
{
    $profile = EmployerProfile::factory()->create([
        'user_id' => User::factory()->employer()->create()->id,
    ]);

    return JobPost::factory()->create([
        'employer_profile_id' => $profile->id,
        'status' => 'live',
        'approved_at' => now(),
        'published_at' => now(),
        'expires_at' => now()->addDays(30),
        ...$attributes,
    ]);
}

it('keeps screening answers keyed by question id all the way to the employer', function () {
    $post = liveJobPost();

    $question = ScreeningQuestion::create([
        'job_post_id' => $post->id,
        'question' => 'Do you hold a valid licence?',
        'type' => 'boolean',
        'is_required' => true,
        'position' => 0,
    ]);

    Sanctum::actingAs(User::factory()->candidate()->create());

    // The employer cannot act on an answer they cannot attribute, so the id
    // must survive both the write and the read.
    $this->postJson("/api/job-posts/{$post->id}/apply", [
        'answers' => [$question->id => true],
    ])->assertCreated()
        ->assertJsonPath("data.answers.{$question->id}", true);

    expect($post->applications()->first()->answers)->toBe([$question->id => true]);
});
