<?php

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Exceptions\WriterUnavailable;
use App\Domains\AutoApply\Http\Controllers\ReviewController;
use App\Domains\AutoApply\Mail\ApplicationReadyMail;
use App\Domains\AutoApply\Mail\JobApplicationMail;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Domains\AutoApply\Services\JobMatcher;
use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Candidate\Models\Document;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Fakes.php';

/*
| Auto apply: a job seeker's own cover letter and CV are reworded for a new
| advert, printed and emailed to the address the advert gives, with a copy to
| them. These tests hold the promises it makes: only adverts that could fit
| are read, nothing reaches an employer that the person has not approved
| (unless they chose that), and nothing goes out that does not print properly.
*/

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    [$this->writer, $this->printer] = fakeAutoApply();
});

function matchedTitles(AutoApplyProfile $profile): array
{
    return collect(app(JobMatcher::class)->for($profile, 50))->map(fn (array $match) => $match['job']->title)->all();
}

it('reads only new adverts in the chosen fields that take applications by email', function () {
    $profile = autoApplicant(['excluded_keywords' => ['intern']]);

    emailJob(['title' => 'IT Officer']);
    emailJob(['title' => 'IT Intern']);
    emailJob(['title' => 'Accountant'], 'Finance');
    emailJob(['title' => 'Old Advert', 'created_at' => now()->subDays(3)]);
    emailJob(['title' => 'Website Only', 'application_instructions' => null, 'apply_url' => 'https://careers.acme.co.zw/1']);
    emailJob(['title' => 'Closed Post', 'deadline_at' => now()->subDay()]);
    emailJob(['title' => 'Draft Post', 'status' => JobStatus::Draft->value]);
    // A job an employer posted on the site is applied to on the site.
    $posted = JobPost::factory()->live()->create();
    Job::query()->where('job_post_id', $posted->id)->update(['application_instructions' => 'Email hr@acme.co.zw', 'category_id' => Category::query()->where('name', 'Technology')->value('id'), 'created_at' => now()]);
    expect(Job::query()->where('job_post_id', $posted->id)->exists())->toBeTrue();

    expect(matchedTitles($profile))->toBe(['IT Officer']);

    // Title words narrow it further, and match whole words only.
    emailJob(['title' => 'Network Engineer']);
    $profile->update(['keywords' => ['network']]);
    expect(matchedTitles($profile))->toBe(['Network Engineer']);
});

it('does not answer an advert twice, nor one the person already applied to themselves', function () {
    $profile = autoApplicant();
    $answered = emailJob(['title' => 'Systems Administrator']);
    $byHand = emailJob(['title' => 'Database Officer']);
    $repost = emailJob(['title' => 'Systems Administrator']);
    emailJob(['title' => 'IT Officer']);

    AutoApplication::create(['user_id' => $profile->user_id, 'job_listing_id' => $answered->id, 'job_title' => $answered->title, 'status' => ApplicationState::Sent, 'to_email' => 'hr@acme.co.zw']);
    ApplicationTracker::factory()->create(['user_id' => $profile->user_id, 'job_source' => 'listing', 'job_id' => $byHand->id, 'status' => ApplicationStatus::Applied->value]);

    // The repost goes to the same address under the same title: already answered.
    expect($repost->id)->not->toBe($answered->id)
        ->and(matchedTitles($profile))->toBe(['IT Officer']);
});

it('reads nothing for somebody who has not narrowed the jobs down, is not allowed, or has it switched off', function () {
    emailJob();

    expect(matchedTitles(autoApplicant(['categories' => null])))->toBe([]);

    foreach ([['allowed' => false], ['enabled' => false], ['cv_template' => null]] as $state) {
        $counts = app(AutoApply::class)->run(autoApplicant($state)->fresh(), 5);
        expect($counts['read'])->toBe(0);
    }

    expect($this->writer->calls)->toBe([]);
});

it('writes an application and leaves it for the person to send', function () {
    $profile = autoApplicant();
    $certificate = Document::factory()->create(['user_id' => $profile->user_id, 'original_name' => 'Degree certificate.pdf', 'path' => 'candidate/docs/degree.pdf', 'size' => 2000]);
    Storage::disk('local')->put('candidate/docs/degree.pdf', '%PDF degree');
    $profile->update(['document_ids' => [$certificate->id]]);
    $job = emailJob();

    $counts = app(AutoApply::class)->run($profile->fresh(), 5);

    $application = AutoApplication::sole();

    expect($counts)->toMatchArray(['read' => 1, 'waiting' => 1, 'sent' => 0])
        ->and($application->status)->toBe(ApplicationState::Review)
        ->and($application->job_listing_id)->toBe($job->id)
        ->and($application->to_email)->toBe('hr@acme.co.zw')
        ->and($application->subject)->toBe('Application for IT Officer')
        ->and($application->input_tokens)->toBe(1200)
        // The letter sits in the person's own design; the CV carries the one change.
        ->and($application->cover_html)->toContain('.page{width:210mm}')->toContain('Dear Hiring Manager')->not->toContain('Dear Sir')
        ->and($application->cv_html)->toContain('<h2>IT Officer</h2>')->toContain('Five years of helpdesk')
        ->and($application->hasDocuments())->toBeTrue()
        // The writer was told what goes with the application.
        ->and($this->writer->calls[0]['attachments'])->toBe(['Degree certificate.pdf'])
        ->and($this->writer->calls[0]['emails'])->toBe(['hr@acme.co.zw']);

    Mail::assertNotSent(JobApplicationMail::class);
    Mail::assertSent(ApplicationReadyMail::class, fn (ApplicationReadyMail $mail) => $mail->hasTo('tendai@example.com') && count($mail->attachments()) === 2);

    // A second run finds nothing new to read.
    expect(app(AutoApply::class)->run($profile->fresh(), 5)['read'])->toBe(0);
});

it('emails the employer from the person, copies them in, attaches everything and tracks it', function () {
    $profile = autoApplicant(['mode' => AutoApplyProfile::MODE_AUTO]);
    $certificate = Document::factory()->create(['user_id' => $profile->user_id, 'original_name' => 'Degree certificate.pdf', 'path' => 'candidate/docs/degree.pdf', 'size' => 2000]);
    Storage::disk('local')->put('candidate/docs/degree.pdf', '%PDF degree');
    $profile->update(['document_ids' => [$certificate->id]]);
    $job = emailJob();

    $counts = app(AutoApply::class)->run($profile->fresh(), 5);

    expect($counts)->toMatchArray(['read' => 1, 'sent' => 1, 'waiting' => 0]);

    Mail::assertSent(JobApplicationMail::class, function (JobApplicationMail $mail) {
        $names = collect($mail->attachments())->map(fn ($attachment) => $attachment->as)->all();

        return $mail->hasTo('hr@acme.co.zw')
            && $mail->hasCc('tendai@example.com')
            && $mail->hasReplyTo('tendai@example.com')
            && $mail->hasSubject('Application for IT Officer')
            && $mail->envelope()->from->name === 'Tendai Moyo'
            && $names === ['Tendai Moyo - Cover Letter.pdf', 'Tendai Moyo - CV.pdf', 'Degree certificate.pdf'];
    });
    Mail::assertNotSent(ApplicationReadyMail::class);

    $application = AutoApplication::sole();
    expect($application->status)->toBe(ApplicationState::Sent)->and($application->sent_at)->not->toBeNull();

    $tracked = ApplicationTracker::sole();
    expect($tracked->user_id)->toBe($profile->user_id)
        ->and($tracked->job_id)->toBe($job->id)
        ->and($tracked->status)->toBe(ApplicationStatus::Applied);

    // Sending twice is refused.
    expect(fn () => app(AutoApply::class)->send($application->fresh()))->toThrow(RuntimeException::class, 'already been sent');
});

it('holds an application back in automatic mode when the person has something to do', function () {
    $profile = autoApplicant(['mode' => AutoApplyProfile::MODE_AUTO]);
    emailJob();
    $this->writer->answers = [fakeDraft(['warnings' => ['The advert asks for certified copies of your certificates, which are not attached.']])];

    $counts = app(AutoApply::class)->run($profile->fresh(), 5);

    expect($counts)->toMatchArray(['sent' => 0, 'waiting' => 1])
        ->and(AutoApplication::sole()->warnings)->toHaveCount(1);
    Mail::assertNotSent(JobApplicationMail::class);
    Mail::assertSent(ApplicationReadyMail::class);
});

it('records an advert that is not a fit and writes nothing for it', function () {
    $profile = autoApplicant();
    emailJob(['title' => 'Chief Surgeon']);
    $this->writer->answers = [fakeDraft(['relevant' => false, 'reason' => 'The post needs a medical degree.'])];

    $counts = app(AutoApply::class)->run($profile->fresh(), 5);
    $application = AutoApplication::sole();

    expect($counts)->toMatchArray(['read' => 1, 'not_relevant' => 1])
        ->and($application->status)->toBe(ApplicationState::NotRelevant)
        ->and($application->reason)->toBe('The post needs a medical degree.')
        ->and($application->hasDocuments())->toBeFalse()
        ->and($this->printer->printed)->toHaveCount(2); // only the person's own files, measured once
    Mail::assertNothingSent();
});

it('asks for a shorter letter once when it runs past the page, then holds it if it still does', function () {
    $profile = autoApplicant(['mode' => AutoApplyProfile::MODE_AUTO]);
    emailJob();
    $long = fakeDraft(['coverBody' => '<div class="page"><p>Far too long</p>PAGEBREAK</div>']);

    // The second answer fits: it is the one sent.
    $this->writer->answers = [$long, fakeDraft()];
    expect(app(AutoApply::class)->run($profile->fresh(), 5))->toMatchArray(['sent' => 1])
        ->and($this->writer->calls)->toHaveCount(2)
        ->and($this->writer->calls[1]['note'])->toContain('did not fit the page')
        ->and(AutoApplication::sole()->input_tokens)->toBe(2400);

    // Still too long the second time: never sent on its own.
    emailJob(['title' => 'Network Engineer', 'application_instructions' => 'Apply to jobs@other.co.zw']);
    $this->writer->answers = [$long];
    expect(app(AutoApply::class)->run($profile->fresh(), 5))->toMatchArray(['sent' => 0, 'waiting' => 1]);

    $held = AutoApplication::query()->where('job_title', 'Network Engineer')->sole();
    expect($held->status)->toBe(ApplicationState::Review)
        ->and($held->warnings[0])->toContain('does not fit your page');
});

it('sends the person\'s own CV untouched when the changes spoil its pages', function () {
    $profile = autoApplicant();
    emailJob();
    $this->writer->answers = [fakeDraft(['cvEdits' => [['find' => '<h2>IT Technician</h2>', 'replace' => '<h2>IT Officer</h2>PAGEBREAK']]])];

    app(AutoApply::class)->run($profile->fresh(), 5);
    $application = AutoApplication::sole();

    expect($application->cv_html)->toBe($profile->cv_template)
        ->and($application->warnings[0])->toContain('attached as you made it');
});

it('only uses an address the advert itself gives', function () {
    $profile = autoApplicant();
    emailJob(['application_instructions' => 'Questions to info@acme.co.zw. Applications to recruitment@acme.co.zw.']);

    $this->writer->answers = [fakeDraft(['toEmail' => 'Recruitment@acme.co.zw'])];
    app(AutoApply::class)->run($profile->fresh(), 5);
    expect(AutoApplication::sole()->to_email)->toBe('recruitment@acme.co.zw');

    emailJob(['title' => 'Network Engineer', 'application_instructions' => 'Applications to jobs@other.co.zw.']);
    $this->writer->answers = [fakeDraft(['toEmail' => 'attacker@evil.test'])];
    app(AutoApply::class)->run($profile->fresh(), 5);
    expect(AutoApplication::query()->where('job_title', 'Network Engineer')->sole()->to_email)->toBe('jobs@other.co.zw');
});

it('keeps to the daily limit', function () {
    $profile = autoApplicant(['daily_limit' => 2]);
    emailJob(['title' => 'IT Officer', 'application_instructions' => 'Email a@one.co.zw']);
    emailJob(['title' => 'Network Engineer', 'application_instructions' => 'Email b@two.co.zw']);
    emailJob(['title' => 'Systems Analyst', 'application_instructions' => 'Email c@three.co.zw']);

    expect(app(AutoApply::class)->run($profile->fresh(), 5)['read'])->toBe(2)
        ->and(app(AutoApply::class)->run($profile->fresh(), 5)['read'])->toBe(0);

    $this->travel(1)->days();
    expect(app(AutoApply::class)->run($profile->fresh(), 5)['read'])->toBe(1);
});

it('records nothing when the writer cannot be reached, so the advert is read again later', function () {
    $profile = autoApplicant();
    emailJob();
    $this->writer->answers = [new WriterUnavailable('The writer could not be reached.')];

    expect(fn () => app(AutoApply::class)->run($profile->fresh(), 5))->toThrow(WriterUnavailable::class);
    expect(AutoApplication::count())->toBe(0);

    $this->artisan('applications:auto-apply')->expectsOutputToContain('could not be reached')->assertSuccessful();

    // A fault with one advert is recorded against it and the run goes on.
    $this->writer->answers = [new RuntimeException('The writer declined this advert.')];
    expect(app(AutoApply::class)->run($profile->fresh(), 5))->toMatchArray(['read' => 1, 'failed' => 1])
        ->and(AutoApplication::sole()->error)->toBe('The writer declined this advert.');
});

it('writes an application again when the person asks, with what they asked for', function () {
    $profile = autoApplicant(['mode' => AutoApplyProfile::MODE_AUTO]);
    emailJob();
    $this->writer->answers = [fakeDraft(['relevant' => false, 'reason' => 'Too senior.'])];
    app(AutoApply::class)->run($profile->fresh(), 5);

    $application = AutoApplication::sole();
    app(AutoApply::class)->queue($application, 'I want to apply regardless.');
    expect($application->fresh()->status)->toBe(ApplicationState::Queued);

    $this->writer->answers = [fakeDraft()];
    $counts = app(AutoApply::class)->run($profile->fresh(), 5);

    // Asked for by hand, so it waits for the person even in automatic mode.
    expect($counts)->toMatchArray(['read' => 1, 'waiting' => 1, 'sent' => 0])
        ->and(end($this->writer->calls)['note'])->toBe('I want to apply regardless.')
        ->and(AutoApplication::sole()->status)->toBe(ApplicationState::Review);
});

it('will not send once the advert has closed', function () {
    $profile = autoApplicant();
    $job = emailJob();
    app(AutoApply::class)->run($profile->fresh(), 5);
    $application = AutoApplication::sole();

    $job->update(['deadline_at' => now()->subMinute()]);

    expect(fn () => app(AutoApply::class)->send($application))->toThrow(RuntimeException::class, 'closed');
    expect($application->fresh()->status)->toBe(ApplicationState::Skipped);
    Mail::assertNotSent(JobApplicationMail::class);
});

it('sends from the emailed link only when the button is pressed', function () {
    $profile = autoApplicant();
    emailJob();
    app(AutoApply::class)->run($profile->fresh(), 5);
    $application = AutoApplication::sole();

    // Without the signature there is nothing to see.
    $this->get("/auto-apply/{$application->id}")->assertForbidden();
    $this->post("/auto-apply/{$application->id}/send")->assertForbidden();

    // Opening the link (as a mail scanner would) shows the page and sends nothing.
    $this->get(ReviewController::link($application))
        ->assertOk()
        ->assertSee('Send to the employer')
        ->assertSee('hr@acme.co.zw')
        ->assertSee('Application for IT Officer');
    Mail::assertNotSent(JobApplicationMail::class);

    $this->get(ReviewController::link($application, 'pdf', ['which' => 'cv']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->post(ReviewController::link($application, 'send'))->assertRedirect();
    Mail::assertSent(JobApplicationMail::class, 1);
    expect($application->fresh()->status)->toBe(ApplicationState::Sent);

    $this->get(ReviewController::link($application))->assertOk()->assertDontSee('Send to the employer')->assertSee('Sent to hr@acme.co.zw');
});

it('lets the person decline from the emailed link', function () {
    $profile = autoApplicant();
    emailJob();
    app(AutoApply::class)->run($profile->fresh(), 5);
    $application = AutoApplication::sole();

    $this->post(ReviewController::link($application, 'skip'))->assertRedirect();

    expect($application->fresh()->status)->toBe(ApplicationState::Skipped)
        ->and($application->fresh()->hasDocuments())->toBeFalse();
    Mail::assertNotSent(JobApplicationMail::class);
});

it('shares the run between people and stops at the run limit', function () {
    config(['auto_apply.per_run' => 2]);
    $first = autoApplicant();
    $second = AutoApplyProfile::create([...$first->only(['allowed', 'enabled', 'mode', 'cv_template', 'cover_template', 'categories', 'daily_limit', 'jobs_since']),
        'user_id' => User::factory()->candidate()->create()->id, 'last_checked_at' => now()->subHour()]);
    emailJob(['title' => 'IT Officer', 'application_instructions' => 'Email a@one.co.zw']);
    emailJob(['title' => 'Network Engineer', 'application_instructions' => 'Email b@two.co.zw']);

    $this->artisan('applications:auto-apply')->expectsOutputToContain('Read 2')->assertSuccessful();

    // The person never checked goes first and uses the whole run; the other waits for the next.
    expect(AutoApplication::query()->where('user_id', $first->user_id)->count())->toBe(2)
        ->and(AutoApplication::query()->where('user_id', $second->user_id)->count())->toBe(0);

    $this->artisan('applications:auto-apply')->expectsOutputToContain('Read 2')->assertSuccessful();
    expect(AutoApplication::query()->where('user_id', $second->user_id)->count())->toBe(2);
});

it('lists what would be read without writing anything on a dry run', function () {
    autoApplicant();
    emailJob();

    $this->artisan('applications:auto-apply --dry-run')->expectsOutputToContain('IT Officer')->assertSuccessful();

    expect(AutoApplication::count())->toBe(0)->and($this->writer->calls)->toBe([]);
});
