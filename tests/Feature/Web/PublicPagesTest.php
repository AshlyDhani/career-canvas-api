<?php

use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Seo\Models\Article;
use App\Domains\Web\Support\ApplyRoute;
use App\Domains\Web\Support\ArticleBody;
use App\Domains\Web\Support\Faqs;
use App\Domains\Web\Support\JobBody;
use Illuminate\Support\Facades\Cache;

/*
| The public website: server-rendered Blade pages (routes/web.php).
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0]);

    $this->hub = Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
    $this->category = Category::factory()->create(['slug' => 'web-test-category', 'name' => 'Web Test Category']);
    $this->location = Location::factory()->create(['slug' => 'harare', 'name' => 'Harare']);
    $this->company = Company::factory()->create(['slug' => 'acme-zw', 'name' => 'Acme Zimbabwe']);
});

function webJob(array $attributes = []): Job
{
    $test = test();

    return Job::factory()->create($attributes + [
        'hub_id' => $test->hub->id,
        'category_id' => $test->category->id,
        'location_id' => $test->location->id,
        'company_id' => $test->company->id,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
    ]);
}

it('renders the home page with the newest jobs first', function () {
    webJob(['title' => 'Older Role', 'published_at' => now()->subDays(5)]);
    webJob(['title' => 'Newest Role', 'published_at' => now()->subHour()]);
    webJob(['title' => 'Middle Role', 'published_at' => now()->subDays(2)]);

    $this->get('/')
        ->assertOk()
        ->assertSeeInOrder(['Latest jobs', 'Newest Role', 'Middle Role', 'Older Role'])
        // The questions have a page of their own, linked from the footer.
        ->assertDontSee('FAQPage', false)
        ->assertSee('<a href="/faq"', false)
        ->assertSee('<link rel="canonical"', false);
});

it('lists jobs newest first with closed jobs after live ones', function () {
    webJob(['title' => 'Live Old', 'published_at' => now()->subDays(9)]);
    webJob(['title' => 'Closed Recent', 'published_at' => now()->subDays(1), 'deadline_at' => now()->subDay()]);
    webJob(['title' => 'Live New', 'published_at' => now()->subHours(2)]);

    $this->get('/jobs')
        ->assertOk()
        ->assertSeeInOrder(['Live New', 'Live Old', 'Closed Recent'])
        ->assertSee('index, follow', false);
});

it('filters the listing and keeps filtered pages out of the index', function () {
    webJob(['title' => 'Mine Surveyor']);
    webJob(['title' => 'Payroll Clerk']);

    $this->get('/jobs?q=surveyor')
        ->assertOk()
        ->assertSee('Mine Surveyor')
        ->assertDontSee('Payroll Clerk')
        ->assertSee('noindex, follow', false);
});

it('ignores malformed filter values instead of failing', function () {
    webJob(['title' => 'Still Listed']);

    $this->get('/jobs?sort=bogus&date=whenever&page=abc')->assertOk()->assertSee('Still Listed');
});

it('shows a job with its instructions and job posting markup', function () {
    $job = webJob([
        'title' => 'Site Engineer',
        'description' => '<p>Build things. See <a href="https://source.example/job">the source</a>.</p>',
        'application_instructions' => 'Email your CV to hr@acme.co.zw before Friday.',
        'source_url' => 'https://source.example/job',
    ]);

    $this->get('/jobs/'.$job->slug)
        ->assertOk()
        ->assertSee('Site Engineer')
        ->assertSee('How to apply')
        ->assertSee('mailto:hr@acme.co.zw', false)
        ->assertSee('"@type":"JobPosting"', false)
        ->assertDontSee('<a href="https://source.example/job">', false);
});

it('keeps a closed job viewable and indexable but without job posting markup', function () {
    $job = webJob(['title' => 'Closed Role', 'status' => JobStatus::Expired->value, 'deadline_at' => now()->subDays(10)]);

    $this->get('/jobs/'.$job->slug)
        ->assertOk()
        ->assertSee('This vacancy has closed')
        ->assertSee('Applications closed')
        ->assertSee('index, follow', false)
        ->assertDontSee('"@type":"JobPosting"', false);
});

it('returns 404 for an unknown job and an unknown page', function () {
    $this->get('/jobs/does-not-exist')->assertNotFound()->assertSee('Page not found');
    $this->get('/definitely-not-a-page')->assertNotFound();
});

it('renders hub, category and location pages', function () {
    webJob(['title' => 'Hub Listed Role']);

    $this->get('/zimbabwe')->assertOk()->assertSee('Hub Listed Role');
    $this->get('/zimbabwe/category/web-test-category')->assertOk()->assertSee('Hub Listed Role')->assertSee('Web Test Category jobs in Zimbabwe');
    $this->get('/zimbabwe/location/harare')->assertOk()->assertSee('Hub Listed Role')->assertSee('Jobs in Harare');
    $this->get('/not-a-hub/category/web-test-category')->assertNotFound();
});

it('marks an empty category page noindex', function () {
    $this->get('/zimbabwe/category/web-test-category')->assertOk()->assertSee('noindex, follow', false);
});

it('gives every listing one address and sends the other shapes to it', function () {
    Hub::factory()->create(['slug' => 'remote', 'name' => 'Remote']);
    webJob(['title' => 'One Address Role']);

    // The hub lives in the path, not in ?hub=.
    $this->get('/jobs?hub=remote')->assertRedirect('/remote')->assertStatus(301);
    $this->get('/jobs?hub=zimbabwe&q=clerk')->assertRedirect('/zimbabwe?q=clerk')->assertStatus(301);
    $this->get('/remote?hub=remote')->assertRedirect('/remote')->assertStatus(301);

    // So does a single category, or else a single town.
    $this->get('/jobs?category=web-test-category')->assertRedirect('/zimbabwe/category/web-test-category')->assertStatus(301);
    $this->get('/zimbabwe?location=harare&type=Full-time')->assertRedirect('/zimbabwe/location/harare?type=Full-time')->assertStatus(301);
    $this->get('/zimbabwe/location/harare?category=web-test-category')
        ->assertRedirect('/zimbabwe/category/web-test-category?location=harare')->assertStatus(301);
    $this->get('/remote/category/web-test-category?hub=all')->assertRedirect('/jobs?hub=all&category=web-test-category');

    // The old site-wide category and town pages are the hub's pages now.
    $this->get('/jobs/category/web-test-category')->assertRedirect('/zimbabwe/category/web-test-category')->assertStatus(301);
    $this->get('/jobs/location/harare?page=2')->assertRedirect('/zimbabwe/location/harare?page=2')->assertStatus(301);
    $this->get('/jobs/location/atlantis')->assertNotFound();
});

it('indexes hub, category and town pages and nothing filtered', function () {
    config(['app.url' => 'https://jobs.test', 'seo.frontend_url' => 'https://jobs.test']);
    foreach (range(1, 21) as $i) {
        webJob(['title' => "Indexed Role {$i}"]);
    }

    // /jobs is the local listing: the same page as /zimbabwe, which is the one indexed.
    $this->get('/jobs')->assertOk()
        ->assertSee('<link rel="canonical" href="https://jobs.test/zimbabwe">', false)
        ->assertSee('content="index, follow"', false);
    $this->get('/zimbabwe')->assertOk()
        ->assertSee('<link rel="canonical" href="https://jobs.test/zimbabwe">', false)
        ->assertSee('"name":"Zimbabwe jobs","item":"https://jobs.test/zimbabwe"', false);
    $this->get('/zimbabwe/category/web-test-category')->assertOk()
        ->assertSee('<link rel="canonical" href="https://jobs.test/zimbabwe/category/web-test-category">', false)
        ->assertSee('content="index, follow"', false)
        ->assertSee('"position":3,"name":"Web Test Category","item":"https://jobs.test/zimbabwe/category/web-test-category"', false);

    // Later pages are their own page.
    $this->get('/zimbabwe?page=2')->assertOk()
        ->assertSee('<link rel="canonical" href="https://jobs.test/zimbabwe?page=2">', false)
        ->assertSee('Jobs in Zimbabwe - Page 2 |', false);

    // A search or an extra filter is never indexed, and names no canonical.
    foreach (['/zimbabwe?q=Indexed', '/zimbabwe/category/web-test-category?type=Full-time', '/jobs?hub=all'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('content="noindex, follow"', false)
            ->assertDontSee('rel="canonical"', false);
    }
});

it('shows the listing with breadcrumbs, hub tabs that keep the filters, and an ad above the footer', function () {
    $remote = Hub::factory()->create(['slug' => 'remote', 'name' => 'Remote']);
    webJob(['title' => 'Local Auditor']);
    webJob(['title' => 'Remote Auditor', 'hub_id' => $remote->id]);

    $html = $this->get('/zimbabwe/category/web-test-category?q=Auditor')->assertOk()
        ->assertSee('aria-label="Breadcrumb"', false)
        ->assertSee('Local Auditor')
        ->assertDontSee('Remote Auditor')
        ->getContent();

    // The other hub's tab carries the search and the category across.
    expect($html)->toContain('href="/remote/category/web-test-category?q=Auditor"')
        ->toContain('href="/jobs?hub=all&amp;q=Auditor&amp;category=web-test-category"')
        // Removing the category chip goes back to the hub, keeping the search.
        ->toContain('href="/zimbabwe?q=Auditor"');

    // Top of the page and above the footer.
    expect(substr_count($this->get('/zimbabwe')->getContent(), 'Advertisement'))->toBeGreaterThanOrEqual(3);
});

it('points a search with no local matches at the hubs that have some', function () {
    $remote = Hub::factory()->create(['slug' => 'remote', 'name' => 'Remote']);
    webJob(['title' => 'Local Auditor']);
    webJob(['title' => 'Remote Hydrologist', 'hub_id' => $remote->id]);

    $this->get('/zimbabwe?q=Hydrologist')->assertOk()
        ->assertSee('No roles match these filters')
        ->assertSee('1 match in Remote')
        ->assertSee('href="/remote?q=Hydrologist"', false);
});

it('renders the category and company directories and a company page', function () {
    webJob(['title' => 'Company Listed Role']);

    $this->get('/categories')->assertOk()->assertSee('Web Test Category');
    $this->get('/companies')->assertOk()->assertSee('Acme Zimbabwe');
    $this->get('/companies/acme-zw')->assertOk()->assertSee('Company Listed Role');
});

it('renders the blog index and an article', function () {
    $article = Article::factory()->create([
        'title' => 'How to write a CV',
        'slug' => 'how-to-write-a-cv',
        'body' => '<p>Start with a summary.</p>',
        'status' => 'published',
        'published_at' => now()->subDay(),
    ]);

    $this->get('/blog')->assertOk()->assertSee('How to write a CV');
    $this->get('/blog/'.$article->slug)->assertOk()->assertSee('Start with a summary.');
});

it('gives a blog article a sidebar: contents, newest jobs, topics and the CV card', function () {
    webJob(['title' => 'Sidebar Listed Role']);
    $article = Article::factory()->create([
        'slug' => 'interview-guide',
        'body' => '<h2>Before the interview</h2><p>Read the advert again.</p><h2 id="on-the-day">On the day</h2><p>Arrive early.</p><h2>Before the interview</h2><p>Twice.</p>',
        'status' => 'published',
        'published_at' => now()->subDay(),
    ]);

    $this->get('/blog/'.$article->slug)
        ->assertOk()
        ->assertSee('data-test="article-sidebar"', false)
        // Every main heading is linked from "In this article", and has the id the link points to.
        ->assertSeeInOrder(['<h2 id="before-the-interview">', '<h2 id="on-the-day">', '<h2 id="before-the-interview-2">'], false)
        ->assertSeeInOrder(['In this article', 'href="#before-the-interview"', 'href="#on-the-day"', 'href="#before-the-interview-2"'], false)
        ->assertSee('1 min read')
        ->assertSeeInOrder(['Latest Zimbabwe jobs', 'Sidebar Listed Role'])
        ->assertSee('Build my CV free');
});

it('breaks a long article above a heading for an ad, and leaves a short one whole', function () {
    $paragraphs = str_repeat('<p>'.str_repeat('Plain advice in a sentence. ', 10).'</p>', 3);
    $long = '<p>Intro.</p><h2>One</h2>'.$paragraphs.'<ul><li>A</li><li>B</li></ul><h2>Two</h2>'.$paragraphs.'<h2>Three</h2>'.$paragraphs;

    $read = ArticleBody::read($long);

    expect($read['parts'])->toHaveCount(2)
        ->and((string) $read['parts'][1])->toStartWith('<h2 id="two">')
        // Nothing is lost or changed by the break.
        ->and(implode('', array_map('strval', $read['parts'])))->toBe(str_replace(['<h2>One', '<h2>Two', '<h2>Three'], ['<h2 id="one">One', '<h2 id="two">Two', '<h2 id="three">Three'], $long))
        ->and(array_column($read['headings'], 'text'))->toBe(['One', 'Two', 'Three']);

    // No headings: between two paragraphs. Short: not at all.
    expect(ArticleBody::read(str_repeat('<p>'.str_repeat('Plain advice in a sentence. ', 10).'</p>', 8))['parts'])->toHaveCount(2)
        ->and(ArticleBody::read('<p>Start with a summary.</p>')['parts'])->toHaveCount(1)
        ->and(ArticleBody::read(null)['parts'])->toHaveCount(1);
});

it('has an About page and a Contact page, linked from every page and listed for crawlers', function () {
    config([
        'app.url' => 'https://jobs.test',
        'seo.frontend_url' => 'https://jobs.test',
        'site.contact_email' => 'team@jobs.test',
        'site.contact_phone' => '+263 77 000 0000',
        'site.contact_location' => 'Harare, Zimbabwe',
    ]);

    $this->get('/about')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://jobs.test/about">', false)
        ->assertSee('"@type":"AboutPage"', false)
        ->assertSee('Where the vacancies come from')
        ->assertSee('How the site is paid for')
        ->assertSee('<a href="/contact"', false)
        // Pages about the site itself carry no adverts.
        ->assertDontSee('data-ad-slot', false)
        ->assertDontSee('data-partner-slot', false);

    $this->get('/contact')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://jobs.test/contact">', false)
        ->assertSee('"@type":"ContactPage"', false)
        ->assertSee('mailto:team@jobs.test', false)
        ->assertSee('tel:+263770000000', false)
        ->assertSee('Harare, Zimbabwe')
        ->assertSee('mailto:team@jobs.test?subject=Report%20a%20listing', false)
        ->assertSee('We are not the employer')
        ->assertDontSee('data-ad-slot', false)
        ->assertDontSee('data-partner-slot', false);

    // With no email on file the page still works: the topics keep their links.
    config(['site.contact_email' => null]);
    $this->get('/contact')->assertOk()->assertDontSee('mailto:', false)->assertSee('See advertising options');

    $this->get('/about-us')->assertRedirect('/about')->assertStatus(301);
    $this->get('/contact-us')->assertRedirect('/contact')->assertStatus(301);

    webJob();
    $this->get('/')->assertOk()->assertSee('<a href="/about"', false)->assertSee('<a href="/contact"', false);

    expect($this->get('/sitemap-pages.xml')->assertOk()->getContent())
        ->toContain('<loc>https://jobs.test/about</loc>')
        ->toContain('<loc>https://jobs.test/contact</loc>');
    $this->get('/llms.txt')->assertOk()->assertSee('https://jobs.test/about', false)->assertSee('https://jobs.test/contact', false);
});

it('serves the policy pages and crawler files', function () {
    foreach (['privacy', 'terms', 'cookies'] as $policy) {
        $this->get('/'.$policy)->assertOk()->assertSee('Last updated');
    }

    // The site has no cookie banner, so neither page may promise a consent
    // step. Both name Google's cookies and say where to switch them off.
    config(['site.ga.measurement_id' => null, 'site.gtm_id' => null, 'site.page_cache_ttl' => 0]);
    foreach (['privacy', 'cookies'] as $policy) {
        $this->get('/'.$policy)
            ->assertSee('Third party vendors, including Google, use cookies')
            ->assertSee('https://adssettings.google.com', false)
            ->assertDontSee('after you accept')
            ->assertDontSee('your cookie choice')
            ->assertDontSee('Google Analytics');
    }

    // Google Analytics is only mentioned while it is switched on.
    config(['site.ga.measurement_id' => 'G-TEST123']);
    $this->get('/privacy')->assertSee('Google Analytics');
    $this->get('/cookies')->assertSee('Measuring visits');

    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap:');
    $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $this->get('/ads.txt')->assertOk()->assertSee('google.com, pub-');
    webJob(['title' => 'Feed Role']);
    $this->get('/feed.rss')->assertOk()->assertSee('Feed Role');
});

it('sets no cookies on public pages and replays them from the page cache', function () {
    config(['site.page_cache_ttl' => 300]);
    webJob(['title' => 'Cached Role']);

    $first = $this->get('/jobs');
    $first->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    expect($first->headers->getCookies())->toBe([]);

    Job::query()->update(['title' => 'Changed After Caching']);

    $this->get('/jobs')->assertOk()->assertHeader('X-Page-Cache', 'HIT')->assertSee('Cached Role');

    Cache::store('file')->flush();
});

it('strips links and urls from job descriptions', function () {
    $html = (string) JobBody::render('<p>Apply at <a href="https://x.example/a">our site</a> or https://x.example/b now.</p>');

    expect($html)->toContain('our site')->not->toContain('<a ')->not->toContain('x.example');

    $text = (string) JobBody::render("Requirements\n\n- Degree\n- 2 years experience\n\nSend <b>nothing</b> risky.");

    expect($text)->toContain('<h3>Requirements</h3>')
        ->toContain('<li>Degree</li>')
        ->toContain('&lt;b&gt;nothing&lt;/b&gt;');
});

it('resolves the apply route for each kind of listing', function () {
    $instructions = ApplyRoute::for(webJob([
        'application_instructions' => 'Email jobs@acme.co.zw or see https://source.example/x and https://careers.acme.co.zw/apply.',
        'source_url' => 'https://www.source.example/listing',
    ]));

    expect($instructions->method)->toBe('instructions')
        ->and($instructions->emails)->toBe(['jobs@acme.co.zw'])
        ->and($instructions->links)->toBe(['https://careers.acme.co.zw/apply'])
        ->and($instructions->text)->not->toContain('http');

    $external = ApplyRoute::for(webJob(['application_instructions' => null, 'apply_url' => 'https://careers.acme.co.zw/1']));
    expect($external->method)->toBe('external')->and($external->label())->toBe('Apply Now');

    $closed = ApplyRoute::for(webJob(['deadline_at' => now()->subDay(), 'apply_url' => 'https://careers.acme.co.zw/1']));
    expect($closed->method)->toBe('none')->and($closed->label())->toBe('Applications closed');
});

it('lists the site-wide pages in their own sitemap when this app is the public site', function () {
    webJob();
    config(['app.url' => 'https://jobs.test', 'seo.frontend_url' => 'https://jobs.test']);

    $this->get('/sitemap.xml')->assertOk()->assertSee('https://jobs.test/sitemap-pages.xml', false);

    $xml = $this->get('/sitemap-pages.xml')->assertOk()->getContent();
    expect($xml)->toContain('<loc>https://jobs.test/</loc>')
        ->toContain('<loc>https://jobs.test/categories</loc>')
        ->toContain('<loc>https://jobs.test/companies</loc>')
        ->toContain('<loc>https://jobs.test/faq</loc>')
        ->toContain('<loc>https://jobs.test/cv/builder</loc>')
        ->toContain('<loc>https://jobs.test/employer</loc>')
        // The listing's pages are in the hub sitemaps, once each.
        ->not->toContain('<loc>https://jobs.test/jobs</loc>')
        ->not->toContain('/jobs/category/');

    expect($this->get('/sitemap-zimbabwe.xml')->assertOk()->getContent())
        ->toContain('<loc>https://jobs.test/zimbabwe</loc>')
        ->toContain('<loc>https://jobs.test/zimbabwe/category/web-test-category</loc>')
        ->toContain('<loc>https://jobs.test/zimbabwe/location/harare</loc>');
});

it('leaves the pages sitemap out of the index while a separate frontend fronts the API', function () {
    config(['app.url' => 'https://api.jobs.test', 'seo.frontend_url' => 'https://jobs.test']);

    $this->get('/sitemap.xml')->assertOk()->assertDontSee('sitemap-pages.xml', false);
});

it('redirects a retired category slug to the category that replaced it', function () {
    $this->get('/jobs/category/information-technology')->assertRedirect('/zimbabwe/category/technology')->assertStatus(301);
    $this->get('/zimbabwe/category/ict')->assertRedirect('/zimbabwe/category/technology')->assertStatus(301);
    $this->get('/jobs/category/no-such-field')->assertNotFound();
});

it('lists local jobs by default and other hubs only when they are picked', function () {
    $remote = Hub::factory()->create(['slug' => 'remote', 'name' => 'Remote']);
    webJob(['title' => 'Harare Bookkeeper']);
    webJob(['title' => 'Remote Bookkeeper', 'hub_id' => $remote->id]);

    $this->get('/jobs')->assertOk()
        ->assertSee('Harare Bookkeeper')
        ->assertDontSee('Remote Bookkeeper')
        ->assertSee('Jobs in Zimbabwe')
        ->assertSee('content="index, follow"', false);

    $this->get('/remote')->assertOk()
        ->assertSee('Remote Bookkeeper')
        ->assertDontSee('Harare Bookkeeper')
        ->assertSee('content="index, follow"', false);

    $this->get('/jobs?hub=all')->assertOk()->assertSee('Harare Bookkeeper')->assertSee('Remote Bookkeeper');

    // A keyword search stays inside the hub being viewed.
    $this->get('/jobs?q=Bookkeeper')->assertOk()->assertSee('Harare Bookkeeper')->assertDontSee('Remote Bookkeeper');
    $this->get('/jobs?hub=nonsense')->assertOk()->assertSee('Harare Bookkeeper')->assertDontSee('Remote Bookkeeper');
});

it('opens the home page on local jobs with the other hubs one click away', function () {
    $remote = Hub::factory()->create(['slug' => 'remote', 'name' => 'Remote']);
    webJob(['title' => 'Harare Bookkeeper']);
    webJob(['title' => 'Remote Bookkeeper', 'hub_id' => $remote->id]);

    $html = $this->get('/')->assertOk()->getContent();

    // The local board is the visible one; the remote board is in the page but hidden until its tab is clicked.
    expect($html)->toContain('id="board-tab-zimbabwe"')->toContain('id="board-tab-remote"')
        ->not->toContain('Newest first')->not->toContain('most recent of');
    expect(strpos($html, 'Harare Bookkeeper'))->toBeLessThan(strpos($html, 'Remote Bookkeeper'));
    expect($html)->toMatch('/id="board-zimbabwe"[^>]*x-show="hub === \'zimbabwe\'"\s*>/')
        ->toMatch('/id="board-remote"[^>]*x-cloak/');
});

it('shows the application deadline on job cards and calls out the last days', function () {
    webJob(['title' => 'Relaxed Role', 'deadline_at' => now()->addYear()->startOfYear()->addMonths(5)->setDay(9)]);
    webJob(['title' => 'Urgent Role', 'deadline_at' => now()->addDays(2)->endOfDay()]);
    webJob(['title' => 'Last Day Role', 'deadline_at' => now()->endOfDay()]);

    $this->get('/')->assertOk()
        ->assertSee('Deadline 9 Jun '.now()->addYear()->year)
        ->assertSee('2 days left')
        ->assertSee('Closes today');
});

it('puts the latest listing of the busiest companies in the hero ticker', function () {
    $busy = Company::factory()->create(['name' => 'Busy Mining Co']);
    $others = Company::factory()->count(2)->create();
    webJob(['title' => 'Older Busy Role', 'company_id' => $busy->id, 'published_at' => now()->subDays(3)]);
    webJob(['title' => 'Newest Busy Role', 'company_id' => $busy->id, 'published_at' => now()->subHour()]);
    $others->each(fn (Company $company) => webJob(['company_id' => $company->id]));

    $html = $this->get('/')->assertOk()->assertSee('Latest from top companies')->getContent();

    $slider = substr($html, strpos($html, 'id="spotlight-title"'), strpos($html, 'id="latest-jobs-title"') - strpos($html, 'id="spotlight-title"'));
    expect($slider)->toContain('Busy Mining Co')->toContain('Newest Busy Role')
        ->not->toContain('Older Busy Role');
    // The busiest company leads the row.
    expect(strpos($slider, 'Busy Mining Co'))->toBeLessThan(strpos($slider, e($others->first()->name)));
});

it('leaves the ticker out until there are enough companies to fill it', function () {
    webJob();

    $this->get('/')->assertOk()->assertDontSee('Latest from top companies');
});

it('offers job alerts by email and WhatsApp in the footer of every page, with a preferences dialog', function () {
    webJob();

    foreach (['/', '/jobs', '/categories'] as $path) {
        $this->get($path)->assertOk()
            ->assertSee('x-data="alertSignup"', false)
            ->assertSee('x-data="alertDialog"', false)
            ->assertSee('WhatsApp')
            ->assertSee('Which fields interest you?')
            ->assertSee("toggle('categories', 'web-test-category')", false)
            ->assertSee("toggle('locations', 'harare')", false);
    }
});

it('answers the frequently asked questions on their own page, every answer in the markup', function () {
    webJob();
    config(['app.url' => 'https://jobs.test', 'seo.frontend_url' => 'https://jobs.test']);

    $html = $this->get('/faq')
        ->assertOk()
        ->assertSee('index, follow', false)
        ->assertSee('<link rel="canonical" href="https://jobs.test/faq">', false)
        ->assertSee('BreadcrumbList', false)
        ->getContent();

    $faqs = app(Faqs::class)->all();
    expect(count($faqs))->toBeGreaterThan(20);
    foreach ($faqs as $faq) {
        expect($html)->toContain(e($faq['q']))->toContain((string) Faqs::html($faq['a']));
    }

    $this->get('/faqs')->assertRedirect('/faq')->assertStatus(301);
});

it('links each answer to the page that serves the question, and only to pages with jobs', function () {
    // The fixed categories are already in the database; only Mining gets a live job here.
    webJob(['category_id' => Category::where('slug', 'mining')->sole()->id]);

    $html = $this->get('/faq')->assertOk()->getContent();

    expect($html)
        ->toContain('<a href="/zimbabwe">latest jobs in Zimbabwe</a>')
        ->toContain('<a href="/remote">remote jobs</a>')
        ->toContain('<a href="/cruise-ship">cruise ship jobs</a>')
        ->toContain('<a href="/cv/builder">free CV builder</a>')
        ->toContain('<a href="/cv">professional CV writing</a>')
        ->toContain('<a href="/talent/register">Register your CV</a>')
        ->toContain('<a href="/employer">Create a free employer account</a>')
        ->toContain('<a href="#footer-alerts-title">job alerts</a>')
        // The busiest town and field come from the live listings.
        ->toContain('<a href="/zimbabwe/location/harare">Harare</a>')
        ->toContain('<a href="/zimbabwe/category/mining">Mining</a>')
        ->toContain('<a href="/zimbabwe/category/mining">mining jobs</a>')
        // A field with no open roles is named but not linked: its page is kept out of the index.
        ->toContain('grouped under NGO and development jobs.')
        ->not->toContain('/category/ngo-development');
});

it('marks up the questions as an FAQPage whose answers carry full addresses', function () {
    webJob();
    config(['app.url' => 'https://jobs.test', 'seo.frontend_url' => 'https://jobs.test']);

    $html = $this->get('/faq')->assertOk()->getContent();

    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $blocks);
    $page = collect($blocks[1])->map(fn ($json) => json_decode($json, true))->firstWhere('@type', 'FAQPage');

    expect($page)->not->toBeNull()
        ->and($page['mainEntity'])->toHaveCount(count(app(Faqs::class)->all()))
        ->and($page['mainEntity'][0]['name'])->toBe('How do I find a job in Zimbabwe?')
        ->and($page['mainEntity'][0]['acceptedAnswer']['text'])
        ->toContain('<a href="https://jobs.test/zimbabwe">latest jobs in Zimbabwe</a>')
        ->toContain('<a href="https://jobs.test/faq#footer-alerts-title">sign up for free job alerts</a>')
        ->not->toContain('href="/');
});

it('puts an ad in the middle of a long description, above a heading, and nowhere in a short one', function () {
    $paragraph = '<p>'.str_repeat('We are looking for a careful, organised person to join the finance team. ', 6).'</p>';
    $long = '<h3>About the role</h3>'.$paragraph.$paragraph
        .'<h3>Requirements</h3><ul><li>Degree</li><li>Three years of experience</li></ul>'.$paragraph
        .'<h3>How we work</h3>'.$paragraph.$paragraph;

    [$start, $rest] = JobBody::split($long);
    expect((string) $rest)->toStartWith('<h3>Requirements</h3>')
        ->and((string) $start.(string) $rest)->toBe((string) JobBody::render($long));

    // Too short: left whole.
    expect(JobBody::split('<h3>About</h3><p>Short and sweet.</p><h3>Apply</h3><p>Email us.</p>')[1])->toBeNull()
        // A heading inside a list or wrapper is not a place to cut.
        ->and(JobBody::split('<div>'.$long.'</div>')[1])->toBeNull();

    // No heading at all: it breaks between the two paragraphs nearest the middle.
    [$start, $rest] = JobBody::split(str_repeat($paragraph, 6));
    expect((string) $start)->toBe(str_repeat($paragraph, 3))
        ->and((string) $rest)->toBe(str_repeat($paragraph, 3));

    // Never between a line that introduces a list and the list, nor after a heading.
    $lead = '<p>'.str_repeat('The person we are looking for will be expected to do the following. ', 8).'</p>';
    [$start, $rest] = JobBody::split($lead.$lead.'<p>You will:</p>'.$lead.$lead.$lead);
    expect((string) $rest)->toBe('<p>You will:</p>'.$lead.$lead.$lead);

    // Headings only near the two ends, as in a notice that is one long list of
    // duties: the heading a little off the middle is used, and the list is left whole.
    $duty = '<li>'.str_repeat('Coordinate the work of the department and report on it. ', 3).'</li>';
    $notice = '<h3>Summary</h3>'.$paragraph.'<h3>Duties</h3><ol>'.str_repeat($duty, 9).'</ol>'
        .'<h3>Qualifications</h3><ul>'.str_repeat($duty, 4).'</ul>';
    [$start, $rest] = JobBody::split($notice);
    expect((string) $rest)->toStartWith('<h3>Qualifications</h3>')
        ->and((string) $start.(string) $rest)->toBe($notice);

    // Nothing but one long list: it breaks between two points, and the numbers carry on.
    [$start, $rest] = JobBody::split('<ol>'.str_repeat($duty, 12).'</ol>');
    expect((string) $start)->toBe('<ol>'.str_repeat($duty, 6).'</ol>')
        ->and((string) $rest)->toBe('<ol start="7">'.str_repeat($duty, 6).'</ol>');
    expect((string) JobBody::split('<ul>'.str_repeat($duty, 12).'</ul>')[1])->toBe('<ul>'.str_repeat($duty, 6).'</ul>')
        // A list inside another list is never broken.
        ->and(JobBody::split('<ul><li>Duties<ol>'.str_repeat($duty, 12).'</ol></li></ul>')[1])->toBeNull();

    // Lists one after another break between two of them.
    expect((string) JobBody::split(str_repeat('<ul>'.$duty.$duty.$duty.'</ul>', 4))[1])->toBe(str_repeat('<ul>'.$duty.$duty.$duty.'</ul>', 2));

    // One paragraph of lines: it breaks at a line that follows a full sentence, never mid sentence.
    $line = str_repeat('We are looking for a careful person', 4).', who is organised. ';
    [$start, $rest] = JobBody::split('<p>'.implode('<br>', array_fill(0, 12, trim($line))).'</p>');
    expect((string) $start)->toBe('<p>'.implode('<br>', array_fill(0, 6, trim($line))).'</p>')
        ->and((string) $rest)->toBe('<p>'.implode('<br>', array_fill(0, 6, trim($line))).'</p>')
        // Solid text with no break in it is left whole.
        ->and(JobBody::split('<p>'.str_repeat($line, 14).'</p>')[1])->toBeNull();

    // A very long description is broken twice, near its thirds, above headings.
    $section = fn (string $title) => '<h3>'.$title.'</h3>'.$paragraph.$paragraph;
    $veryLong = $section('One').$section('Two').$section('Three').$section('Four').$section('Five').$section('Six');
    $parts = JobBody::parts($veryLong);
    expect($parts)->toHaveCount(3)
        ->and((string) $parts[1])->toStartWith('<h3>Three</h3>')
        ->and((string) $parts[2])->toStartWith('<h3>Five</h3>')
        ->and(implode('', array_map('strval', $parts)))->toBe($veryLong)
        // A long one is broken once, and split() never gives more than two parts.
        ->and(JobBody::parts($long))->toHaveCount(2)
        ->and((string) JobBody::split($veryLong)[1])->toStartWith('<h3>Four</h3>');

    $job = webJob(['title' => 'Long Description Role', 'description' => $long]);
    $html = $this->get('/jobs/'.$job->slug)->assertOk()->getContent();
    expect($html)->toContain('data-test="description-ad"')
        ->and(strpos($html, 'data-test="description-ad"'))->toBeLessThan(strpos($html, 'Requirements</h3>'))
        ->and(strpos($html, 'data-test="description-ad"'))->toBeGreaterThan(strpos($html, 'About the role</h3>'));

    $short = webJob(['title' => 'Short Description Role', 'description' => '<p>Short and sweet.</p>']);
    $this->get('/jobs/'.$short->slug)->assertOk()->assertDontSee('data-test="description-ad"', false);

    $veryLongJob = webJob(['title' => 'Very Long Description Role', 'description' => $veryLong]);
    expect(substr_count($this->get('/jobs/'.$veryLongJob->slug)->assertOk()->getContent(), 'data-test="description-ad"'))->toBe(2);
});

it('renders a description that was stored as escaped markup as markup, not as raw tags', function () {
    $stored = "<p>&lt;div&gt;&lt;H3 style='margin: 0px'&gt;&lt;b&gt;Your Purpose&lt;/b&gt;&lt;/H3&gt;&lt;p style=\"text-align:justify\"&gt;Curate the wine list.&lt;/p&gt;"
        .'&lt;ul&gt;&lt;li&gt;Train the team&lt;/li&gt;&lt;/ul&gt;&lt;script&gt;alert(1)&lt;/script&gt;&lt;/div&gt;</p>';

    $html = (string) JobBody::render($stored);

    expect($html)->toContain('Your Purpose')->toContain('<li>Train the team</li>')->toContain('Curate the wine list.')
        ->not->toContain('&lt;')->not->toContain('style=')->not->toContain('alert(1)');

    // Text that merely mentions a tag is left alone.
    expect((string) JobBody::render('<p>Know your &lt;div&gt; from your &lt;span&gt;.</p>'))->toContain('&lt;div&gt;');
});

it('puts an ad just above how to apply on a job page', function () {
    $job = webJob(['title' => 'Apply Ad Role']);

    $html = $this->get('/jobs/'.$job->slug)->assertOk()->assertSee('How to apply')->getContent();

    expect(substr_count($html, 'data-test="apply-ad"'))->toBe(1)
        ->and(strpos($html, 'data-test="apply-ad"'))->toBeLessThan(strpos($html, 'id="apply"'))
        ->and(strpos($html, 'data-test="apply-ad"'))->toBeGreaterThan(strpos($html, 'Overview'));
});
