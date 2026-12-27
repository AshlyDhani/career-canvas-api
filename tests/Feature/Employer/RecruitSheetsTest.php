<?php

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Services\ApplicantSheet;
use App\Domains\Employer\Services\JobPostSheet;
use App\Filament\Employer\Resources\ApplicationResource\Pages\ListApplications;
use App\Filament\Employer\Resources\JobPostResource\Pages\ListJobPosts;
use App\Models\User;
use App\Support\Spreadsheet;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
| Excel and CSV in and out of the recruitment workspace: the file layer, the
| applicant and job importers, and the Import / Export buttons themselves.
*/

/** An employer with a company, signed in on the panel. */
function sheetRecruiter(): array
{
    $user = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $user->id]);

    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('employer'));

    return [$user, $profile];
}

/** A CSV upload built from rows of cells. */
function sheetUpload(string $name, array $rows): UploadedFile
{
    $handle = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    rewind($handle);
    $content = stream_get_contents($handle);
    fclose($handle);

    return UploadedFile::fake()->createWithContent($name, $content);
}

it('writes and reads a sheet in both formats', function (string $format) {
    $path = Spreadsheet::write(
        ['Full Name', 'E-mail', 'Phone', 'Tags'],
        [
            ['Tariro Moyo', 'tariro@example.com', '+263 77 123 4567', ['ACCA', 'Sage']],
            ['', '', '', ''],
            ['=HYPERLINK("http://bad")', 'x@example.com', '0771234567', null],
        ],
        $format,
    );

    $sheet = Spreadsheet::read($path, $format);
    @unlink($path);

    expect($sheet['headings'])->toBe(['full_name', 'e_mail', 'phone', 'tags'])
        ->and($sheet['rows'])->toHaveCount(2)
        ->and($sheet['rows'][0])->toBe(['full_name' => 'Tariro Moyo', 'e_mail' => 'tariro@example.com', 'phone' => '+263 77 123 4567', 'tags' => 'ACCA, Sage'])
        ->and($sheet['truncated'])->toBeFalse()
        ->and(Spreadsheet::pick($sheet['rows'][0], ['Email', 'E mail']))->toBe('tariro@example.com');

    // A cell that would run as a formula in Excel is defused in CSV only.
    expect($sheet['rows'][1]['full_name'])->toBe($format === 'csv' ? '\'=HYPERLINK("http://bad")' : '=HYPERLINK("http://bad")');
})->with(['csv', 'xlsx'])->skip(fn () => ! Spreadsheet::xlsxAvailable(), 'PHP zip extension is not loaded');

it('refuses a file that is not a sheet', function () {
    Spreadsheet::read(__FILE__, 'pdf');
})->throws(InvalidArgumentException::class, 'Upload an Excel file');

it('imports applicants, files them under the right job and explains what it skipped', function () {
    [$user, $profile] = sheetRecruiter();
    $clerk = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id, 'title' => 'Accounts Clerk']);
    $driver = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id, 'title' => 'Driver']);
    $foreign = JobPost::factory()->live()->create(['title' => 'Secret Role']);

    $rows = [
        ['name' => 'Tariro Moyo', 'email' => 'Tariro@Example.com', 'phone' => '+263 77 123 4567', 'job' => 'accounts clerk', 'status' => 'Shortlisted', 'rating' => '4', 'tags' => 'ACCA; Sage', 'source' => 'Email', 'applied_on' => '2026-12-01', 'notes' => 'Strong on Sage.'],
        ['name' => 'Farai Ncube', 'email' => '', 'phone' => '0712000000', 'job' => '', 'status' => '', 'rating' => '9', 'tags' => '', 'source' => '', 'applied_on' => '', 'notes' => ''],
        ['name' => '', 'email' => '', 'job' => 'Driver'],
        ['name' => 'Bad Email', 'email' => 'not-an-email', 'job' => 'Driver'],
        ['name' => 'Lost Soul', 'email' => 'lost@example.com', 'job' => 'Secret Role'],
    ];

    $result = app(ApplicantSheet::class)->import($profile, $rows, $user->id, $driver);

    // "Secret Role" is another company's job, so to this employer it is a
    // title that matches nothing: skipped, not filed under the default job.
    expect($result['created'])->toBe(2)
        ->and($result['updated'])->toBe(0)
        ->and($result['skipped'])->toHaveCount(3)
        ->and($result['skipped'][0])->toContain('Row 4')
        ->and($result['skipped'][1])->toContain('not-an-email')
        ->and($result['skipped'][2])->toContain('no job of yours is called "Secret Role"')
        ->and(Application::where('job_post_id', $foreign->id)->count())->toBe(0);

    $tariro = Application::where('applicant_email', 'tariro@example.com')->sole();
    expect($tariro->job_post_id)->toBe($clerk->id)
        ->and($tariro->candidate_user_id)->toBeNull()
        ->and($tariro->status)->toBe(ApplicationStatus::Shortlisted)
        ->and($tariro->rating)->toBe(4)
        ->and($tariro->tags)->toBe(['ACCA', 'Sage'])
        ->and($tariro->source)->toBe('email')
        ->and($tariro->applied_at->toDateString())->toBe('2026-12-01')
        ->and($tariro->notes()->sole()->body)->toBe('Strong on Sage.');

    $farai = Application::where('applicant_name', 'Farai Ncube')->sole();
    expect($farai->job_post_id)->toBe($driver->id)
        ->and($farai->status)->toBe(ApplicationStatus::New)
        ->and($farai->rating)->toBeNull()
        ->and($farai->source)->toBe('import');

    // The same sheet again updates in place: no doubles, no repeated note,
    // and a blank status never resets a real one.
    $rows[0]['status'] = '';
    $rows[0]['rating'] = '5';
    $again = app(ApplicantSheet::class)->import($profile, $rows, $user->id, $driver);

    expect($again['created'])->toBe(0)
        ->and($again['updated'])->toBe(2)
        ->and(Application::count())->toBe(2)
        ->and($tariro->refresh()->rating)->toBe(5)
        ->and($tariro->status)->toBe(ApplicationStatus::Shortlisted)
        ->and($tariro->notes()->count())->toBe(1);
});

it('skips rows with no job when no default job is picked', function () {
    [$user, $profile] = sheetRecruiter();
    JobPost::factory()->live()->create(['title' => 'Secret Role']);

    $result = app(ApplicantSheet::class)->import($profile, [
        ['name' => 'A', 'email' => 'a@example.com', 'job' => 'Secret Role'],
        ['name' => 'B', 'email' => 'b@example.com'],
    ], $user->id);

    expect($result['created'])->toBe(0)
        ->and($result['skipped'][0])->toContain('no job of yours is called "Secret Role"')
        ->and($result['skipped'][1])->toContain('no job given');
});

it('exports the applicants an employer sees, with notes', function () {
    [$user, $profile] = sheetRecruiter();
    $job = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id, 'title' => 'Driver']);
    $application = Application::factory()->create(['job_post_id' => $job->id, 'status' => 'interview', 'rating' => 3, 'tags' => ['Class 2']]);
    $application->notes()->create(['author_user_id' => $user->id, 'body' => 'Clean licence.']);

    $rows = iterator_to_array(app(ApplicantSheet::class)->rows(Application::query()->forEmployer($profile->id)));

    expect($rows)->toHaveCount(1)
        ->and(count($rows[0]))->toBe(count(ApplicantSheet::HEADINGS))
        ->and($rows[0][0])->toBe($application->displayName())
        ->and($rows[0][1])->toBe($application->applicant_email)
        ->and($rows[0][3])->toBe('Driver')
        ->and($rows[0][4])->toBe('Interview')
        ->and($rows[0][6])->toBe('Class 2')
        ->and($rows[0][10])->toBe('Clean licence.');
});

it('imports jobs as drafts and never publishes or doubles them', function () {
    [, $profile] = sheetRecruiter();
    JobPost::factory()->create(['employer_profile_id' => $profile->id, 'title' => 'Driver']);

    $result = app(JobPostSheet::class)->import($profile, [
        ['title' => 'Accounts Clerk', 'description' => "Join our finance team.\n\nRequirements:\n- Diploma in accounting\n- 2 years of experience\n\n<script>alert(1)</script>", 'category' => 'accounting', 'hub' => 'Zimbabwe', 'town_or_city' => 'Harare', 'employment_type' => 'Full time', 'level' => 'Entry', 'work_mode' => 'On-site', 'salary_min' => 'USD 800', 'salary_max' => '600', 'currency' => 'usd', 'salary_per' => 'Month', 'apply_link' => 'javascript:alert(1)', 'status' => 'Live'],
        ['title' => 'driver', 'description' => 'Drive.'],
        ['title' => 'No Body', 'description' => ''],
        ['title' => '', 'description' => 'No title.'],
    ]);

    expect($result['created'])->toBe(1)
        ->and($result['skipped'])->toHaveCount(3)
        ->and($result['skipped'][0])->toContain('already have a job called "driver"');

    $post = JobPost::where('title', 'Accounts Clerk')->sole();
    expect($post->status)->toBe(JobPostStatus::Draft)
        ->and($post->employer_profile_id)->toBe($profile->id)
        ->and($post->description)->toContain('<li>Diploma in accounting</li>')
        ->and($post->description)->not->toContain('<script')
        ->and($post->hub)->toBe('zimbabwe')
        ->and($post->location)->toBe('Harare')
        ->and($post->employment_type)->toBe('full_time')
        ->and($post->mode)->toBe('onsite')
        ->and($post->salary_min)->toBe(600)
        ->and($post->salary_max)->toBe(800)
        ->and($post->salary_currency)->toBe('USD')
        ->and($post->salary_period)->toBe('month')
        ->and($post->apply_url)->toBeNull();

    $rows = iterator_to_array(app(JobPostSheet::class)->rows(JobPost::query()->where('employer_profile_id', $profile->id)->orderBy('id')));
    expect($rows)->toHaveCount(2)
        ->and(count($rows[0]))->toBe(count(JobPostSheet::HEADINGS));
});

it('imports and exports from the buttons on the applicants screen', function () {
    Notification::fake();
    [, $profile] = sheetRecruiter();
    $job = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id, 'title' => 'Driver']);
    $theirs = Application::factory()->create();

    Livewire::test(ListApplications::class)
        ->callAction('import', [
            'file' => [sheetUpload('applicants.csv', [
                ['Name', 'Email', 'Phone', 'Status'],
                ['Tariro Moyo', 'tariro@example.com', '+263 77 123 4567', 'Interview'],
                ['Farai Ncube', 'farai@example.com', '', ''],
            ])],
            'job_post_id' => $job->id,
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('2 added, 0 updated');

    expect(Application::where('job_post_id', $job->id)->count())->toBe(2)
        ->and(Application::where('applicant_email', 'tariro@example.com')->sole()->status)->toBe(ApplicationStatus::Interview);

    // An import is bookkeeping: nobody is emailed about a stage it sets.
    Notification::assertNothingSent();

    $format = Spreadsheet::xlsxAvailable() ? 'xlsx' : 'csv';
    $day = now()->format('Y-m-d');

    Livewire::test(ListApplications::class)
        ->callAction('export', ['format' => $format])
        ->assertFileDownloaded("applicants-{$day}.{$format}");

    Livewire::test(ListApplications::class)
        ->callAction('export', ['format' => 'csv'])
        ->assertFileDownloaded("applicants-{$day}.csv")
        ->tap(function ($component) use ($theirs) {
            $csv = base64_decode($component->effects['download']['content']);

            expect($csv)->toContain('tariro@example.com')
                ->toContain('farai@example.com')
                ->not->toContain((string) $theirs->applicant_email);
        });

    Livewire::test(ListApplications::class)
        ->callAction('template')
        ->assertFileDownloaded("applicants-import-template-{$day}.{$format}");
});

it('imports and exports from the buttons on the jobs screen', function () {
    [, $profile] = sheetRecruiter();

    Livewire::test(ListJobPosts::class)
        ->callAction('import', [
            'file' => [sheetUpload('jobs.csv', [
                ['Job Title', 'Job Description', 'Location'],
                ['Stores Controller', 'Runs the stores.', 'Mutare'],
            ])],
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('1 job imported as drafts');

    $post = JobPost::where('employer_profile_id', $profile->id)->sole();
    expect($post->title)->toBe('Stores Controller')
        ->and($post->status)->toBe(JobPostStatus::Draft)
        ->and($post->location)->toBe('Mutare');

    Livewire::test(ListJobPosts::class)
        ->callAction('export', ['format' => 'csv'])
        ->assertFileDownloaded('jobs-'.now()->format('Y-m-d').'.csv');

    Livewire::test(ListJobPosts::class)
        ->callAction('import', ['file' => [UploadedFile::fake()->createWithContent('empty.csv', "Title,Description\n")]])
        ->assertNotified('No rows found');
});
