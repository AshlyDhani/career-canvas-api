<?php

use App\Domains\Admin\Models\SiteSetting;
use App\Domains\Admin\Services\SiteSettings;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Models\NotFoundHit;
use App\Domains\Seo\Models\SeoPage;
use App\Domains\Seo\Models\SeoRedirect;
use App\Domains\Seo\Services\MetaService;
use App\Domains\Seo\Services\NotFoundLog;
use App\Domains\Seo\Services\PageOverrides;
use App\Domains\Seo\Services\Redirects;
use App\Domains\Seo\Services\SeoAudit;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SeoPath;
use App\Domains\Seo\Support\SeoTemplates;
use App\Domains\Seo\Support\Verification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/*
| The admin SEO module, from the public side: page overrides, title patterns,
| redirects, the dead-link log, robots.txt additions and verification codes.
| The admin screens themselves are covered in Admin/PanelSeoTest.
*/

beforeEach(function () {
    config([
        'site.page_cache_ttl' => 0,
        'seo.site.name' => 'Zimbabwe Jobs',
        'seo.site.tagline' => 'Jobs on one platform',
        'seo.frontend_url' => 'http://localhost',
        'app.url' => 'http://localhost',
        'seo.sitemap.cache_ttl' => 0,
    ]);
});

// --- Addresses ----------------------------------------------------------------

it('spells an address one way however it is typed', function (string $input, string $expected) {
    expect(SeoPath::normalize($input))->toBe($expected);
})->with([
    ['/jobs/foo', '/jobs/foo'],
    ['jobs/foo/', '/jobs/foo'],
    ['https://example.co.zw/Jobs/Foo/?x=1#top', '/Jobs/Foo'],
    ['//zimbabwe//category/mining/', '/zimbabwe/category/mining'],
    ['', '/'],
    ['/', '/'],
]);

it('never lets the panels, the API or files be touched', function () {
    expect(SeoPath::reserved('/admin/jobs'))->toBeTrue()
        ->and(SeoPath::reserved('/api/jobs'))->toBeTrue()
        ->and(SeoPath::reserved('/recruit'))->toBeTrue()
        ->and(SeoPath::reserved('/livewire/update'))->toBeTrue()
        ->and(SeoPath::reserved('/jobs/admin-officer'))->toBeFalse()
        ->and(SeoPath::reserved('/'))->toBeFalse();
});

// --- Page overrides -------------------------------------------------------------

it('lays an override over a page: title, description, sharing image', function () {
    SeoPage::create([
        'path' => '/privacy',
        'title' => 'How we look after your data',
        'description' => 'Plain words on what we keep and why.',
        'image_url' => 'https://cdn.example.test/privacy.png',
    ]);

    $this->get('/privacy')->assertOk()
        ->assertSee('<title>How we look after your data | Zimbabwe Jobs</title>', false)
        ->assertSee('<meta name="description" content="Plain words on what we keep and why.">', false)
        ->assertSee('<meta property="og:title" content="How we look after your data | Zimbabwe Jobs">', false)
        ->assertSee('<meta property="og:image" content="https://cdn.example.test/privacy.png">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
        ->assertSee('<link rel="canonical" href="http://localhost/privacy">', false);

    // Another page is left alone.
    $this->get('/terms')->assertOk()->assertSee('<title>Terms of Use | Zimbabwe Jobs</title>', false);
});

it('does not repeat the site name when the admin typed it', function () {
    $overrides = app(PageOverrides::class);

    expect($overrides->fullTitle('Zimbabwe Jobs: the privacy policy'))->toBe('Zimbabwe Jobs: the privacy policy')
        ->and($overrides->fullTitle('Privacy'))->toBe('Privacy | Zimbabwe Jobs')
        ->and($overrides->fullTitle('Mining jobs', 3))->toBe('Mining jobs - Page 3 | Zimbabwe Jobs');
});

it('hides a page from search engines and takes it out of the sitemap', function () {
    $this->get('/sitemap-pages.xml')->assertOk()->assertSee('<loc>http://localhost/faq</loc>', false);

    SeoPage::create(['path' => '/faq', 'noindex' => true]);

    $this->get('/faq')->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertDontSee('rel="canonical"', false);

    $this->get('/sitemap-pages.xml')->assertOk()
        ->assertDontSee('<loc>http://localhost/faq</loc>', false)
        ->assertSee('<loc>http://localhost/categories</loc>', false);
});

it('treats /jobs and the local hub as one page', function () {
    $page = SeoPage::create(['path' => '/jobs', 'title' => 'Vacancies in Zimbabwe today']);

    expect($page->path)->toBe('/'.Hubs::ZIMBABWE);

    Job::factory()->create();

    $this->get('/zimbabwe')->assertOk()->assertSee('<title>Vacancies in Zimbabwe today | Zimbabwe Jobs</title>', false);
    $this->get('/jobs')->assertOk()->assertSee('<title>Vacancies in Zimbabwe today | Zimbabwe Jobs</title>', false);

    // A search is not that page: it keeps its own head and stays out of the index.
    $this->get('/jobs?q=driver')->assertOk()
        ->assertDontSee('Vacancies in Zimbabwe today', false)
        ->assertSee('noindex', false);
});

it('applies an override to a company page and a job page', function () {
    $company = Company::factory()->create(['name' => 'Acme Mining', 'slug' => 'acme-mining']);
    $job = Job::factory()->create(['company_id' => $company->id, 'title' => 'Shift Boss']);

    SeoPage::create(['path' => '/companies/acme-mining', 'title' => 'Work at Acme Mining']);
    SeoPage::create(['path' => '/jobs/'.$job->slug, 'description' => 'A hand-written description of the shift boss role.']);

    $this->get('/companies/acme-mining')->assertOk()->assertSee('<title>Work at Acme Mining | Zimbabwe Jobs</title>', false);
    $this->get('/jobs/'.$job->slug)->assertOk()
        ->assertSee('content="A hand-written description of the shift boss role."', false);
});

it('drops an override the moment it is removed', function () {
    $page = SeoPage::create(['path' => '/terms', 'title' => 'The rules']);
    $this->get('/terms')->assertSee('<title>The rules | Zimbabwe Jobs</title>', false);

    $page->delete();
    $this->get('/terms')->assertSee('<title>Terms of Use | Zimbabwe Jobs</title>', false);
});

it('serves pages without the override table (fresh install, mid-migration)', function () {
    Schema::drop('seo_pages');
    Schema::drop('seo_redirects');
    Schema::drop('seo_not_found');
    app(PageOverrides::class)->forget();
    app(Redirects::class)->forget();

    $this->get('/privacy')->assertOk();
    $this->get('/no-such-page')->assertNotFound();
});

// --- Title and description patterns ---------------------------------------------

it('keeps the built-in wording until a pattern is set', function () {
    $meta = app(MetaService::class);
    $hub = Hubs::find(Hubs::ZIMBABWE);

    expect($meta->company(new SeoFacet('acme', 'Acme', 3))['title'])->toBe('Acme Jobs & Careers | Zimbabwe Jobs')
        ->and($meta->category($hub, new SeoFacet('mining', 'Mining', 12))['title'])->toBe('Mining Jobs in Zimbabwe | Zimbabwe Jobs')
        ->and(SeoTemplates::render('company', 'title', ['company' => 'Acme']))->toBeNull();
});

it('rewords a whole kind of page from a pattern', function () {
    config([
        'seo.templates.company.title' => 'Careers at {company} ({vacancies}) | {site}',
        'seo.templates.company.description' => '{company} is hiring: {count} open roles in {year}.',
        'seo.templates.category.title' => '{category} vacancies in {hub} | {site}',
        'seo.templates.home.title' => '{site}: {tagline}',
    ]);

    $meta = app(MetaService::class);
    $company = $meta->company(new SeoFacet('acme', 'Acme', 1));

    expect($company['title'])->toBe('Careers at Acme (1 vacancy) | Zimbabwe Jobs')
        ->and($company['open_graph']['og:title'])->toBe($company['title'])
        ->and($company['description'])->toBe('Acme is hiring: 1 open roles in '.now()->format('Y').'.')
        ->and($meta->category(Hubs::find(Hubs::ZIMBABWE), new SeoFacet('mining', 'Mining', 12))['title'])->toBe('Mining vacancies in Zimbabwe | Zimbabwe Jobs')
        ->and($meta->home()['title'])->toBe('Zimbabwe Jobs: Jobs on one platform');
});

it('tidies what an empty placeholder leaves behind', function () {
    config(['seo.templates.job.title' => '{title} at {company} | {location} | {site}']);

    expect(SeoTemplates::render('job', 'title', ['title' => 'Driver', 'company' => 'Acme', 'location' => 'Harare']))->toBe('Driver at Acme | Harare | Zimbabwe Jobs')
        ->and(SeoTemplates::render('job', 'title', ['title' => 'Driver', 'company' => 'Acme', 'location' => null]))->toBe('Driver at Acme | Zimbabwe Jobs');
});

it('reads a pattern an admin saved in the settings', function () {
    SiteSetting::create(['key' => 'seo_tpl_blog_title', 'value' => 'Career advice for Zimbabwe | {site}']);
    SiteSetting::create(['key' => 'seo_site_name', 'value' => 'ZimVacancies']);

    $settings = app(SiteSettings::class);
    $settings->forget();
    $settings->apply();

    expect(app(MetaService::class)->blogIndex()['title'])->toBe('Career advice for Zimbabwe | ZimVacancies');
});

// --- Redirects ------------------------------------------------------------------

it('forwards an old address, counts the visit and keeps the query string', function () {
    $redirect = SeoRedirect::create(['from_path' => '/old-careers/', 'to_url' => '/zimbabwe']);

    expect($redirect->from_path)->toBe('/old-careers');

    $this->get('/old-careers')->assertStatus(301)->assertRedirect('/zimbabwe');
    $this->get('/old-careers/?utm_source=mail')->assertStatus(301)->assertRedirect('/zimbabwe?utm_source=mail');

    expect($redirect->fresh()->hits)->toBe(2)
        ->and($redirect->fresh()->last_hit_at)->not->toBeNull();
});

it('wins over a live page, and can point at another site', function () {
    SeoRedirect::create(['from_path' => '/terms', 'to_url' => 'https://legal.example.test/terms', 'status_code' => 302]);

    $this->get('/terms')->assertStatus(302)->assertRedirect('https://legal.example.test/terms');
});

it('covers every address under a prefix, the longest prefix first', function () {
    SeoRedirect::create(['from_path' => '/news/*', 'to_url' => '/blog']);
    SeoRedirect::create(['from_path' => '/news/2020/*', 'to_url' => '/blog?year=2020']);
    SeoRedirect::create(['from_path' => '/news/exact', 'to_url' => '/faq']);

    $this->get('/news')->assertRedirect('/blog');
    $this->get('/news/some-story')->assertRedirect('/blog');
    $this->get('/news/2020/january/story')->assertRedirect('/blog?year=2020');
    $this->get('/news/exact')->assertRedirect('/faq');
    $this->get('/newsletter')->assertNotFound();
});

it('answers "gone" for a removed page', function () {
    SeoRedirect::create(['from_path' => '/closed-campaign', 'status_code' => 410, 'to_url' => '/ignored']);

    expect(SeoRedirect::first()->to_url)->toBeNull();

    $this->get('/closed-campaign')->assertStatus(410)->assertSee('noindex', false);
});

it('ignores a switched-off redirect, one that loops, and anything under the panels', function () {
    SeoRedirect::create(['from_path' => '/paused', 'to_url' => '/zimbabwe', 'is_active' => false]);
    SeoRedirect::create(['from_path' => '/privacy', 'to_url' => '/privacy']);
    // Could only get here around the form's checks; the middleware must still refuse it.
    SeoRedirect::query()->insert(['from_path' => '/admin/*', 'to_url' => '/', 'status_code' => 301, 'is_active' => true, 'hits' => 0]);
    app(Redirects::class)->forget();

    $this->get('/paused')->assertNotFound();
    $this->get('/privacy')->assertOk();
    $this->get('/admin/jobs')->assertRedirect('/admin/login');
});

it('takes effect, and stops, the moment a redirect is saved or removed', function () {
    $this->get('/moved')->assertNotFound();

    $redirect = SeoRedirect::create(['from_path' => '/moved', 'to_url' => '/faq']);
    $this->get('/moved')->assertRedirect('/faq');

    $redirect->delete();
    $this->get('/moved')->assertNotFound();
});

// --- Dead links -----------------------------------------------------------------

it('counts the dead addresses people ask for', function () {
    $this->get('/jobs/a-job-that-was-removed', ['referer' => 'https://www.google.com/'])->assertNotFound();
    $this->get('/jobs/a-job-that-was-removed/')->assertNotFound();
    $this->get('/old-page')->assertNotFound();

    $hit = NotFoundHit::where('path', '/jobs/a-job-that-was-removed')->first();

    expect(NotFoundHit::count())->toBe(2)
        ->and($hit->hits)->toBe(2)
        ->and($hit->referrer)->toBe('https://www.google.com/')
        ->and($hit->last_seen_at)->not->toBeNull();
});

it('leaves probes, files and the panels out of the list', function (string $path) {
    $this->get($path);

    expect(NotFoundHit::count())->toBe(0);
})->with([
    '/wp-login.php',
    '/.env',
    '/wp-admin/setup-config.php',
    '/missing-image.png',
    '/admin/not-a-screen',
    '/api/not-an-endpoint',
    '/vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php',
    '/<script>alert(1)</script>',
    '/jobs/..%2F..%2Fetc%2Fpasswd%00',
]);

it('does not list a page that exists or a redirect that answered', function () {
    SeoRedirect::create(['from_path' => '/moved', 'to_url' => '/faq']);

    $this->get('/privacy')->assertOk();
    $this->get('/moved')->assertRedirect('/faq');

    expect(NotFoundHit::count())->toBe(0);
});

it('caps the list and prunes addresses nobody asks for any more', function () {
    $log = app(NotFoundLog::class);

    NotFoundHit::create(['path' => '/stale', 'hits' => 4, 'last_seen_at' => now()->subDays(NotFoundLog::KEEP_DAYS + 1)]);
    NotFoundHit::create(['path' => '/fresh', 'hits' => 1, 'last_seen_at' => now()->subDay()]);

    expect($log->prune())->toBe(1)
        ->and(NotFoundHit::pluck('path')->all())->toBe(['/fresh']);

    // A full list stops taking new addresses but keeps counting the ones it has.
    Cache::put('seo.not_found.count', NotFoundLog::CAP, 600);
    $log->record('/brand-new');
    $log->record('/fresh');

    expect(NotFoundHit::count())->toBe(1)
        ->and(NotFoundHit::first()->hits)->toBe(2);
});

// --- robots.txt and verification --------------------------------------------------

it('adds the admin\'s lines and the AI crawler block to robots.txt', function () {
    $this->get('/robots.txt')->assertOk()
        ->assertSee('Disallow: /admin', false)
        ->assertDontSee('GPTBot', false);

    config(['seo.robots.block_ai' => '1', 'seo.robots.extra' => "User-agent: AhrefsBot\r\nDisallow: /"]);

    $body = $this->get('/robots.txt')->assertOk()->getContent();

    expect($body)->toContain("User-agent: GPTBot\n")
        ->toContain("User-agent: AhrefsBot\nDisallow: /\n")
        ->toContain('Disallow: /admin')
        // The sitemap line still closes the file.
        ->and(trim($body))->toEndWith('Sitemap: http://localhost/sitemap.xml');
});

it('prints the verification codes on every page, from a code or a pasted tag', function () {
    expect(Verification::code('<meta name="google-site-verification" content="abc123_DEF-456" />'))->toBe('abc123_DEF-456')
        ->and(Verification::code('  abc123_DEF-456  '))->toBe('abc123_DEF-456')
        ->and(Verification::code('"><script>alert(1)</script>'))->toBe('');

    $this->get('/privacy')->assertDontSee('google-site-verification', false);

    config(['seo.verification.google' => 'abc123_DEF-456', 'seo.verification.bing' => '0123456789ABCDEF']);

    $this->get('/privacy')->assertOk()
        ->assertSee('<meta name="google-site-verification" content="abc123_DEF-456">', false)
        ->assertSee('<meta name="msvalidate.01" content="0123456789ABCDEF">', false)
        ->assertDontSee('yandex-verification', false);
});

// --- Health check -----------------------------------------------------------------

it('counts the content that holds the site back', function () {
    $named = Company::factory()->create(['description' => null, 'logo_url' => null, 'logo' => null]);
    Job::factory()->create(['company_id' => $named->id, 'description' => str_repeat('A full advert. ', 40)]);
    Job::factory()->create(['company_id' => null, 'description' => 'Too short.']);
    SeoPage::create(['path' => '/faq', 'title' => str_repeat('Long title ', 10), 'noindex' => true]);
    NotFoundHit::create(['path' => '/dead', 'hits' => 3, 'last_seen_at' => now()]);
    SeoRedirect::create(['from_path' => '/a', 'to_url' => '/b']);
    SeoRedirect::create(['from_path' => '/b', 'to_url' => '/faq']);

    $checks = collect(app(SeoAudit::class)->checks())->keyBy('key');

    expect($checks['jobs_no_company']['count'])->toBe(1)
        ->and($checks['jobs_thin']['count'])->toBe(1)
        ->and($checks['companies_no_description']['count'])->toBe(1)
        ->and($checks['overrides_long']['count'])->toBe(1)
        ->and($checks['overrides_hidden']['count'])->toBe(1)
        ->and($checks['broken_links']['count'])->toBe(1)
        ->and($checks['redirect_chains']['count'])->toBe(1)
        ->and($checks['redirect_chains']['state'])->toBe(SeoAudit::WARN)
        ->and($checks['articles_no_description']['state'])->toBe(SeoAudit::OK);

    // Worst first: nothing that passed comes before something that did not.
    $states = array_column(app(SeoAudit::class)->checks(), 'state');
    expect(array_search(SeoAudit::OK, $states, true))->toBeGreaterThan(array_search(SeoAudit::WARN, $states, true));
});

it('reports what is set up and counts the sitemaps', function () {
    config(['seo.site.default_image' => '', 'seo.indexing.indexnow_key' => 'abc12345abc12345', 'seo.indexing.google_credentials' => '']);
    Job::factory()->create();

    $audit = app(SeoAudit::class);
    $setup = collect($audit->setup())->keyBy('label');

    expect($setup['Sharing image']['state'])->toBe(SeoAudit::WARN)
        ->and($setup['Bing and others (IndexNow)']['state'])->toBe(SeoAudit::OK)
        ->and($setup['Google job indexing']['state'])->toBe(SeoAudit::WARN);

    $sitemaps = collect($audit->sitemaps())->keyBy('name');

    expect($sitemaps)->toHaveKeys(['sitemap-pages.xml', 'sitemap-zimbabwe.xml', 'sitemap-articles.xml'])
        ->and($sitemaps['sitemap-pages.xml']['count'])->toBeGreaterThan(5);
});
