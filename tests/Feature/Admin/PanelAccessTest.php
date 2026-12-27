<?php

use App\Domains\Admin\Models\Promotion;
use App\Domains\Advertising\Models\AdPackage;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\JobAlert;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Monetization\Models\AdPlacement;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Web\Models\FaqGroup;
use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Widgets\AwaitingReview;
use App\Filament\Widgets\SiteStats;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

it('sends guests to the admin sign-in page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/jobs')->assertRedirect('/admin/login');
    $this->get('/admin/site-settings')->assertRedirect('/admin/login');
});

it('refuses candidates and employers', function (string $role) {
    $this->actingAs(User::factory()->{$role}()->create());

    $this->get('/admin')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();
})->with(['candidate', 'employer']);

it('opens the dashboard and the settings page for an admin', function () {
    panelAdmin();

    $this->get('/admin')->assertOk()->assertSee('Dashboard')->assertSee('Clear page cache');

    // The widgets load after the page, so they are rendered on their own.
    Livewire::test(SiteStats::class)->assertOk()->assertSee('Live jobs')->assertSee('Active subscribers');
    Livewire::test(AwaitingReview::class)->assertOk()->assertSee('Awaiting review');

    $this->get(ManageSiteSettings::getUrl())->assertOk()->assertSee('Tag Manager container id');
});

it('renders every resource list, create and edit page for an admin', function () {
    panelAdmin();

    // One record per editable resource, so its edit page has something to open.
    $employer = EmployerProfile::factory()->create();
    $records = [
        Job::class => Job::factory()->create(),
        Company::class => Company::factory()->create(),
        Category::class => Category::factory()->create(),
        Location::class => Location::factory()->create(),
        Hub::class => Hub::query()->first() ?? Hub::factory()->create(),
        EmployerProfile::class => $employer,
        JobPost::class => JobPost::factory()->pending()->create(['employer_profile_id' => $employer->id]),
        CandidateProfile::class => CandidateProfile::factory()->create(),
        JobAlert::class => JobAlert::factory()->create(),
        Article::class => Article::factory()->create(),
        ArticleCategory::class => ArticleCategory::factory()->create(),
        AdPlacement::class => AdPlacement::factory()->create(),
        Promotion::class => Promotion::factory()->create(),
        AdPackage::class => AdPackage::create(['code' => 'test-box', 'name' => 'Test box', 'kind' => 'image', 'shape' => 'sidebar', 'prices' => [7 => 2500]]),
        Source::class => Source::factory()->create(['config' => ['max_pages' => 2]]),
        Subscriber::class => Subscriber::create(['channel' => 'email', 'contact' => 'reader@example.test', 'token' => str_repeat('a', 40)]),
        User::class => User::factory()->create(),
        // The FAQ topics the site starts with are put in by their migration.
        FaqGroup::class => FaqGroup::query()->firstOrFail(),
    ];

    $resources = Filament::getPanel('admin')->getResources();
    expect(count($resources))->toBeGreaterThanOrEqual(22);

    foreach ($resources as $resource) {
        $this->get($resource::getUrl('index'))->assertOk();

        if ($resource::hasPage('create') && $resource::canCreate()) {
            $this->get($resource::getUrl('create'))->assertOk();
        }

        if ($resource::hasPage('edit')) {
            $record = $records[$resource::getModel()] ?? null;
            expect($record)->not->toBeNull("no test record for {$resource}");
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
        }
    }
});

it('never shows system columns or secrets in a form', function () {
    panelAdmin();

    $job = Job::factory()->create();
    $html = $this->get('/admin/jobs/'.$job->slug.'/edit')->assertOk()->getContent();

    expect($html)->not->toContain('search_document')
        ->not->toContain('search_vector')
        ->not->toContain('it_alert_sent_at');

    $subscriber = Subscriber::create(['channel' => 'email', 'contact' => 'x@example.test', 'token' => 'secret-token-value-1234567890']);
    $this->get('/admin/subscribers')->assertOk()->assertDontSee('secret-token-value-1234567890');
    $this->get('/admin/subscribers/'.$subscriber->id.'/edit')->assertOk()->assertDontSee('secret-token-value-1234567890');
});
