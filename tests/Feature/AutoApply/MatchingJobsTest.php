<?php

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Domains\AutoApply\Services\JobMatcher;
use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Jobs\Models\Job;
use App\Filament\Candidate\Resources\MatchingJobResource;
use App\Filament\Candidate\Resources\MatchingJobResource\Pages\ManageMatchingJobs;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/Fakes.php';

/*
| "Jobs for me" at /account: every open advert that fits what the person
| asked for, where each stands for them, and their own say over each one.
*/

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    [$this->writer, $this->printer] = fakeAutoApply();
});

function onJobsForMe(User $user): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('candidate'));
}

/** The row as the page loads it, with where it stands for the signed-in person. */
function listed(int $id): Job
{
    return MatchingJobResource::getEloquentQuery()->findOrFail($id);
}

it('lists every open advert that fits, however it is applied to, and nothing else', function () {
    $profile = autoApplicant(['keywords' => ['IT', 'network'], 'excluded_keywords' => ['intern']]);
    onJobsForMe($profile->user);

    $byEmail = emailJob(['title' => 'IT Officer']);
    $onTheirSite = emailJob(['title' => 'Network Engineer', 'application_instructions' => null, 'apply_url' => 'https://careers.example.com/apply/9']);
    // Older than the day auto apply was switched on: still theirs to see.
    $older = emailJob(['title' => 'Senior IT Manager', 'created_at' => now()->subMonths(2)]);

    $otherField = emailJob(['title' => 'IT Auditor'], 'Finance');
    $otherTitle = emailJob(['title' => 'Credit Controller']);
    $excluded = emailJob(['title' => 'IT Intern']);
    $closed = emailJob(['title' => 'IT Technician', 'deadline_at' => now()->subDay()]);

    $this->get('/account/matching-jobs')->assertOk()->assertSee('Jobs for me')->assertSee('Network Engineer');

    Livewire::test(ManageMatchingJobs::class)
        ->assertCanSeeTableRecords([$byEmail, $onTheirSite, $older])
        ->assertCanNotSeeTableRecords([$otherField, $otherTitle, $excluded, $closed])
        ->assertTableActionVisible('apply_for_me', $byEmail)
        // Nothing to email: the person applies there themselves.
        ->assertTableActionHidden('apply_for_me', $onTheirSite)
        ->assertTableActionVisible('applied', $onTheirSite);

    expect(MatchingJobResource::way(listed($byEmail->id)))->toBe('By email')
        ->and(MatchingJobResource::way(listed($onTheirSite->id)))->toBe("On the employer's site")
        ->and(MatchingJobResource::standingLabel(listed($byEmail->id)))->toBe('Not applied');
});

it('asks for fields or title words before it lists anything', function () {
    $profile = autoApplicant(['categories' => [], 'keywords' => []]);
    onJobsForMe($profile->user);
    emailJob();

    $this->get('/account/matching-jobs')->assertOk()->assertSee('Say what you are looking for first');
    expect(MatchingJobResource::ids())->toBe([]);
});

it('is not in the account while the feature is switched off', function () {
    config(['auto_apply.enabled' => false]);
    onJobsForMe(User::factory()->candidate()->create());

    $this->get('/account/matching-jobs')->assertForbidden();
    $this->get('/account')->assertOk()->assertDontSee('Jobs for me');
});

it('sets a job aside as not interested, keeps auto apply off it, and takes it back', function () {
    $profile = autoApplicant();
    onJobsForMe($profile->user);
    $job = emailJob();

    Livewire::test(ManageMatchingJobs::class)->callTableAction('not_interested', $job);

    $row = AutoApplication::sole();
    expect($row->status)->toBe(ApplicationState::Skipped)
        ->and($row->job_title)->toBe('IT Officer')
        ->and(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Not interested')
        ->and(app(JobMatcher::class)->for($profile, 5))->toBe([]);

    // Nothing is written for it, and it does not use up the day's allowance.
    $other = emailJob(['title' => 'Systems Administrator']);
    $counts = app(AutoApply::class)->run($profile->fresh(['user']), 5);
    expect($counts['read'])->toBe(1)->and($this->writer->calls)->toHaveCount(1)->and($this->writer->calls[0]['job']->id)->toBe($other->id);

    Livewire::test(ManageMatchingJobs::class)
        ->assertCanNotSeeTableRecords([$job])
        ->set('activeTab', 'aside')
        ->assertCanSeeTableRecords([$job])
        ->assertCanNotSeeTableRecords([$other])
        ->callTableAction('put_back', $job);

    expect(AutoApplication::query()->where('job_listing_id', $job->id)->exists())->toBeFalse()
        ->and(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Not applied');
});

it('does not send an application the person then turned down', function () {
    $profile = autoApplicant();
    onJobsForMe($profile->user);
    $job = emailJob();
    app(AutoApply::class)->run($profile->fresh(), 5);

    expect(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Waiting for you to send');

    Livewire::test(ManageMatchingJobs::class)->callTableAction('not_interested', $job);

    $application = AutoApplication::sole();
    expect($application->status)->toBe(ApplicationState::Skipped)->and($application->hasDocuments())->toBeFalse();

    // It was written, so it is not thrown away: only written again if they ask.
    Livewire::test(ManageMatchingJobs::class)
        ->set('activeTab', 'aside')
        ->assertTableActionHidden('put_back', $job)
        ->assertTableActionVisible('apply_for_me', $job);
});

it('records a job the person applied for themselves, with the day, and leaves it alone after', function () {
    $profile = autoApplicant();
    onJobsForMe($profile->user);
    $job = emailJob();
    app(AutoApply::class)->run($profile->fresh(), 5);

    Livewire::test(ManageMatchingJobs::class)
        ->callTableAction('applied', $job, ['applied_at' => now()->subDays(3)->toDateString()])
        ->assertHasNoTableActionErrors();

    $entry = ApplicationTracker::sole();
    expect($entry->user_id)->toBe($profile->user_id)
        ->and($entry->job_source)->toBe(JobSource::Listing)
        ->and($entry->job_id)->toBe($job->id)
        ->and($entry->status)->toBe(ApplicationStatus::Applied)
        ->and($entry->applied_at->toDateString())->toBe(now()->subDays(3)->toDateString())
        // The one auto apply had waiting is not sent as well.
        ->and(AutoApplication::sole()->status)->toBe(ApplicationState::Skipped)
        ->and(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Applied '.now()->subDays(3)->format('j M Y'));

    Livewire::test(ManageMatchingJobs::class)
        ->assertCanNotSeeTableRecords([$job])
        ->set('activeTab', 'applied')
        ->assertCanSeeTableRecords([$job])
        ->assertTableActionHidden('applied', $job)
        ->assertTableActionHidden('apply_for_me', $job)
        ->assertTableActionHidden('not_interested', $job);

    // Further along in their own tracker: the list says so.
    $entry->update(['status' => ApplicationStatus::Interview]);
    expect(MatchingJobResource::standingLabel(listed($job->id)))->toStartWith('Interview, applied ');
});

it('shows what auto apply sent as applied, with the day it went, even once the advert has closed', function () {
    $profile = autoApplicant(['mode' => AutoApplyProfile::MODE_AUTO]);
    onJobsForMe($profile->user);
    $job = emailJob();
    app(AutoApply::class)->run($profile->fresh(), 5);

    expect(AutoApplication::sole()->status)->toBe(ApplicationState::Sent)
        ->and(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Applied '.now()->format('j M Y'));

    $job->update(['deadline_at' => now()->subDay()]);

    Livewire::test(ManageMatchingJobs::class)->set('activeTab', 'applied')->assertCanSeeTableRecords([$job]);
    expect(MatchingJobResource::way(listed($job->id)))->toBe('Closed');
});

it('writes an application the person asks for, whatever the run would have chosen', function () {
    $profile = autoApplicant();
    onJobsForMe($profile->user);
    // Posted before they switched on, so no run would pick it up by itself.
    $job = emailJob(['created_at' => now()->subMonths(2)]);

    expect(app(JobMatcher::class)->for($profile, 5))->toBe([]);

    Livewire::test(ManageMatchingJobs::class)->callTableAction('apply_for_me', $job, ['note' => 'Mention my CCNA.']);

    $application = AutoApplication::sole();
    expect($application->status)->toBe(ApplicationState::Queued)
        ->and($application->note)->toBe('Mention my CCNA.')
        ->and(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Being written');

    app(AutoApply::class)->run($profile->fresh(), 5);

    expect($application->fresh()->status)->toBe(ApplicationState::Review)
        ->and($this->writer->calls[0]['note'])->toBe('Mention my CCNA.')
        ->and(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Waiting for you to send');
});

it('offers no writing to an account that auto apply is not switched on for', function () {
    $profile = autoApplicant(['allowed' => false]);
    onJobsForMe($profile->user);
    $job = emailJob();

    Livewire::test(ManageMatchingJobs::class)
        ->assertCanSeeTableRecords([$job])
        ->assertTableActionHidden('apply_for_me', $job)
        ->assertTableActionVisible('applied', $job)
        ->assertTableActionVisible('not_interested', $job);

    expect(fn () => app(AutoApply::class)->request($profile, $job))->toThrow(RuntimeException::class);
});

it('keeps each person\'s list their own', function () {
    $mine = autoApplicant();
    $theirs = autoApplicant();
    $job = emailJob();

    app(AutoApply::class)->decline($theirs->user, $job);
    app(AutoApply::class)->appliedByHand($theirs->user, $second = emailJob(['title' => 'Helpdesk Technician']));

    onJobsForMe($mine->user);

    expect(MatchingJobResource::standingLabel(listed($job->id)))->toBe('Not applied')
        ->and(MatchingJobResource::standingLabel(listed($second->id)))->toBe('Not applied');

    Livewire::test(ManageMatchingJobs::class)->assertCanSeeTableRecords([$job, $second]);
});

it('sets several jobs aside at once and leaves the ones applied for', function () {
    $profile = autoApplicant();
    onJobsForMe($profile->user);
    $first = emailJob(['title' => 'IT Officer']);
    $second = emailJob(['title' => 'Helpdesk Technician']);
    $applied = emailJob(['title' => 'Systems Administrator']);
    app(AutoApply::class)->appliedByHand($profile->user, $applied);

    Livewire::test(ManageMatchingJobs::class)
        ->set('activeTab', 'all')
        ->callTableBulkAction('not_interested_all', [$first, $second, $applied]);

    expect(AutoApplication::query()->where('status', ApplicationState::Skipped->value)->pluck('job_listing_id')->sort()->values()->all())
        ->toBe(collect([$first->id, $second->id])->sort()->values()->all())
        ->and(MatchingJobResource::standingLabel(listed($applied->id)))->toStartWith('Applied ');
});
