<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Admin\Models\SiteSetting;
use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\SiteSettings;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Models\NotFoundHit;
use App\Domains\Seo\Models\SeoPage;
use App\Domains\Seo\Models\SeoRedirect;
use App\Domains\Seo\Services\SearchConsole;
use App\Domains\Seo\Services\SearchConsoleException;
use App\Domains\Seo\Services\SearchEngineNotifier;
use App\Filament\Pages\ManageSeo;
use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Pages\SearchPerformance;
use App\Filament\Pages\SeoOverview;
use App\Filament\Resources\CategoryResource\Pages\ListCategories;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\NotFoundResource;
use App\Filament\Resources\NotFoundResource\Pages\ManageNotFound;
use App\Filament\Resources\SeoPageResource;
use App\Filament\Resources\SeoPageResource\Pages\ManageSeoPages;
use App\Filament\Resources\SeoRedirectResource;
use App\Filament\Resources\SeoRedirectResource\Pages\ManageSeoRedirects;
use App\Filament\Seo\SearchBreakdown;
use App\Filament\Seo\SearchStats;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/*
| The SEO group of the admin panel: SEO settings, page overrides (and the
| "Search appearance" button on other lists), redirects, broken links, the
| overview and Search performance. Google is always faked here.
*/

beforeEach(function () {
    Http::preventStrayRequests();

    // Known defaults, whatever the local .env says.
    config([
        'site.page_cache_ttl' => 0,
        'seo.site.name' => 'Zimbabwe Jobs',
        'seo.site.default_image' => '',
        'seo.frontend_url' => 'http://localhost',
        'app.url' => 'http://localhost',
        'seo.sitemap.cache_ttl' => 0,
        'seo.indexing.indexnow_key' => '',
        'seo.indexing.google_credentials' => '',
        'seo.indexing.google_use_site_key' => false,
        'seo.search_console.property' => '',
        'seo.robots' => ['extra' => '', 'block_ai' => false],
        'seo.verification' => ['google' => '', 'bing' => '', 'yandex' => '', 'pinterest' => '', 'facebook' => ''],
    ]);
});

/** A service-account key file, with a throwaway private key made for the test run. */
function seoKeyFile(): string
{
    static $json = null;

    if ($json === null) {
        // OpenSSL on Windows needs to be pointed at a config file to make a key.
        $config = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
        $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        openssl_pkey_export(openssl_pkey_new($options), $pem, null, $options);
        @unlink($config);

        $json = json_encode([
            'type' => 'service_account',
            'project_id' => 'jobs-test',
            'private_key' => $pem,
            'client_email' => 'seo@jobs-test.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
    }

    return $json;
}

/** Search Console's answers, faked: one per kind of question the report asks. */
function fakeSearchConsole(): void
{
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
        'www.googleapis.com/webmasters/v3/sites/*/sitemaps' => Http::response(['sitemap' => [[
            'path' => 'http://localhost/sitemap.xml',
            'lastDownloaded' => now()->subHours(5)->toIso8601String(),
            'isPending' => false,
            'errors' => '0',
            'warnings' => '2',
            'contents' => [['type' => 'web', 'submitted' => '1840']],
        ]]]),
        'www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => function (Request $request) {
            $from = (string) $request['startDate'];
            $current = $from === now()->subDays(SearchConsole::LAG_DAYS + 27)->toDateString();

            return Http::response(['rows' => match ($request['dimensions'][0] ?? null) {
                'date' => [
                    ['keys' => [now()->subDays(3)->toDateString()], 'clicks' => 40, 'impressions' => 900],
                    ['keys' => [now()->subDays(2)->toDateString()], 'clicks' => 55, 'impressions' => 1100],
                ],
                'query' => [
                    ['keys' => ['jobs in zimbabwe'], 'clicks' => 320, 'impressions' => 4000, 'ctr' => 0.08, 'position' => 3.4],
                    ['keys' => ['<b>ngo jobs</b>'], 'clicks' => 90, 'impressions' => 2100, 'ctr' => 0.043, 'position' => 6.1],
                ],
                'page' => [
                    ['keys' => ['http://localhost/zimbabwe'], 'clicks' => 410, 'impressions' => 5200, 'ctr' => 0.079, 'position' => 2.9],
                ],
                'device' => [
                    ['keys' => ['MOBILE'], 'clicks' => 800, 'impressions' => 15000, 'ctr' => 0.053, 'position' => 7.2],
                ],
                default => [$current
                    ? ['clicks' => 1200, 'impressions' => 24000, 'ctr' => 0.05, 'position' => 8.4]
                    : ['clicks' => 1000, 'impressions' => 20000, 'ctr' => 0.05, 'position' => 9.9]],
            }]);
        },
    ]);
}

// --- Access -----------------------------------------------------------------------

it('keeps the SEO screens for admins', function () {
    foreach (['/admin/seo', '/admin/seo-settings', '/admin/search-performance', '/admin/seo/pages', '/admin/seo/redirects', '/admin/seo/broken-links'] as $url) {
        $this->get($url)->assertRedirect('/admin/login');
    }

    $this->actingAs(User::factory()->employer()->create());
    $this->get('/admin/seo-settings')->assertForbidden();
});

it('opens every SEO screen for an admin', function () {
    panelAdmin();
    Job::factory()->create();

    $this->get(SeoOverview::getUrl())->assertOk()->assertSee('Content to fix')->assertSee('sitemap-zimbabwe.xml');
    $this->get(ManageSeo::getUrl())->assertOk()->assertSee('Site identity')->assertSee('Titles and descriptions');
    $this->get(SearchPerformance::getUrl())->assertOk()->assertSee('Connect Google Search Console');
    $this->get(SeoPageResource::getUrl())->assertOk()->assertSee('No page overrides yet');
    $this->get(SeoRedirectResource::getUrl())->assertOk()->assertSee('No redirects yet');
    $this->get(NotFoundResource::getUrl())->assertOk()->assertSee('No broken links');
});

// --- SEO settings -------------------------------------------------------------------

it('saves the SEO settings and shows them on the site at once', function () {
    $admin = panelAdmin();
    Cache::store('file')->put('page:panel-seo-test', ['body' => 'stale', 'headers' => []], 600);

    Livewire::test(ManageSeo::class)
        ->assertFormSet(['seo_site_name' => null, 'seo_robots_block_ai' => false])
        ->fillForm([
            'seo_site_name' => 'ZimVacancies',
            'seo_twitter_handle' => 'zimvacancies',
            'seo_default_image' => 'https://cdn.example.test/share.png',
            'seo_tpl_company_title' => 'Careers at {company} | {site}',
            'seo_verify_google' => '<meta name="google-site-verification" content="abc123_DEF-456" />',
            'seo_robots_block_ai' => true,
            'seo_robots_extra' => "User-agent: AhrefsBot\nDisallow: /",
            'seo_indexnow_key' => 'abc12345abc12345',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('SEO settings saved')
        // The form shows what was stored: the code, not the pasted tag.
        ->assertFormSet(['seo_verify_google' => 'abc123_DEF-456', 'seo_twitter_handle' => '@zimvacancies', 'seo_robots_block_ai' => true]);

    $stored = SiteSetting::pluck('value', 'key');

    expect($stored['seo_site_name'])->toBe('ZimVacancies')
        ->and($stored['seo_verify_google'])->toBe('abc123_DEF-456')
        ->and($stored['seo_robots_block_ai'])->toBe('1')
        ->and($stored['seo_google_indexing'])->toBe('0')
        ->and($stored)->not->toHaveKey('seo_site_tagline')
        ->and(Cache::store('file')->get('page:panel-seo-test'))->toBeNull()
        ->and(AdminAction::where('action', 'update_seo_settings')->where('admin_user_id', $admin->id)->exists())->toBeTrue();

    // The public site, on the next request.
    app(SiteSettings::class)->apply();
    $company = Company::factory()->create(['name' => 'Acme', 'slug' => 'acme']);
    Job::factory()->create(['company_id' => $company->id]);

    $this->get('/companies/acme')->assertOk()
        ->assertSee('<title>Careers at Acme | ZimVacancies</title>', false)
        ->assertSee('<meta name="google-site-verification" content="abc123_DEF-456">', false)
        ->assertSee('<meta property="og:image" content="https://cdn.example.test/share.png">', false)
        ->assertSee('<meta name="twitter:site" content="@zimvacancies">', false);
    $this->get('/robots.txt')->assertSee('User-agent: GPTBot', false)->assertSee('User-agent: AhrefsBot', false);
    $this->get('/indexnow-key.txt')->assertOk()->assertSee('abc12345abc12345');

    // The ordinary Site settings page saves its own fields and leaves these alone.
    Livewire::test(ManageSiteSettings::class)->fillForm(['contact_phone' => '+263 77 000 0000'])->call('save')->assertHasNoFormErrors();
    expect(SiteSetting::where('key', 'seo_site_name')->value('value'))->toBe('ZimVacancies');
});

it('clears a setting back to the server default when it is blanked', function () {
    panelAdmin();
    SiteSetting::create(['key' => 'seo_site_tagline', 'value' => 'Old tagline']);
    app(SiteSettings::class)->forget();

    Livewire::test(ManageSeo::class)
        ->assertFormSet(['seo_site_tagline' => 'Old tagline'])
        ->fillForm(['seo_site_tagline' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteSetting::where('key', 'seo_site_tagline')->exists())->toBeFalse();
});

it('rejects settings that would break the site in search', function () {
    panelAdmin();

    Livewire::test(ManageSeo::class)
        ->fillForm([
            'seo_tpl_job_title' => '{title} at {employer} | {site}',          // no such placeholder
            'seo_tpl_company_description' => '{company} in {location}',         // a job placeholder on a company page
            'seo_verify_bing' => 'not a code!',
            'seo_robots_extra' => "User-agent: *\nDisallow: /",                 // the whole site, every engine
            'seo_indexnow_key' => 'short',
            'seo_search_console_property' => 'example.co.zw',
            'seo_default_image' => 'share.png',
            'seo_twitter_handle' => 'not a handle',
        ])
        ->call('save')
        ->assertHasFormErrors([
            'seo_tpl_job_title', 'seo_tpl_company_description', 'seo_verify_bing', 'seo_robots_extra',
            'seo_indexnow_key', 'seo_search_console_property', 'seo_default_image', 'seo_twitter_handle',
        ]);

    expect(SiteSetting::count())->toBe(0);
});

it('reads robots.txt lines the way a crawler would', function (string $lines, bool $ok) {
    expect(ManageSeo::robotsProblem($lines) === null)->toBe($ok);
})->with([
    'one crawler shut out' => ["User-agent: AhrefsBot\nDisallow: /", true],
    'a folder closed to all' => ["User-agent: *\nDisallow: /cv/order/", true],
    'comments and blank lines' => ["# slow crawler\nUser-agent: SemrushBot\n\nCrawl-delay: 10", true],
    'an extra sitemap' => ['Sitemap: https://example.co.zw/news.xml', true],
    'every engine shut out' => ["User-agent: *\nDisallow: /", false],
    'every engine shut out, grouped' => ["User-agent: Bingbot\nUser-agent: *\nDisallow: /", false],
    'a rule with no crawler' => ['Disallow: /private', false],
    'not a rule' => ['please block bad bots', false],
    'a new group after rules is safe' => ["User-agent: *\nAllow: /\nUser-agent: BadBot\nDisallow: /", true],
]);

it('stores a Google key uploaded on the SEO page and makes one for IndexNow', function () {
    panelAdmin();

    Livewire::test(ManageSeo::class)
        ->assertSee('No key file yet.')
        ->callFormComponentAction('seo_indexnow_key', 'generate_indexnow_key')
        ->fillForm([
            'google_key_file' => [UploadedFile::fake()->createWithContent('key.json', seoKeyFile())],
            'seo_google_indexing' => true,
            'seo_search_console_property' => 'sc-domain:example.co.zw',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSee('seo@jobs-test.iam.gserviceaccount.com');

    expect(SiteSetting::where('key', 'seo_indexnow_key')->value('value'))->toMatch('/^[a-z0-9]{32}$/')
        ->and(app(GoogleAnalytics::class)->clientEmail())->toBe('seo@jobs-test.iam.gserviceaccount.com')
        ->and(SiteSetting::where('key', 'seo_google_indexing')->value('value'))->toBe('1');

    Livewire::test(ManageSeo::class)
        ->fillForm(['google_key_file' => [UploadedFile::fake()->createWithContent('key.json', '{"type":"authorized_user"}')]])
        ->call('save')
        ->assertHasFormErrors(['google_key_file']);
});

// --- Page overrides ----------------------------------------------------------------

it('adds, edits and removes a page override', function () {
    $admin = panelAdmin();

    Livewire::test(ManageSeoPages::class)
        ->callAction('create', data: [
            'path' => 'https://zimbabwejobs.example/privacy/?ref=mail',
            'title' => 'How we look after your data',
            'description' => 'Plain words on what we keep and why.',
        ])
        ->assertHasNoActionErrors();

    $page = SeoPage::sole();

    expect($page->path)->toBe('/privacy')
        ->and($page->title)->toBe('How we look after your data');

    $this->get('/privacy')->assertSee('<title>How we look after your data | Zimbabwe Jobs</title>', false);

    Livewire::test(ManageSeoPages::class)
        ->assertCanSeeTableRecords([$page])
        ->callTableAction('edit', $page, data: ['title' => 'Privacy at a glance', 'noindex' => true])
        ->assertHasNoTableActionErrors();

    $this->get('/privacy')
        ->assertSee('<title>Privacy at a glance | Zimbabwe Jobs</title>', false)
        ->assertSee('noindex, follow', false);

    Livewire::test(ManageSeoPages::class)->callTableAction('delete', $page);

    expect(SeoPage::count())->toBe(0);
    $this->get('/privacy')->assertSee('<title>Privacy Policy | Zimbabwe Jobs</title>', false);
    expect($admin)->not->toBeNull();
});

it('refuses a second override for a page, and addresses that are not pages', function () {
    panelAdmin();
    SeoPage::create(['path' => '/zimbabwe', 'title' => 'Jobs']);

    Livewire::test(ManageSeoPages::class)
        ->callAction('create', data: ['path' => '/jobs', 'title' => 'Same page, other spelling'])
        ->assertHasActionErrors(['path']);

    Livewire::test(ManageSeoPages::class)
        ->callAction('create', data: ['path' => '/admin/jobs', 'title' => 'Not public'])
        ->assertHasActionErrors(['path']);

    expect(SeoPage::count())->toBe(1);
});

it('offers the main pages while an address is typed', function () {
    // The fixed category list is already in place; Mining is one of them.
    Category::query()->firstWhere('slug', 'mining') ?? Category::factory()->create(['slug' => 'mining', 'name' => 'Mining']);

    expect(SeoPageResource::knownPaths())
        ->toContain('/', '/zimbabwe', '/remote', '/cv/builder', '/faq', '/zimbabwe/category/mining', '/remote/category/mining')
        ->not->toContain('/employer/dashboard', '/cv/order/{token}');
});

it('sets a company page\'s search appearance from the companies list', function () {
    $admin = panelAdmin();
    $company = Company::factory()->create(['name' => 'Acme Mining', 'slug' => 'acme-mining']);
    Job::factory()->create(['company_id' => $company->id]);

    Livewire::test(ListCompanies::class)
        ->assertTableActionExists('seo')
        ->callTableAction('seo', $company, data: ['title' => 'Work at Acme Mining', 'description' => 'Every open role at Acme Mining.'])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Search appearance saved');

    expect(SeoPage::sole()->path)->toBe('/companies/acme-mining')
        ->and(AdminAction::where('action', 'update_seo_page')->where('admin_user_id', $admin->id)->exists())->toBeTrue();

    $this->get('/companies/acme-mining')
        ->assertSee('<title>Work at Acme Mining | Zimbabwe Jobs</title>', false)
        ->assertSee('content="Every open role at Acme Mining."', false);

    // The saved words come back when the button is pressed again; blanking them removes the row.
    Livewire::test(ListCompanies::class)
        ->mountTableAction('seo', $company)
        ->assertTableActionDataSet(['title' => 'Work at Acme Mining'])
        ->setTableActionData(['title' => '', 'description' => ''])
        ->callMountedTableAction()
        ->assertNotified('Back to the page\'s own wording');

    expect(SeoPage::count())->toBe(0);
});

it('keeps a category\'s search appearance apart for each hub', function () {
    panelAdmin();
    $category = Category::query()->firstWhere('slug', 'mining') ?? Category::factory()->create(['slug' => 'mining', 'name' => 'Mining']);

    Livewire::test(ListCategories::class)
        ->callTableAction('seo', $category, data: ['hub' => 'remote', 'title' => 'Remote mining jobs'])
        ->assertHasNoTableActionErrors();
    Livewire::test(ListCategories::class)
        ->callTableAction('seo', $category, data: ['title' => 'Mining jobs in Zimbabwe today'])
        ->assertHasNoTableActionErrors();

    expect(SeoPage::orderBy('path')->pluck('title', 'path')->all())->toBe([
        '/remote/category/mining' => 'Remote mining jobs',
        '/zimbabwe/category/mining' => 'Mining jobs in Zimbabwe today',
    ]);
});

// --- Redirects ---------------------------------------------------------------------

it('adds a redirect that works straight away', function () {
    panelAdmin();

    Livewire::test(ManageSeoRedirects::class)
        ->callAction('create', data: ['from_path' => 'https://zimbabwejobs.example/vacancies/', 'to_url' => '/zimbabwe', 'status_code' => 301])
        ->assertHasNoActionErrors();

    $redirect = SeoRedirect::sole();

    expect($redirect->from_path)->toBe('/vacancies')
        ->and($redirect->is_active)->toBeTrue();

    $this->get('/vacancies')->assertStatus(301)->assertRedirect('/zimbabwe');

    // Switched off from the list.
    Livewire::test(ManageSeoRedirects::class)
        ->assertCanSeeTableRecords([$redirect])
        ->callTableAction('edit', $redirect, data: ['is_active' => false])
        ->assertHasNoTableActionErrors();

    $this->get('/vacancies')->assertNotFound();
});

it('needs no new address for a removed page', function () {
    panelAdmin();

    Livewire::test(ManageSeoRedirects::class)
        ->callAction('create', data: ['from_path' => '/closed-campaign', 'status_code' => 410])
        ->assertHasNoActionErrors();

    expect(SeoRedirect::sole()->to_url)->toBeNull();
    $this->get('/closed-campaign')->assertStatus(410);
});

it('refuses redirects that would do harm', function (array $data, string $field) {
    panelAdmin();
    SeoRedirect::create(['from_path' => '/taken', 'to_url' => '/faq']);

    Livewire::test(ManageSeoRedirects::class)
        ->callAction('create', data: $data + ['status_code' => 301])
        ->assertHasActionErrors([$field]);

    expect(SeoRedirect::count())->toBe(1);
})->with([
    'the home page' => [['from_path' => '/', 'to_url' => '/zimbabwe'], 'from_path'],
    'the whole site' => [['from_path' => '/*', 'to_url' => '/zimbabwe'], 'from_path'],
    'the admin' => [['from_path' => '/admin/login', 'to_url' => '/'], 'from_path'],
    'an address already redirected' => [['from_path' => '/taken/', 'to_url' => '/blog'], 'from_path'],
    'onto itself' => [['from_path' => '/loop', 'to_url' => '/loop/'], 'from_path'],
    'nowhere' => [['from_path' => '/old'], 'to_url'],
    'not an address' => [['from_path' => '/old', 'to_url' => 'zimbabwe'], 'to_url'],
]);

// --- Broken links -------------------------------------------------------------------

it('turns a dead link into a redirect in one step', function () {
    $admin = panelAdmin();
    $this->get('/jobs/an-old-advert')->assertNotFound();
    $this->get('/jobs/an-old-advert')->assertNotFound();
    $hit = NotFoundHit::sole();

    expect(NotFoundResource::getNavigationBadge())->toBe('1');

    Livewire::test(ManageNotFound::class)
        ->assertCanSeeTableRecords([$hit])
        ->callTableAction('redirect', $hit, data: ['to_url' => '/zimbabwe', 'status_code' => 301])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Redirect created');

    expect(NotFoundHit::count())->toBe(0)
        ->and(SeoRedirect::sole()->from_path)->toBe('/jobs/an-old-advert')
        ->and(NotFoundResource::getNavigationBadge())->toBeNull()
        ->and(AdminAction::where('action', 'create_seo_redirect')->where('admin_user_id', $admin->id)->exists())->toBeTrue();

    $this->get('/jobs/an-old-advert')->assertRedirect('/zimbabwe');
    expect(NotFoundHit::count())->toBe(0);
});

it('dismisses dead links one by one or all at once', function () {
    panelAdmin();
    $first = NotFoundHit::create(['path' => '/one', 'hits' => 5, 'last_seen_at' => now()]);
    NotFoundHit::create(['path' => '/two', 'hits' => 1, 'last_seen_at' => now()]);

    Livewire::test(ManageNotFound::class)->callTableAction('delete', $first);
    expect(NotFoundHit::pluck('path')->all())->toBe(['/two']);

    Livewire::test(ManageNotFound::class)->callAction('clear')->assertNotified('List cleared');
    expect(NotFoundHit::count())->toBe(0);
});

// --- Search Console -----------------------------------------------------------------

it('reads the Search Console report and caches it', function () {
    app(GoogleAnalytics::class)->saveCredentials(seoKeyFile());
    fakeSearchConsole();

    $console = app(SearchConsole::class);
    $report = $console->report(28);

    expect($console->property())->toBe('http://localhost/')
        ->and($report['totals'])->toBe(['clicks' => 1200, 'impressions' => 24000, 'ctr' => 0.05, 'position' => 8.4])
        ->and($report['previous']['clicks'])->toBe(1000)
        ->and($report['timeline'])->toHaveCount(28)
        ->and(array_sum(array_column($report['timeline'], 'clicks')))->toBe(95)
        ->and($report['queries'][0])->toBe(['label' => 'jobs in zimbabwe', 'clicks' => 320, 'impressions' => 4000, 'ctr' => 0.08, 'position' => 3.4])
        ->and($report['pages'][0]['label'])->toBe('/zimbabwe')
        ->and($report['devices'][0]['label'])->toBe('Mobile');

    // The property is asked for by its exact name, with the read-only scope.
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'sites/'.rawurlencode('http://localhost/').'/searchAnalytics/query'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'oauth2.googleapis.com/token'));

    $sent = Http::recorded()->count();
    $console->report(28);
    expect(Http::recorded()->count())->toBe($sent);

    expect($console->sitemaps())->toBe([[
        'path' => 'http://localhost/sitemap.xml',
        'last_read' => $console->sitemaps()[0]['last_read'],
        'pending' => false,
        'errors' => 0,
        'warnings' => 2,
        'submitted' => 1840,
    ]]);
});

it('says what to do when Google refuses', function () {
    app(GoogleAnalytics::class)->saveCredentials(seoKeyFile());
    config(['seo.search_console.property' => 'sc-domain:example.co.zw']);

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token', 'expires_in' => 3600]),
        'www.googleapis.com/webmasters/*' => Http::response(['error' => ['message' => 'User does not have sufficient permission for site']], 403),
    ]);

    expect(fn () => app(SearchConsole::class)->report(28, fresh: true))
        ->toThrow(SearchConsoleException::class, 'add seo@jobs-test.iam.gserviceaccount.com');

    panelAdmin();
    $this->get(SearchPerformance::getUrl())->assertOk()
        ->assertSee('Search Console did not answer')
        ->assertSee('sc-domain:example.co.zw');
});

it('shows the Search performance page from the report', function () {
    panelAdmin();
    app(GoogleAnalytics::class)->saveCredentials(seoKeyFile());
    fakeSearchConsole();

    $this->get(SearchPerformance::getUrl())->assertOk()
        ->assertSee('Sitemaps Google has')
        ->assertSee('1,840')
        ->assertDontSee('Connect Google Search Console');

    Livewire::test(SearchStats::class, ['filters' => ['days' => 28]])
        ->assertSee('1,200')
        ->assertSee('20% more than the 28 days before')
        ->assertSee('Up 1.5 places');

    Livewire::test(SearchBreakdown::class, ['report' => 'queries', 'filters' => ['days' => 28]])
        ->assertSee('jobs in zimbabwe')
        ->assertSee('&lt;b&gt;ngo jobs&lt;/b&gt;', false)     // Google's text is never trusted as markup
        ->assertDontSee('<b>ngo jobs</b>', false);

    Livewire::test(SearchBreakdown::class, ['report' => 'pages', 'filters' => ['days' => 28]])
        ->assertSee('/zimbabwe" target="_blank"', false);

    Livewire::test(SearchPerformance::class)->callAction('refresh')->assertNotified('Numbers refreshed from Search Console');
});

// --- Indexing with the uploaded key -------------------------------------------------

it('sends job pages to Google with the key uploaded in the panel, once switched on', function () {
    app(GoogleAnalytics::class)->saveCredentials(seoKeyFile());
    $notifier = app(SearchEngineNotifier::class);

    // A key on file is not consent to use it for indexing.
    expect($notifier->googleEnabled())->toBeFalse();

    config(['seo.indexing.google_use_site_key' => '1']);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.indexing', 'expires_in' => 3600]),
        'indexing.googleapis.com/*' => Http::response(['urlNotificationMetadata' => []]),
    ]);

    expect($notifier->googleEnabled())->toBeTrue()
        ->and($notifier->google(['http://localhost/jobs/a', 'http://localhost/jobs/b']))->toBe(2)
        ->and($notifier->googleUsedToday())->toBe(2);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'indexing.googleapis.com')
        && $request->hasHeader('Authorization', 'Bearer ya29.indexing'));
});

it('keeps a record of the last notification run for the overview', function () {
    panelAdmin();
    config(['seo.indexing.indexnow_key' => 'abc12345abc12345']);
    Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
    Job::factory()->create();

    $this->artisan('seo:notify-search-engines')->assertSuccessful();

    $run = app(SearchEngineNotifier::class)->lastRun();

    expect($run['live'])->toBe(1)
        ->and($run['indexnow'])->toBe(1)
        ->and($run['google'])->toBe(0);

    $this->get(SeoOverview::getUrl())->assertOk()
        ->assertSee('1 new or changed, 0 expired, 0 removed')
        ->assertSee('Sent 1 to IndexNow and 0 to Google');
});

// --- Overview -----------------------------------------------------------------------

it('lists what needs fixing, worst first, with a way to the fix', function () {
    panelAdmin();
    Job::factory()->create(['company_id' => null, 'description' => 'Too short.']);
    NotFoundHit::create(['path' => '/dead', 'hits' => 3, 'last_seen_at' => now()]);

    $this->get(SeoOverview::getUrl())->assertOk()
        ->assertSee('Live jobs with no employer named')
        ->assertSee('Live jobs with a very short advert')
        ->assertSee('Dead links visited this week')
        ->assertSee(NotFoundResource::getUrl(), false)
        ->assertSee('No default sharing image')
        ->assertSee('checks passed');

    Livewire::test(SeoOverview::class)->callAction('recheck')->assertNotified('Checked again');
});
