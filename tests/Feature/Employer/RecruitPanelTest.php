<?php

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ApplicationInterview;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Notifications\ApplicationStatusUpdated;
use App\Domains\Employer\Notifications\EmployerMessage;
use App\Domains\Employer\Notifications\InterviewScheduled;
use App\Filament\Employer\Pages\CompanyProfile;
use App\Filament\Employer\Pages\WebsiteWidget;
use App\Filament\Employer\Resources\ApplicationResource\Pages\ListApplications;
use App\Filament\Employer\Resources\ApplicationResource\Pages\ViewApplication;
use App\Filament\Employer\Resources\InterviewResource\Pages\ListInterviews;
use App\Filament\Employer\Resources\JobPostResource\Pages\CreateJobPost;
use App\Filament\Employer\Resources\JobPostResource\Pages\ListJobPosts;
use App\Filament\Employer\Widgets\HiringStats;
use App\Filament\Employer\Widgets\LatestApplicants;
use App\Filament\Employer\Widgets\UpcomingInterviews;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
| The recruitment workspace at /recruit (the employer Filament panel): who gets
| in, that an employer only ever sees their own company's rows, and the hiring
| actions (stages, notes, interviews, email).
*/

/** Sign an employer in on the panel, with a company unless told otherwise. */
function recruiter(bool $withCompany = true): array
{
    $user = User::factory()->employer()->create();
    $profile = $withCompany ? EmployerProfile::factory()->create(['user_id' => $user->id]) : null;

    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('employer'));

    return [$user, $profile];
}

it('sends guests to the sign-in page and keeps other account types out', function () {
    $this->get('/recruit')->assertRedirect('/recruit/login');
    $this->get('/recruit/login')->assertOk()->assertSee('panel/enter', false);
    $this->get('/recruit/register')->assertOk();

    $this->actingAs(User::factory()->candidate()->create());
    $this->get('/recruit')->assertForbidden();

    $this->actingAs(User::factory()->admin()->create());
    $this->get('/recruit/applicants')->assertForbidden();
});

it('leads a new employer to the company form first, then lets them in', function () {
    [$user] = recruiter(withCompany: false);

    $this->get('/recruit')->assertRedirect('/recruit/company-profile');
    $this->get('/recruit/jobs')->assertRedirect('/recruit/company-profile');
    $this->get('/recruit/company-profile')->assertOk()->assertSee('Save and continue');

    Livewire::test(CompanyProfile::class)
        ->fillForm(['company_name' => 'Kariba Foods', 'industry' => 'Manufacturing', 'contact_email' => 'hr@karibafoods.test'])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile = EmployerProfile::where('user_id', $user->id)->sole();
    expect($profile->company_name)->toBe('Kariba Foods')
        ->and($profile->slug)->toBe('kariba-foods')
        ->and($profile->verification_status->value)->toBe('pending');

    $this->get('/recruit')->assertOk()->assertSee('Recruitment dashboard');
});

it('renders every workspace screen for an employer', function () {
    [, $profile] = recruiter();
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $application = Application::factory()->create(['job_post_id' => $post->id, 'answers' => null]);
    $application->interviews()->create(['scheduled_at' => now()->addDays(2), 'mode' => 'video', 'location' => 'https://meet.example.test/abc']);

    foreach (['/recruit', '/recruit/jobs', '/recruit/jobs/create', "/recruit/jobs/{$post->id}/edit", '/recruit/applicants', "/recruit/applicants/{$application->id}", '/recruit/interviews', '/recruit/company-profile', '/recruit/website-widget', '/recruit/profile'] as $path) {
        $response = $this->get($path);
        expect($response->status())->toBe(200, "{$path} answered {$response->status()}");
    }

    Livewire::test(HiringStats::class)->assertOk()->assertSee('Live jobs')->assertSee('New applicants');
    Livewire::test(LatestApplicants::class)->assertOk()->assertSee($application->applicant_name);
    Livewire::test(UpcomingInterviews::class)->assertOk()->assertSee($application->applicant_name);
});

it('never shows or opens another company\'s jobs and applicants', function () {
    [, $mine] = recruiter();
    $myPost = JobPost::factory()->create(['employer_profile_id' => $mine->id, 'title' => 'My Own Vacancy']);
    $myApplication = Application::factory()->create(['job_post_id' => $myPost->id]);

    $theirPost = JobPost::factory()->create(['title' => 'Somebody Elses Vacancy']);
    $theirApplication = Application::factory()->create(['job_post_id' => $theirPost->id]);
    $theirInterview = $theirApplication->interviews()->create(['scheduled_at' => now()->addDay()]);

    Livewire::test(ListJobPosts::class)->assertCanSeeTableRecords([$myPost])->assertCanNotSeeTableRecords([$theirPost]);
    Livewire::test(ListApplications::class)->assertCanSeeTableRecords([$myApplication])->assertCanNotSeeTableRecords([$theirApplication]);
    Livewire::test(ListInterviews::class, ['activeTab' => 'all'])->assertCanNotSeeTableRecords([$theirInterview]);

    $this->get("/recruit/jobs/{$theirPost->id}/edit")->assertNotFound();
    $this->get("/recruit/applicants/{$theirApplication->id}")->assertNotFound();
});

it('posts a job as a draft or straight to review, never live', function () {
    [, $profile] = recruiter();

    Livewire::test(CreateJobPost::class)
        ->fillForm(['title' => 'Stores Controller', 'description' => '<p>Runs the stores.</p><script>alert(1)</script>', 'hub' => 'zimbabwe'])
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = JobPost::where('title', 'Stores Controller')->sole();
    expect($draft->status)->toBe(JobPostStatus::Draft)
        ->and($draft->employer_profile_id)->toBe($profile->id)
        ->and($draft->is_featured)->toBeFalse()
        ->and($draft->description)->not->toContain('script');

    Livewire::test(CreateJobPost::class)
        ->fillForm(['title' => 'Fleet Manager', 'description' => '<p>Runs the fleet.</p>', 'hub' => 'zimbabwe'])
        ->callAction('createAndSubmit')
        ->assertHasNoFormErrors();

    expect(JobPost::where('title', 'Fleet Manager')->sole()->status)->toBe(JobPostStatus::Pending);

    Livewire::test(ListJobPosts::class)->callTableAction('submit', $draft);
    expect($draft->refresh()->status)->toBe(JobPostStatus::Pending);
});

it('closes and renews a job', function () {
    [, $profile] = recruiter();
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);

    Livewire::test(ListJobPosts::class)->callTableAction('close', $post);
    expect($post->refresh()->status)->toBe(JobPostStatus::Closed);

    Livewire::test(ListJobPosts::class)->callTableAction('renew', $post);
    expect($post->refresh()->status)->toBe(JobPostStatus::Live)
        ->and($post->expires_at->isFuture())->toBeTrue();
});

it('moves an applicant through the pipeline and only emails when asked', function () {
    Notification::fake();
    [, $profile] = recruiter();
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $application = Application::factory()->create(['job_post_id' => $post->id]);

    Livewire::test(ListApplications::class)->callTableAction('shortlist', $application);
    expect($application->refresh()->status)->toBe(ApplicationStatus::Shortlisted)
        ->and($application->status_changed_at)->not->toBeNull();
    Notification::assertNothingSent();

    Livewire::test(ListApplications::class)
        ->callTableAction('move', $application, ['status' => 'offer', 'notify' => true])
        ->assertHasNoTableActionErrors();
    expect($application->refresh()->status)->toBe(ApplicationStatus::Offer);
    Notification::assertSentTo($application->candidate, ApplicationStatusUpdated::class);

    $second = Application::factory()->create(['job_post_id' => $post->id]);
    Livewire::test(ListApplications::class)
        ->callTableBulkAction('move', [$application, $second], ['status' => 'rejected', 'notify' => false]);
    expect($application->refresh()->status)->toBe(ApplicationStatus::Rejected)
        ->and($second->refresh()->status)->toBe(ApplicationStatus::Rejected);
});

it('adds an applicant by hand and shows the pipeline tabs', function () {
    [, $profile] = recruiter();
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $other = JobPost::factory()->create();

    Livewire::test(ListApplications::class)
        ->callAction('create', [
            'job_post_id' => $post->id,
            'applicant_name' => 'Rudo Chikwanha',
            'applicant_email' => 'rudo@example.test',
            'applicant_phone' => '+263 77 000 1111',
            'source' => 'referral',
            'status' => 'shortlisted',
            'rating' => 4,
            'tags' => ['ACCA'],
        ])
        ->assertHasNoActionErrors();

    $application = Application::where('applicant_email', 'rudo@example.test')->sole();
    expect($application->candidate_user_id)->toBeNull()
        ->and($application->source)->toBe('referral')
        ->and($application->status)->toBe(ApplicationStatus::Shortlisted)
        ->and($application->rating)->toBe(4)
        ->and($application->tags)->toBe(['ACCA']);

    // A job of another company is not on offer.
    Livewire::test(ListApplications::class)
        ->callAction('create', ['job_post_id' => $other->id, 'applicant_name' => 'Nope', 'source' => 'manual', 'status' => 'new'])
        ->assertHasActionErrors(['job_post_id']);

    Livewire::test(ListApplications::class, ['activeTab' => 'shortlisted'])->assertCanSeeTableRecords([$application]);
    Livewire::test(ListApplications::class, ['activeTab' => 'new'])->assertCanNotSeeTableRecords([$application]);
});

it('notes, rates, interviews and emails an applicant from their page', function () {
    Notification::fake();
    [$user, $profile] = recruiter();
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $application = Application::create([
        'job_post_id' => $post->id, 'applicant_name' => 'Imported Person', 'applicant_email' => 'imported@example.test', 'source' => 'import',
    ]);

    $page = Livewire::test(ViewApplication::class, ['record' => $application->id])->assertOk()->assertSee('Imported Person');

    $page->callAction('note', ['body' => 'Called her, available from January.'])->assertHasNoActionErrors();
    expect($application->notes()->sole()->author_user_id)->toBe($user->id);

    $page->callAction('score', ['rating' => 5, 'tags' => ['Available now']])->assertHasNoActionErrors();
    expect($application->refresh()->rating)->toBe(5)->and($application->tags)->toBe(['Available now']);

    $page->callAction('interview', [
        'scheduled_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
        'duration_minutes' => 60,
        'mode' => 'in_person',
        'location' => '12 Samora Machel Avenue, Harare',
        'notify' => true,
        'message' => 'Bring your ID.',
    ])->assertHasNoActionErrors();

    $interview = ApplicationInterview::where('application_id', $application->id)->sole();
    expect($interview->duration_minutes)->toBe(60)
        ->and($interview->created_by_user_id)->toBe($user->id)
        ->and($application->refresh()->status)->toBe(ApplicationStatus::Interview);

    // No account behind this applicant: the invitation goes to the address on the application.
    Notification::assertSentTo(new AnonymousNotifiable, InterviewScheduled::class,
        fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'imported@example.test');

    $page->callAction('message', ['subject' => 'Documents', 'body' => 'Please send certified copies.'])->assertHasNoActionErrors();
    Notification::assertSentTo(new AnonymousNotifiable, EmployerMessage::class);
    expect($application->notes()->count())->toBe(2);

    // The interview shows in the diary, and its outcome can be recorded.
    Livewire::test(ListInterviews::class)
        ->assertCanSeeTableRecords([$interview])
        ->callTableAction('edit', $interview, ['outcome' => 'passed'])
        ->assertHasNoTableActionErrors();
    expect($interview->refresh()->outcome)->toBe('passed');
});

it('writes mail an applicant can read for each notification', function () {
    $profile = EmployerProfile::factory()->create(['company_name' => 'Kariba Foods', 'contact_email' => 'hr@karibafoods.test']);
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id, 'title' => 'Stores Controller']);
    $application = Application::create(['job_post_id' => $post->id, 'applicant_name' => 'Tariro', 'applicant_email' => 't@example.test', 'status' => 'rejected']);
    $interview = $application->interviews()->create(['scheduled_at' => now()->addDay(), 'mode' => 'phone', 'location' => '+263 77 123 4567']);

    $status = (new ApplicationStatusUpdated($application))->toMail(new AnonymousNotifiable);
    expect($status->subject)->toContain('Stores Controller')
        ->and(implode(' ', $status->introLines))->toContain('Kariba Foods')->toContain('not to take your application further');

    $invite = (new InterviewScheduled($interview, 'Bring your ID.'))->toMail(new AnonymousNotifiable);
    expect(implode(' ', $invite->introLines))->toContain('Phone call')->toContain('+263 77 123 4567')->toContain('Bring your ID.')
        ->and($invite->replyTo[0][0])->toBe('hr@karibafoods.test');

    $message = (new EmployerMessage($application, 'Documents', "First paragraph.\n\nSecond paragraph."))->toMail(new AnonymousNotifiable);
    expect($message->subject)->toBe('Documents')
        ->and($message->introLines)->toContain('First paragraph.')->toContain('Second paragraph.');
});

it('creates and replaces the website widget code', function () {
    [, $profile] = recruiter();

    $page = Livewire::test(WebsiteWidget::class)->assertOk()->assertSee('You do not have a code yet');

    $page->callAction('token');
    $token = $profile->refresh()->embed_token;
    expect($token)->not->toBeNull();
    $page->assertSee($token);

    $page->fillForm(['theme' => 'dark', 'max_jobs' => 5, 'hub' => 'remote'])->call('saveSettings')->assertHasNoFormErrors();
    expect($profile->refresh()->resolvedEmbedSettings())->toMatchArray(['theme' => 'dark', 'max_jobs' => 5, 'hub' => 'remote', 'branding' => true]);

    $page->callAction('revoke');
    expect($profile->refresh()->embed_token)->toBeNull();
});
