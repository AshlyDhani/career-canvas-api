<?php

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Mail\JobApplicationMail;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Domains\Candidate\Enums\DocumentType;
use App\Domains\Candidate\Models\Document;
use App\Filament\Candidate\Pages\AutoApplySettings;
use App\Filament\Candidate\Resources\AutoApplicationResource\Pages\ManageAutoApplications;
use App\Filament\Resources\AutoApplicationLogResource\Pages\ManageAutoApplicationLog;
use App\Filament\Resources\AutoApplyProfileResource\Pages\ManageAutoApplyProfiles;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/Fakes.php';
require_once __DIR__.'/../Admin/PanelHelpers.php';

/*
| Auto apply in the two panels: the job seeker's own set-up page and list of
| applications at /account, and the admin's say over who may use it.
*/

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    [$this->writer, $this->printer] = fakeAutoApply();
});

function asJobSeeker(User $user): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('candidate'));
}

it('is not in the account at all while the feature is switched off', function () {
    config(['auto_apply.enabled' => false]);
    asJobSeeker(User::factory()->candidate()->create());

    $this->get('/account/auto-apply')->assertForbidden();
    $this->get('/account/auto-applications')->assertForbidden();
    $this->get('/account')->assertOk()->assertDontSee('Auto apply');
});

it('takes a CV, a cover letter, pictures and certificates, and keeps them the person\'s own', function () {
    $user = User::factory()->candidate()->create();
    asJobSeeker($user);

    $this->get('/account/auto-apply')->assertOk()->assertSee('Your CV and cover letter')->assertSee('Not switched on for your account yet');

    $cv = '<html><head><style>.p{width:210mm}</style><script>bad()</script></head><body><img src="photo.jpg"><h1>Rudo Ncube</h1><p>Network engineer.</p></body></html>';
    $cover = '<html><body><p>Dear Sir</p><p>My letter.</p></body></html>';

    Livewire::test(AutoApplySettings::class)
        ->fillForm([
            'cv_file' => UploadedFile::fake()->createWithContent('my-cv.html', $cv),
            'cover_file' => UploadedFile::fake()->createWithContent('my-letter.html', $cover),
            'picture_files' => [UploadedFile::fake()->image('photo.jpg', 40, 40)],
            'certificate_files' => [UploadedFile::fake()->create('degree.pdf', 120, 'application/pdf')],
            'categories' => ['Technology'],
            'keywords' => ['network', ' network ', 'IT'],
            'daily_limit' => 3,
            'mode' => AutoApplyProfile::MODE_REVIEW,
            'sender_name' => 'Rudo Ncube',
            'reply_to' => 'rudo@example.com',
            'enabled' => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile = AutoApplyProfile::query()->where('user_id', $user->id)->sole();
    $certificate = Document::query()->where('user_id', $user->id)->sole();

    expect($profile->cv_template)->toContain('Rudo Ncube')->not->toContain('<script')
        ->and($profile->cv_template_name)->toBe('my-cv.html')
        ->and($profile->cv_pages)->toBe(1)
        ->and($profile->cover_template)->toContain('My letter.')
        ->and(array_column($profile->assets, 'name'))->toBe(['photo.jpg'])
        ->and(app(AutoApply::class)->missingPictures($profile))->toBe([])
        ->and(app(AutoApply::class)->pictures($profile)['photo.jpg'])->toStartWith('data:image/jpeg;base64,')
        ->and($certificate->type)->toBe(DocumentType::Certificate)
        ->and($profile->document_ids)->toBe([$certificate->id])
        ->and($profile->keywords)->toBe(['network', 'IT'])
        ->and($profile->daily_limit)->toBe(3)
        // Nobody switches it on for themselves: an admin allows it first.
        ->and($profile->allowed)->toBeFalse()
        ->and($profile->enabled)->toBeFalse();

    // Allowed: now the switch holds.
    $profile->forceFill(['allowed' => true])->save();
    Livewire::test(AutoApplySettings::class)->fillForm(['enabled' => true])->call('save')->assertHasNoFormErrors();
    expect($profile->fresh()->enabled)->toBeTrue()->and($profile->fresh()->mayRun())->toBeTrue();
});

it('will not switch on without both files and something to narrow the jobs down', function () {
    $user = User::factory()->candidate()->create();
    asJobSeeker($user);
    AutoApplyProfile::for($user)->forceFill(['allowed' => true])->save();

    Livewire::test(AutoApplySettings::class)
        ->fillForm(['enabled' => true, 'categories' => ['Technology'], 'daily_limit' => 3])
        ->call('save')
        ->assertNotified('Saved, with something to fix');

    expect(AutoApplyProfile::query()->where('user_id', $user->id)->sole()->enabled)->toBeFalse();
});

it('never attaches somebody else\'s document', function () {
    $user = User::factory()->candidate()->create();
    asJobSeeker($user);
    $theirs = Document::factory()->create();

    Livewire::test(AutoApplySettings::class)->set('data.document_ids', [$theirs->id])->set('data.daily_limit', 3)->call('save');

    expect(AutoApplyProfile::query()->where('user_id', $user->id)->sole()->document_ids)->toBe([]);
});

it('shows a job seeker their own applications and lets them send, edit, redo or decline', function () {
    $profile = autoApplicant();
    asJobSeeker($profile->user);
    emailJob();
    app(AutoApply::class)->run($profile->fresh(), 5);
    $mine = AutoApplication::sole();

    $other = autoApplicant();
    $theirs = AutoApplication::create(['user_id' => $other->user_id, 'job_title' => 'Somebody Else Post', 'status' => ApplicationState::Review, 'to_email' => 'x@y.co.zw']);

    $this->get('/account/auto-applications')->assertOk()->assertSee('IT Officer')->assertDontSee('Somebody Else Post');

    Livewire::test(ManageAutoApplications::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs])
        ->callTableAction('edit_email', $mine, ['to_email' => 'Recruit@acme.co.zw', 'subject' => 'Application: IT Officer (Ref 12)', 'body' => 'Dear Madam'])
        ->assertHasNoTableActionErrors();

    expect($mine->fresh()->to_email)->toBe('recruit@acme.co.zw')->and($mine->fresh()->subject)->toBe('Application: IT Officer (Ref 12)');

    Livewire::test(ManageAutoApplications::class)->callTableAction('send', $mine);
    Mail::assertSent(JobApplicationMail::class, fn (JobApplicationMail $mail) => $mail->hasTo('recruit@acme.co.zw') && $mail->hasSubject('Application: IT Officer (Ref 12)'));
    expect($mine->fresh()->status)->toBe(ApplicationState::Sent);

    // Sent: nothing more to do with it.
    $sent = $mine->fresh();
    Livewire::test(ManageAutoApplications::class)
        ->assertTableActionHidden('send', $sent)
        ->assertTableActionHidden('again', $sent)
        ->assertTableActionHidden('skip', $sent);

    $notFit = AutoApplication::create(['user_id' => $profile->user_id, 'job_listing_id' => emailJob(['title' => 'Chief Surgeon'])->id, 'job_title' => 'Chief Surgeon', 'status' => ApplicationState::NotRelevant]);
    Livewire::test(ManageAutoApplications::class)->callTableAction('again', $notFit, ['note' => 'I trained as a nurse.']);
    expect($notFit->fresh()->status)->toBe(ApplicationState::Queued)
        ->and($notFit->fresh()->note)->toBe('I want to apply for this job regardless of fit. I trained as a nurse.');
});

it('gives the admin the say over who may use it, and a log without the letters', function () {
    $profile = autoApplicant(['allowed' => false]);
    emailJob();
    $application = AutoApplication::create(['user_id' => $profile->user_id, 'job_title' => 'IT Officer', 'status' => ApplicationState::Sent, 'to_email' => 'hr@acme.co.zw', 'body' => 'PRIVATE LETTER TEXT', 'input_tokens' => 1500, 'output_tokens' => 900]);
    $newcomer = User::factory()->candidate()->create(['email' => 'new@example.com']);

    panelAdmin();
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->get('/admin/auto-apply')->assertOk()->assertSee('Tendai Moyo');
    $this->get('/admin/auto-apply-log')->assertOk()->assertSee('IT Officer')->assertDontSee('PRIVATE LETTER TEXT');

    Livewire::test(ManageAutoApplyProfiles::class)
        ->assertCanSeeTableRecords([$profile])
        ->callAction('allow', ['email' => 'new@example.com'])
        ->assertHasNoActionErrors()
        ->callAction('allow', ['email' => 'nobody@example.com'])
        ->assertNotified('No job seeker account has that email');

    expect(AutoApplyProfile::query()->where('user_id', $newcomer->id)->sole()->allowed)->toBeTrue();

    Livewire::test(ManageAutoApplicationLog::class)->assertCanSeeTableRecords([$application]);
});
