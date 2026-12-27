<?php

use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Models\Document;
use App\Domains\Candidate\Models\JobAlert;
use App\Domains\Candidate\Models\SavedJob;
use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\JobPost;
use App\Filament\Candidate\Pages\MyProfile;
use App\Filament\Candidate\Resources\CvResource\Pages\ManageCvs;
use App\Filament\Candidate\Resources\DocumentResource\Pages\ManageDocuments;
use App\Filament\Candidate\Resources\JobAlertResource\Pages\ManageJobAlerts;
use App\Filament\Candidate\Resources\MyApplicationResource\Pages\ListMyApplications;
use App\Filament\Candidate\Resources\SavedJobResource\Pages\ManageSavedJobs;
use App\Filament\Candidate\Resources\TrackerResource\Pages\ManageTracker;
use App\Filament\Candidate\Widgets\MyLatestApplications;
use App\Filament\Candidate\Widgets\MyStats;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| "My account" at /account (the candidate Filament panel): who gets in, that a
| job seeker only ever sees their own rows, and what they can do there.
*/

function jobSeeker(): User
{
    $user = User::factory()->candidate()->create();

    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('candidate'));

    return $user;
}

it('sends guests to the sign-in page and keeps other account types out', function () {
    $this->get('/account')->assertRedirect('/account/login');
    $this->get('/account/login')->assertOk();
    $this->get('/account/register')->assertOk();

    $this->actingAs(User::factory()->employer()->create());
    $this->get('/account')->assertForbidden();
});

it('renders every account screen for a job seeker', function () {
    $user = jobSeeker();
    $application = Application::factory()->create(['candidate_user_id' => $user->id, 'job_post_id' => JobPost::factory()->live()]);
    $application->interviews()->create(['scheduled_at' => now()->addDays(2), 'mode' => 'in_person', 'location' => '1 First Street', 'notes' => 'PRIVATE PANEL NOTE']);
    $application->notes()->create(['author_user_id' => User::factory()->employer()->create()->id, 'body' => 'PRIVATE EMPLOYER NOTE']);
    $application->update(['rating' => 2, 'tags' => ['PRIVATE TAG']]);

    foreach (['/account', '/account/applications', "/account/applications/{$application->id}", '/account/tracker', '/account/saved-jobs', '/account/job-alerts', '/account/documents', '/account/cvs', '/account/my-profile', '/account/profile'] as $path) {
        $response = $this->get($path);
        expect($response->status())->toBe(200, "{$path} answered {$response->status()}");
    }

    // The application page shows the interview, never the employer's private side.
    $this->get("/account/applications/{$application->id}")
        ->assertSee('1 First Street')
        ->assertDontSee('PRIVATE PANEL NOTE')
        ->assertDontSee('PRIVATE EMPLOYER NOTE')
        ->assertDontSee('PRIVATE TAG');

    Livewire::test(MyStats::class)->assertOk()->assertSee('Applications sent')->assertSee('Upcoming interviews');
    Livewire::test(MyLatestApplications::class)->assertOk()->assertSee($application->jobPost->title);
});

it('only ever lists the signed-in person\'s own rows', function () {
    $user = jobSeeker();
    $other = User::factory()->candidate()->create();

    $mine = Application::factory()->create(['candidate_user_id' => $user->id]);
    $theirs = Application::factory()->create(['candidate_user_id' => $other->id]);
    Livewire::test(ListMyApplications::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
    $this->get("/account/applications/{$theirs->id}")->assertNotFound();

    $myTracked = ApplicationTracker::factory()->create(['user_id' => $user->id]);
    $theirTracked = ApplicationTracker::factory()->create(['user_id' => $other->id]);
    Livewire::test(ManageTracker::class)->assertCanSeeTableRecords([$myTracked])->assertCanNotSeeTableRecords([$theirTracked]);

    $mySaved = SavedJob::factory()->create(['user_id' => $user->id]);
    $theirSaved = SavedJob::factory()->create(['user_id' => $other->id]);
    Livewire::test(ManageSavedJobs::class)->assertCanSeeTableRecords([$mySaved])->assertCanNotSeeTableRecords([$theirSaved]);

    $myAlert = JobAlert::factory()->create(['user_id' => $user->id]);
    $theirAlert = JobAlert::factory()->create(['user_id' => $other->id]);
    Livewire::test(ManageJobAlerts::class)->assertCanSeeTableRecords([$myAlert])->assertCanNotSeeTableRecords([$theirAlert]);

    $myDocument = Document::factory()->create(['user_id' => $user->id]);
    $theirDocument = Document::factory()->create(['user_id' => $other->id]);
    Livewire::test(ManageDocuments::class)->assertCanSeeTableRecords([$myDocument])->assertCanNotSeeTableRecords([$theirDocument]);

    $myCv = Cv::factory()->create(['user_id' => $user->id]);
    $theirCv = Cv::factory()->create(['user_id' => $other->id]);
    Livewire::test(ManageCvs::class)->assertCanSeeTableRecords([$myCv])->assertCanNotSeeTableRecords([$theirCv]);
});

it('withdraws an open application and offers nothing on a closed one', function () {
    $user = jobSeeker();
    $open = Application::factory()->create(['candidate_user_id' => $user->id]);
    $closed = Application::factory()->create(['candidate_user_id' => $user->id, 'status' => 'rejected']);

    Livewire::test(ListMyApplications::class)
        ->assertTableActionHidden('withdraw', $closed)
        ->callTableAction('withdraw', $open);

    expect($open->refresh()->status)->toBe(ApplicationStatus::Withdrawn)
        ->and($closed->refresh()->status)->toBe(ApplicationStatus::Rejected);
});

it('saves the profile and reports how complete it is', function () {
    $user = jobSeeker();

    expect(MyProfile::completeness(null))->toBe(0);

    Livewire::test(MyProfile::class)
        ->assertFormSet(['contact_email' => $user->email, 'preferred_hub' => 'zimbabwe'])
        ->fillForm([
            'headline' => 'Accountant with 5 years in retail finance',
            'category' => 'Accounting & Finance',
            'location' => 'Bulawayo',
            'years_experience' => 5,
            'skills' => ['Sage Pastel', 'Excel'],
            'contact_phone' => '+263 77 123 4567',
            'salary_currency' => 'usd',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile = CandidateProfile::where('user_id', $user->id)->sole();
    expect($profile->headline)->toBe('Accountant with 5 years in retail finance')
        ->and($profile->skills)->toBe(['Sage Pastel', 'Excel'])
        ->and($profile->contact_phone)->toBe('+263 77 123 4567')
        ->and($profile->salary_currency)->toBe('USD')
        ->and(MyProfile::completeness($profile))->toBe(75);

    // Opening the page again shows what was saved, private contact included.
    Livewire::test(MyProfile::class)->assertFormSet(['location' => 'Bulawayo', 'contact_phone' => '+263 77 123 4567']);
});

it('tracks a job, sets up an alert and keeps the owner out of the form', function () {
    $user = jobSeeker();
    $other = User::factory()->candidate()->create();

    Livewire::test(ManageTracker::class)
        ->callAction('create', ['job_title' => 'Bookkeeper', 'company_name' => 'Delta', 'status' => 'applied', 'user_id' => $other->id])
        ->assertHasNoActionErrors();

    expect(ApplicationTracker::where('job_title', 'Bookkeeper')->sole()->user_id)->toBe($user->id);

    Livewire::test(ManageJobAlerts::class)
        ->callAction('create', ['hub' => 'zimbabwe', 'frequency' => 'weekly', 'keywords' => 'accountant', 'filters' => ['category' => 'Accounting & Finance'], 'is_active' => true])
        ->assertHasNoActionErrors();

    $alert = JobAlert::where('user_id', $user->id)->sole();
    expect($alert->frequency->value)->toBe('weekly')
        ->and($alert->filters)->toBe(['category' => 'Accounting & Finance']);
});

it('uploads a document to the private disk and removes the file with the row', function () {
    Storage::fake('local');
    $user = jobSeeker();

    Livewire::test(ManageDocuments::class)
        ->callAction('upload', ['type' => 'certificate', 'file' => [UploadedFile::fake()->create('degree.pdf', 120, 'application/pdf')]])
        ->assertHasNoActionErrors();

    $document = Document::where('user_id', $user->id)->sole();
    expect($document->original_name)->toBe('degree.pdf')
        ->and($document->type->value)->toBe('certificate')
        ->and($document->path)->toStartWith("candidate/{$user->id}/documents/");
    Storage::disk('local')->assertExists($document->path);

    Livewire::test(ManageDocuments::class)->callTableAction('delete', $document);
    Storage::disk('local')->assertMissing($document->path);
    expect(Document::count())->toBe(0);
});

it('makes one CV the main one', function () {
    $user = jobSeeker();
    $first = Cv::factory()->create(['user_id' => $user->id, 'is_primary' => true]);
    $second = Cv::factory()->create(['user_id' => $user->id, 'is_primary' => false]);

    Livewire::test(ManageCvs::class)->callTableAction('primary', $second);

    expect($second->refresh()->is_primary)->toBeTrue()
        ->and($first->refresh()->is_primary)->toBeFalse();
});
