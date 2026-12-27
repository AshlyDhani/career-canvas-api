<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Admin\Services\AccountRemoval;
use App\Domains\Admin\Services\SubscriberExport;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;
use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Models\CvOrder;
use App\Domains\Monetization\Models\Payment;
use App\Domains\Shared\Enums\Role;
use App\Domains\Shared\Models\Subscriber;
use App\Filament\Resources\CvOrderResource\Pages\ListCvOrders;
use App\Filament\Resources\EmployerProfileResource\Pages\ListEmployerProfiles;
use App\Filament\Resources\JobPostResource\Pages\EditJobPost;
use App\Filament\Resources\JobPostResource\Pages\ListJobPosts;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Filament\Resources\SubscriberResource\Pages\ListSubscribers;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Widgets\AwaitingReview;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

it('approves a pending job post, publishes its listing and audits it', function () {
    $admin = panelAdmin();
    $post = JobPost::factory()->pending()->create(['title' => 'Panel Approved Accountant']);

    expect(Job::where('job_post_id', $post->id)->exists())->toBeFalse();

    Livewire::test(ListJobPosts::class)
        ->assertTableActionVisible('approve', $post)
        ->callTableAction('approve', $post)
        ->assertHasNoTableActionErrors();

    $post->refresh();
    expect($post->status)->toBe(JobPostStatus::Live)
        ->and($post->approved_at)->not->toBeNull()
        ->and($post->published_at)->not->toBeNull()
        ->and((int) round(now()->diffInDays($post->expires_at)))->toBe(30);

    // The observer mirrored it into the public listings.
    $listing = Job::where('job_post_id', $post->id)->first();
    expect($listing)->not->toBeNull()
        ->and($listing->status)->toBe(JobStatus::Published)
        ->and($listing->title)->toBe('Panel Approved Accountant');

    $this->get('/jobs/'.$listing->slug)->assertOk()->assertSee('Panel Approved Accountant');

    $audit = AdminAction::where('action', 'approve_job')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->admin_user_id)->toBe($admin->id)
        ->and($audit->subject_id)->toBe($post->id);
});

it('rejects a job post back to draft, takes the listing down and audits it', function () {
    panelAdmin();
    $post = JobPost::factory()->live()->create();
    $listing = Job::where('job_post_id', $post->id)->first();
    expect($listing->status)->toBe(JobStatus::Published);

    Livewire::test(ListJobPosts::class)
        ->callTableAction('reject', $post, data: ['note' => 'Duplicate of another post'])
        ->assertHasNoTableActionErrors();

    expect($post->refresh()->status)->toBe(JobPostStatus::Draft)
        ->and($post->approved_at)->toBeNull()
        ->and($listing->refresh()->status)->toBe(JobStatus::Closed);

    $audit = AdminAction::where('action', 'reject_job')->first();
    expect($audit?->note)->toBe('Duplicate of another post');
});

it('approves from the dashboard review queue', function () {
    panelAdmin();
    $post = JobPost::factory()->pending()->create();
    $live = JobPost::factory()->live()->create();

    Livewire::test(AwaitingReview::class)
        ->assertCanSeeTableRecords([$post])
        ->assertCanNotSeeTableRecords([$live])
        ->callTableAction('approve', $post);

    expect($post->refresh()->status)->toBe(JobPostStatus::Live);
});

it('keeps the public listing right when a post is edited or deleted in the panel', function () {
    panelAdmin();
    $post = JobPost::factory()->live()->create(['title' => 'Old Title', 'hub' => 'zimbabwe', 'category' => 'Accounting & Finance']);
    $listing = Job::where('job_post_id', $post->id)->first();

    Livewire::test(EditJobPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['title' => 'New Panel Title', 'description' => '<p>Body</p><script>alert(1)</script>'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($listing->refresh()->title)->toBe('New Panel Title')
        ->and($post->refresh()->description)->not->toContain('<script')
        ->and($post->description)->toContain('<p>Body</p>');

    Livewire::test(ListJobPosts::class)->callTableAction('delete', $post);

    expect($post->refresh()->trashed())->toBeTrue()
        ->and($listing->refresh()->status)->toBe(JobStatus::Closed);
});

it('verifies and rejects an employer with an audit entry', function () {
    $admin = panelAdmin();
    $profile = EmployerProfile::factory()->create();

    Livewire::test(ListEmployerProfiles::class)->callTableAction('verify', $profile);

    expect($profile->refresh()->verification_status)->toBe(VerificationStatus::Verified)
        ->and($profile->verified_at)->not->toBeNull()
        ->and(AdminAction::where('action', 'approve_employer')->where('admin_user_id', $admin->id)->exists())->toBeTrue();

    Livewire::test(ListEmployerProfiles::class)->callTableAction('reject', $profile, data: ['note' => 'Fake company']);

    expect($profile->refresh()->verification_status)->toBe(VerificationStatus::Rejected)
        ->and($profile->verified_at)->toBeNull()
        ->and(AdminAction::where('action', 'reject_employer')->exists())->toBeTrue();
});

it('closes an employer\'s live listings when the employer is deleted', function () {
    $admin = panelAdmin();
    $profile = EmployerProfile::factory()->create();
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $listing = Job::where('job_post_id', $post->id)->first();

    Livewire::test(ListEmployerProfiles::class)->callTableAction('delete', $profile);

    expect(EmployerProfile::find($profile->id))->toBeNull()
        ->and($listing->refresh()->status)->toBe(JobStatus::Closed)
        ->and($listing->job_post_id)->toBeNull();
});

it('creates a user with a hashed password', function () {
    panelAdmin();

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'New Editor',
            'email' => 'New.Editor@Example.test',
            'role' => Role::Admin->value,
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'new.editor@example.test')->first();

    expect($user)->not->toBeNull()
        ->and($user->role)->toBe(Role::Admin)
        ->and($user->password)->not->toBe('a-strong-password')
        ->and(Hash::check('a-strong-password', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});

it('keeps the password when it is left blank on edit and changes it when typed', function () {
    panelAdmin();
    $user = User::factory()->create(['password' => 'original-password']);
    $hash = $user->password;

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['name' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->refresh()->name)->toBe('Renamed')->and($user->password)->toBe($hash);

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('brand-new-password', $user->refresh()->password))->toBeTrue();
});

it('does not let an admin delete or demote their own account', function () {
    $admin = panelAdmin();
    $other = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('delete', $admin)
        ->assertTableActionVisible('delete', $other);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->assertActionHidden('delete')
        ->assertFormFieldIsDisabled('role')
        ->fillForm(['name' => 'Still Admin', 'role' => Role::Candidate->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->refresh()->role)->toBe(Role::Admin)->and($admin->name)->toBe('Still Admin');

    expect(fn () => app(AccountRemoval::class)->deleteUser($admin, $admin))->toThrow(DomainException::class);
    expect(User::find($admin->id))->not->toBeNull();

    Livewire::test(ListUsers::class)->callTableAction('delete', $other);
    expect(User::find($other->id))->toBeNull();
});

it('confirms a pending payment once through the panel', function () {
    $admin = panelAdmin();
    $payment = Payment::factory()->create();

    Livewire::test(ListPayments::class)
        ->callTableAction('confirm', $payment, data: ['admin_note' => 'Seen on statement']);

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::Confirmed)
        ->and($payment->confirmed_by)->toBe($admin->id)
        ->and($payment->admin_note)->toBe('Seen on statement')
        ->and(AdminAction::where('action', 'confirm_payment')->count())->toBe(1);

    Livewire::test(ListPayments::class)
        ->assertTableActionHidden('confirm', $payment)
        ->assertTableActionHidden('reject', $payment);
});

it('marks a pending CV order as paid and never moves a settled one', function () {
    Mail::fake();
    panelAdmin();

    $order = CvOrder::create([
        'public_token' => str_repeat('b', 40), 'name' => 'Tariro', 'email' => 'tariro@example.test',
        'package' => 'starter', 'amount' => 1000, 'currency' => 'USD', 'payment_method' => 'ecocash',
    ])->refresh();

    Livewire::test(ListCvOrders::class)->callTableAction('mark_paid', $order, data: ['reference' => 'BANK-123']);

    $order->refresh();
    expect($order->status)->toBe(CvOrder::PAID)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->paynow_reference)->toBe('BANK-123');

    Livewire::test(ListCvOrders::class)
        ->assertTableActionHidden('mark_paid', $order)
        ->assertTableActionHidden('mark_failed', $order)
        ->assertTableActionHidden('delete', $order);
});

it('downloads subscribers as a plain CSV', function () {
    panelAdmin();

    Subscriber::create(['channel' => 'email', 'contact' => 'first@example.test', 'token' => str_repeat('c', 40), 'hubs' => ['zimbabwe'], 'frequency' => 'daily']);
    Subscriber::create(['channel' => 'whatsapp', 'contact' => '+263771234567', 'token' => str_repeat('d', 40), 'is_active' => false]);
    Subscriber::create(['channel' => 'email', 'contact' => '=cmd@example.test', 'token' => str_repeat('e', 40)]);

    Livewire::test(ListSubscribers::class)
        ->callAction('download_csv')
        ->assertFileDownloaded('subscribers-'.now()->format('Y-m-d').'.csv');

    $csv = app(SubscriberExport::class)->toCsv();
    $lines = array_values(array_filter(explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $csv)))));

    expect($lines)->toHaveCount(4)
        ->and($lines[0])->toStartWith('Channel,Contact,Topic,Frequency,Hubs')
        ->and($csv)->toContain('first@example.test')
        ->and($csv)->toContain('+263771234567')
        ->and($csv)->toContain('zimbabwe')
        // A formula-looking cell is neutralised, and tokens never leave.
        ->and($csv)->toContain("'=cmd@example.test")
        ->and($csv)->not->toContain(str_repeat('c', 40));
});
