<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Admin\Services\ApprovalService;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\JobIngestionService;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Notifications\CompanyClaimDecided;
use App\Domains\Employer\Notifications\ConfirmCompanyClaim;
use App\Domains\Employer\Services\CompanyClaims;
use App\Domains\Employer\Support\EmailDomains;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\CompanyAlias;
use App\Domains\Jobs\Models\Job;
use App\Filament\Employer\Pages\CompanyProfile;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\EmployerProfileResource;
use App\Filament\Resources\EmployerProfileResource\Pages\ListEmployerProfiles;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

/*
| Company ownership. Most companies on the site were listed by us from their
| adverts. An employer who says one of them is theirs has to show it: a work
| email at the company's own domain (a link they open), or an admin's say-so.
| A matching name alone never gets them onto that company's page.
*/

// Some tests open a panel page over plain HTTP. That leaves Livewire believing
// a component was drawn, and it would add its scripts to the next test's page.
afterEach(fn () => Livewire::flushState());

/** A company we listed from its adverts, with a website on file. */
function listedCompany(array $attributes = []): Company
{
    return Company::factory()->create($attributes + [
        'slug' => 'kariba-foods',
        'name' => 'Kariba Foods',
        'website' => 'https://www.karibafoods.co.zw',
        'logo_url' => 'https://cdn.example.test/kariba.png',
    ]);
}

/** Sign an employer in on the /recruit panel, with or without a company profile. */
function claimant(string $email, bool $withProfile = false): array
{
    $user = User::factory()->employer()->unverified()->create(['email' => $email]);
    $profile = $withProfile
        ? EmployerProfile::factory()->create(['user_id' => $user->id, 'company_name' => 'Kariba Foods', 'slug' => 'kariba-foods-emp', 'logo_url' => null])
        : null;

    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('employer'));

    return [$user, $profile];
}

function asPanelAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return $admin;
}

it('reads the company out of an email address and a website', function () {
    expect(EmailDomains::ofEmail('HR@Econet.co.zw '))->toBe('econet.co.zw')
        ->and(EmailDomains::ofEmail('not-an-email'))->toBeNull()
        ->and(EmailDomains::ofUrl('https://www.econet.co.zw/careers'))->toBe('econet.co.zw')
        ->and(EmailDomains::ofUrl('econet.co.zw'))->toBe('econet.co.zw')
        ->and(EmailDomains::ofUrl(null))->toBeNull()
        ->and(EmailDomains::isPersonal('gmail.com'))->toBeTrue()
        ->and(EmailDomains::isPersonal('econet.co.zw'))->toBeFalse()
        ->and(EmailDomains::isSharedHost('facebook.com'))->toBeTrue()
        ->and(EmailDomains::isSharedHost('acme.wordpress.com'))->toBeTrue();
});

it('matches an email domain to a website only when they are one organisation', function (string $email, string $site, bool $same) {
    expect(EmailDomains::sameOrganisation($email, $site))->toBe($same);
})->with([
    'same domain' => ['econet.co.zw', 'econet.co.zw', true],
    'mail subdomain' => ['mail.econet.co.zw', 'econet.co.zw', true],
    'careers site' => ['econet.co.zw', 'careers.econet.co.zw', true],
    'different company' => ['other.co.zw', 'econet.co.zw', false],
    'lookalike' => ['myeconet.co.zw', 'econet.co.zw', false],
    'bare suffix' => ['co.zw', 'econet.co.zw', false],
]);

it('links a listed company once the employer opens the link sent to a work email at its domain', function () {
    Notification::fake();
    $company = listedCompany();
    Job::factory()->create(['company_id' => $company->id]);
    [$user] = claimant('hr@karibafoods.co.zw');

    Livewire::test(CompanyProfile::class)
        ->assertSee('Is your company already listed?')
        ->fillForm(['claim_company_id' => $company->id])
        ->assertFormSet(['company_name' => 'Kariba Foods', 'claim_email' => 'hr@karibafoods.co.zw'])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile = EmployerProfile::where('user_id', $user->id)->sole();
    expect($profile->hasPendingClaim())->toBeTrue()
        ->and($profile->company_id)->toBeNull();

    Notification::assertSentOnDemand(
        ConfirmCompanyClaim::class,
        fn ($notification, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'hr@karibafoods.co.zw',
    );

    $this->get(app(CompanyClaims::class)->confirmationUrl($profile))
        ->assertOk()
        ->assertSee('Kariba Foods is linked to your account');

    $profile->refresh();
    expect($profile->claimApproved())->toBeTrue()
        ->and($profile->company_id)->toBe($company->id)
        ->and($profile->claim_method)->toBe(CompanyClaims::METHOD_EMAIL_DOMAIN)
        ->and($user->fresh()->email_verified_at)->not->toBeNull();

    // Their first job lands on the listed company's page, not on a second one.
    $post = JobPost::factory()->pending()->create(['employer_profile_id' => $profile->id]);
    app(ApprovalService::class)->approveJob(User::factory()->admin()->create(), $post);

    expect(Company::count())->toBe(1)
        ->and(Job::where('job_post_id', $post->id)->sole()->company_id)->toBe($company->id)
        ->and($company->jobs()->count())->toBe(2);

    $this->actingAs($user)->get('/recruit/company-profile')->assertOk()->assertSee('Linked to Kariba Foods');
});

it('never files a job under a listed company on the strength of a matching name', function () {
    $company = listedCompany();
    $profile = EmployerProfile::factory()->create([
        'company_name' => 'Kariba Foods',
        'slug' => 'kariba-foods',
        'website' => 'https://impostor.example',
        'logo_url' => 'https://impostor.example/logo.png',
    ]);

    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $listing = Job::where('job_post_id', $post->id)->sole();

    expect($listing->company_id)->not->toBe($company->id)
        ->and($listing->company->slug)->toBe('kariba-foods-2')
        ->and($profile->fresh()->company_id)->toBe($listing->company_id)
        ->and($company->fresh()->website)->toBe('https://www.karibafoods.co.zw')
        ->and($company->fresh()->logo_url)->toBe('https://cdn.example.test/kariba.png');

    // A second job goes to the same page of their own, not a third.
    JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    expect(Company::count())->toBe(2);
});

it('picks the listed company for an employer who types its exact name, and sends a personal mailbox to an admin', function () {
    Notification::fake();
    $company = listedCompany();
    [$user] = claimant('kariba.hr@gmail.com');

    Livewire::test(CompanyProfile::class)
        ->fillForm(['company_name' => 'Kariba Foods'])
        ->assertFormSet(['claim_company_id' => $company->id, 'claim_email' => 'kariba.hr@gmail.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile = EmployerProfile::where('user_id', $user->id)->sole();
    expect($profile->hasPendingClaim())->toBeTrue()
        ->and($profile->claimed_company_id)->toBe($company->id)
        ->and(app(CompanyClaims::class)->awaitsEmail($profile))->toBeFalse();

    // Nothing to confirm by link: Gmail says nothing about where they work.
    Notification::assertNothingSent();

    $this->get('/recruit/company-profile')->assertOk()->assertSee('We are checking your link to Kariba Foods');
});

it('lets an admin approve a claim, which moves live jobs across and folds the spare page in', function () {
    Notification::fake();
    $company = listedCompany();
    [$user, $profile] = claimant('kariba.hr@gmail.com', withProfile: true);

    // Already live under a page of their own.
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $own = $profile->fresh()->company;
    expect($own->slug)->toBe('kariba-foods-2');

    Livewire::test(CompanyProfile::class)
        ->callAction('linkCompany', ['claim_company_id' => $company->id, 'claim_email' => 'kariba.hr@gmail.com'])
        ->assertHasNoActionErrors();

    $profile->refresh();
    expect($profile->hasPendingClaim())->toBeTrue()
        ->and($profile->company_id)->toBe($own->id);

    $admin = asPanelAdmin();
    Livewire::test(ListEmployerProfiles::class)
        ->assertTableActionVisible('approveClaim', $profile)
        ->callTableAction('approveClaim', $profile)
        ->assertHasNoTableActionErrors();

    $profile->refresh();
    expect($profile->claimApproved())->toBeTrue()
        ->and($profile->claim_method)->toBe(CompanyClaims::METHOD_ADMIN)
        ->and($profile->company_id)->toBe($company->id)
        ->and(Job::where('job_post_id', $post->id)->sole()->company_id)->toBe($company->id)
        ->and(Company::find($own->id))->toBeNull()
        ->and(CompanyAlias::where('slug', 'kariba-foods-2')->sole()->company_id)->toBe($company->id)
        ->and(AdminAction::where('action', 'approve_company_claim')->where('admin_user_id', $admin->id)->exists())->toBeTrue();

    Notification::assertSentTo($user, CompanyClaimDecided::class, fn (CompanyClaimDecided $mail) => $mail->approved);

    $this->get('/companies/kariba-foods-2')->assertStatus(301)->assertRedirect(route('companies.show', 'kariba-foods'));
});

it('lets an admin reject a claim, leaving the listed company alone', function () {
    Notification::fake();
    $company = listedCompany();
    [$user, $profile] = claimant('someone@gmail.com', withProfile: true);
    app(CompanyClaims::class)->request($profile, $company);

    asPanelAdmin();
    $this->get(EmployerProfileResource::getUrl('edit', ['record' => $profile]))
        ->assertOk()
        ->assertSee('Asked for Kariba Foods, waiting for a decision')
        ->assertSee('gmail.com is a personal mailbox provider');

    Livewire::test(ListEmployerProfiles::class)
        ->callTableAction('rejectClaim', $profile, ['note' => 'Not a Kariba Foods address'])
        ->assertHasNoTableActionErrors();

    $profile->refresh();
    expect($profile->claim_status->value)->toBe('rejected')
        ->and($profile->company_id)->toBeNull()
        ->and($company->fresh()->employers()->count())->toBe(0);

    Notification::assertSentTo($user, CompanyClaimDecided::class, fn (CompanyClaimDecided $mail) => ! $mail->approved);

    // Their jobs keep going to a page of their own.
    $post = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    expect(Job::where('job_post_id', $post->id)->sole()->company_id)->not->toBe($company->id);
});

it('confirms the address but leaves the decision to an admin when the domain is not the company\'s', function () {
    Notification::fake();
    $company = listedCompany();
    [, $profile] = claimant('me@otherfirm.co.zw', withProfile: true);
    $claims = app(CompanyClaims::class);

    $claims->request($profile, $company, 'me@otherfirm.co.zw');
    Notification::assertSentOnDemand(ConfirmCompanyClaim::class);
    expect($claims->outlook($company, 'me@otherfirm.co.zw'))->toBe(CompanyClaims::OUTLOOK_REVIEW)
        ->and($claims->outlook($company, 'me@karibafoods.co.zw'))->toBe(CompanyClaims::OUTLOOK_INSTANT)
        ->and($claims->outlook($company, 'me@yahoo.com'))->toBe(CompanyClaims::OUTLOOK_PERSONAL);

    $this->get($claims->confirmationUrl($profile))->assertOk()->assertSee('Work email confirmed');

    $profile->refresh();
    expect($profile->hasPendingClaim())->toBeTrue()
        ->and($profile->claim_email_verified_at)->not->toBeNull()
        ->and($profile->company_id)->toBeNull()
        ->and(implode(' ', $claims->evidence($profile)))->toContain('does not match the company website');
});

it('reads a company name out of a domain only when the whole name is there', function (string $domain, string $company, bool $names) {
    expect(EmailDomains::namesCompany($domain, $company))->toBe($names);
})->with([
    'plain' => ['karibafoods.co.zw', 'Kariba Foods', true],
    'legal form and hyphen' => ['kariba-foods.com', 'Kariba Foods (Pvt) Ltd', true],
    'mail subdomain' => ['mail.karibafoods.co.zw', 'Kariba Foods', true],
    'country left off' => ['oldmutual.co.zw', 'Old Mutual Zimbabwe', true],
    'one word of several' => ['econet.co.zw', 'Econet Wireless Zimbabwe', false],
    'short name' => ['cbz.co.zw', 'CBZ Holdings', false],
    'country not left off a two word name' => ['newspapers.co.zw', 'Zimbabwe Newspapers', false],
    'another company' => ['harare-motors.co.zw', 'Kariba Foods', false],
]);

it('goes by the name in the domain for a company with no website on file, and puts the proven site on file', function () {
    Notification::fake();
    $claims = app(CompanyClaims::class);
    $company = listedCompany(['website' => null]);

    expect($claims->outlook($company, 'hr@karibafoods.co.zw'))->toBe(CompanyClaims::OUTLOOK_INSTANT)
        ->and($claims->outlook($company, 'hr@somethingelse.co.zw'))->toBe(CompanyClaims::OUTLOOK_REVIEW)
        // A website on file is the authority: a name in the domain does not override it.
        ->and($claims->outlook(Company::factory()->create(['name' => 'Kariba Foods', 'website' => 'https://kariba.example']), 'hr@karibafoods.co.zw'))->toBe(CompanyClaims::OUTLOOK_REVIEW)
        // A page on a shared site is no website of their own.
        ->and($claims->outlook(Company::factory()->create(['name' => 'Lake Traders', 'website' => 'https://facebook.com/laketraders']), 'hr@facebook.com'))->toBe(CompanyClaims::OUTLOOK_REVIEW);

    config(['employer.claims.match_domain_to_name' => false]);
    expect($claims->outlook($company, 'hr@karibafoods.co.zw'))->toBe(CompanyClaims::OUTLOOK_REVIEW);
    config(['employer.claims.match_domain_to_name' => true]);

    [, $profile] = claimant('hr@karibafoods.co.zw', withProfile: true);
    $profile->update(['website' => 'https://www.karibafoods.co.zw']);
    $claims->request($profile, $company);
    $this->get($claims->confirmationUrl($profile))->assertOk()->assertSee('Kariba Foods is linked to your account');

    expect($profile->fresh()->company_id)->toBe($company->id)
        ->and($company->fresh()->website)->toBe('https://www.karibafoods.co.zw');
});

it('refuses a link that was altered or that belongs to an earlier request', function () {
    Notification::fake();
    $company = listedCompany();
    [, $profile] = claimant('hr@karibafoods.co.zw', withProfile: true);
    $claims = app(CompanyClaims::class);

    $claims->request($profile, $company, 'hr@karibafoods.co.zw');
    $first = $claims->confirmationUrl($profile);

    $this->get(preg_replace('/signature=\w{4}/', 'signature=0000', $first))->assertOk()->assertSee('This link no longer works');

    // A newer request with another address: the first link is dead.
    $claims->request($profile, $company, 'boss@karibafoods.co.zw');
    $this->get($first)->assertOk()->assertSee('This link no longer works');

    expect($profile->fresh()->hasPendingClaim())->toBeTrue()
        ->and($profile->fresh()->company_id)->toBeNull();
});

it('lets the employer take a request back and send the link again', function () {
    Notification::fake();
    $company = listedCompany();
    [, $profile] = claimant('hr@karibafoods.co.zw', withProfile: true);
    app(CompanyClaims::class)->request($profile, $company);

    Livewire::test(CompanyProfile::class)
        ->assertActionVisible('resendClaimEmail')
        ->assertActionHidden('linkCompany')
        ->callAction('resendClaimEmail');
    Notification::assertSentOnDemandTimes(ConfirmCompanyClaim::class, 2);

    Livewire::test(CompanyProfile::class)->callAction('cancelClaim');

    $profile->refresh();
    expect($profile->claim_status)->toBeNull()
        ->and($profile->claimed_company_id)->toBeNull();

    Livewire::test(CompanyProfile::class)->assertActionVisible('linkCompany')->assertActionHidden('cancelClaim');
});

it('finds listed companies for the picker, busiest first', function () {
    $quiet = Company::factory()->create(['name' => 'Zambezi Traders']);
    $busy = Company::factory()->create(['name' => 'Zambezi Breweries']);
    Job::factory()->count(2)->create(['company_id' => $busy->id]);
    Company::factory()->create(['name' => 'Harare Motors']);

    $found = app(CompanyClaims::class)->search('zambezi');

    expect(array_keys($found))->toBe([$busy->id, $quiet->id])
        ->and($found[$busy->id])->toBe('Zambezi Breweries (2 open jobs)')
        ->and($found[$quiet->id])->toBe('Zambezi Traders')
        ->and(app(CompanyClaims::class)->search('z'))->toBe([]);
});

it('asks for the link when the employer API is given the exact name of a listed company', function () {
    Notification::fake();
    $company = listedCompany();
    $user = User::factory()->employer()->create(['email' => 'hr@karibafoods.co.zw']);
    Sanctum::actingAs($user);

    $this->postJson('/api/employer/profile', ['company_name' => 'Kariba Foods'])
        ->assertCreated()
        ->assertJsonPath('data.company_claim.status', 'pending')
        ->assertJsonPath('data.company_claim.company', 'Kariba Foods')
        ->assertJsonPath('data.company', null);

    Notification::assertSentOnDemand(ConfirmCompanyClaim::class);
    expect(EmployerProfile::where('user_id', $user->id)->sole()->claimed_company_id)->toBe($company->id);
});

/*
| The employer dashboard page (/employer/dashboard) has the same picker, fed
| by the API with the employer's token.
*/

it('shows the picker on the employer dashboard page', function () {
    $this->get('/employer/dashboard')
        ->assertOk()
        ->assertSee('Is your company already listed?')
        ->assertSee('Link a listed company')
        ->assertSee('Your work email')
        ->assertSee('This is not my company');
});

it('searches listed companies for the dashboard picker, for employers only', function () {
    $company = listedCompany();
    Job::factory()->create(['company_id' => $company->id]);
    Company::factory()->create(['name' => 'Harare Motors']);

    $this->getJson('/api/employer/companies?q=kariba')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->candidate()->create());
    $this->getJson('/api/employer/companies?q=kariba')->assertForbidden();

    Sanctum::actingAs(User::factory()->employer()->create(['email' => 'hr@karibafoods.co.zw']));
    $this->getJson('/api/employer/companies?q=kariba')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', ['id' => $company->id, 'name' => 'Kariba Foods', 'label' => 'Kariba Foods (1 open job)']);

    $this->getJson('/api/employer/companies?q=k')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/employer/companies?exact=1&q=Kariba%20Foods')->assertOk()->assertJsonPath('data.0.id', $company->id);
    $this->getJson('/api/employer/companies?exact=1&q=Kariba')->assertOk()->assertJsonCount(0, 'data');

    $this->getJson("/api/employer/company-claim/outlook?company_id={$company->id}&email=me@gmail.com")
        ->assertOk()
        ->assertJsonPath('data.outlook', CompanyClaims::OUTLOOK_PERSONAL);
    $this->getJson("/api/employer/company-claim/outlook?company_id={$company->id}")
        ->assertOk()
        ->assertJsonPath('data.outlook', CompanyClaims::OUTLOOK_INSTANT);
});

it('takes the picked company and work email with a new profile from the dashboard', function () {
    Notification::fake();
    $company = listedCompany();
    $user = User::factory()->employer()->create(['email' => 'owner@gmail.com']);
    Sanctum::actingAs($user);

    $this->postJson('/api/employer/profile', [
        'company_name' => 'Kariba Foods Zimbabwe',
        'claim_company_id' => $company->id,
        'claim_email' => 'hr@karibafoods.co.zw',
    ])
        ->assertCreated()
        ->assertJsonPath('data.company_claim.status', 'pending')
        ->assertJsonPath('data.company_claim.email', 'hr@karibafoods.co.zw')
        ->assertJsonPath('data.company_claim.awaits_email', true);

    Notification::assertSentOnDemand(
        ConfirmCompanyClaim::class,
        fn ($notification, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'hr@karibafoods.co.zw',
    );

    $this->postJson('/api/employer/profile', ['company_name' => 'Again'])->assertUnprocessable();
});

it('does not ask for a link when the dashboard says none of the listed companies is theirs', function () {
    Notification::fake();
    listedCompany();
    Sanctum::actingAs(User::factory()->employer()->create());

    $this->postJson('/api/employer/profile', ['company_name' => 'Kariba Foods', 'claim_company_id' => null])
        ->assertCreated()
        ->assertJsonPath('data.company_claim', null);

    Notification::assertNothingSent();
});

it('lets an employer with a profile ask, resend and withdraw from the dashboard', function () {
    Notification::fake();
    $company = listedCompany();
    $user = User::factory()->employer()->create(['email' => 'hr@karibafoods.co.zw']);
    $profile = EmployerProfile::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson('/api/employer/company-claim', ['company_id' => 999999])->assertUnprocessable();
    $this->postJson('/api/employer/company-claim', ['company_id' => $company->id, 'email' => 'not-an-email'])->assertUnprocessable();

    $this->postJson('/api/employer/company-claim', ['company_id' => $company->id])
        ->assertOk()
        ->assertJsonPath('data.company_claim.status', 'pending')
        ->assertJsonPath('data.company_claim.company', 'Kariba Foods')
        ->assertJsonPath('data.company_claim.email', 'hr@karibafoods.co.zw')
        ->assertJsonPath('data.company_claim.awaits_email', true);

    $this->postJson('/api/employer/company-claim/resend')->assertOk();
    Notification::assertSentOnDemandTimes(ConfirmCompanyClaim::class, 2);

    // Three resends in ten minutes, however much the employer searched before.
    $this->postJson('/api/employer/company-claim/resend')->assertOk();
    $this->postJson('/api/employer/company-claim/resend')->assertOk();
    $this->postJson('/api/employer/company-claim/resend')->assertStatus(429);
    Notification::assertSentOnDemandTimes(ConfirmCompanyClaim::class, 4);

    $this->deleteJson('/api/employer/company-claim')->assertOk()->assertJsonPath('data.company_claim', null);
    expect($profile->fresh()->claimed_company_id)->toBeNull();

    // Once linked, the page shows the company and a new request changes nothing.
    app(CompanyClaims::class)->request($profile->fresh(), $company);
    $this->get(app(CompanyClaims::class)->confirmationUrl($profile->fresh()))->assertOk();

    $this->getJson('/api/employer/profile')
        ->assertOk()
        ->assertJsonPath('data.company_claim.status', 'approved')
        ->assertJsonPath('data.company.slug', 'kariba-foods');

    $other = Company::factory()->create();
    $this->postJson('/api/employer/company-claim', ['company_id' => $other->id])
        ->assertOk()
        ->assertJsonPath('data.company.slug', 'kariba-foods');
    expect($profile->fresh()->company_id)->toBe($company->id);
});

it('merges a duplicate company: jobs move, the old page forwards and the old name is filed with the survivor', function () {
    $keep = Company::factory()->create(['slug' => 'econet-wireless-zimbabwe', 'name' => 'Econet Wireless Zimbabwe', 'website' => null]);
    $dupe = Company::factory()->create(['slug' => 'econet', 'name' => 'Econet', 'website' => 'https://www.econet.co.zw']);
    $job = Job::factory()->create(['company_id' => $dupe->id]);
    $owner = EmployerProfile::factory()->create();
    $owner->forceFill(['company_id' => $dupe->id])->save();

    $admin = asPanelAdmin();
    Livewire::test(ListCompanies::class)
        ->callTableAction('merge', $dupe, ['into' => $keep->id])
        ->assertHasNoTableActionErrors();

    expect(Company::find($dupe->id))->toBeNull()
        ->and($job->fresh()->company_id)->toBe($keep->id)
        ->and($job->fresh()->search_document)->toContain('Econet Wireless Zimbabwe')
        ->and($owner->fresh()->company_id)->toBe($keep->id)
        ->and($keep->fresh()->website)->toBe('https://www.econet.co.zw')
        ->and(Company::findBySlugOrAlias('econet')?->id)->toBe($keep->id)
        ->and(Company::uniqueSlug('Econet'))->toBe('econet-2')
        ->and(AdminAction::where('action', 'merge_company')->where('admin_user_id', $admin->id)->exists())->toBeTrue();

    $this->get(CompanyResource::getUrl('edit', ['record' => $keep]))
        ->assertOk()
        ->assertSee('Merged in')
        ->assertSee($owner->user->email);

    $this->get('/companies/econet')->assertStatus(301)->assertRedirect(route('companies.show', 'econet-wireless-zimbabwe'));
    $this->get('/companies/never-existed')->assertNotFound();

    // The next advert that still says "Econet" does not bring the duplicate back.
    $source = Source::factory()->create();
    $scraped = app(JobIngestionService::class)->upsert($source, new NormalizedListing(
        title: 'Network Engineer',
        company: 'Econet',
        url: 'https://board.test/network-engineer',
        description: '<p>Applications are invited from suitably qualified persons for this post.</p>',
        logoUrl: 'https://board.test/scraped-logo.png',
    ))['job'];

    expect($scraped->company_id)->toBe($keep->id)
        ->and(Company::where('slug', 'econet')->exists())->toBeFalse()
        // An employer runs this page now, so a scraped logo does not replace theirs.
        ->and($keep->fresh()->logo_url)->not->toBe('https://board.test/scraped-logo.png');
});
