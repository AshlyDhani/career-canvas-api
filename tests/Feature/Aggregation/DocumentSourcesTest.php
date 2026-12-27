<?php

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\SourceIngestor;
use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Flyers\RemoteImage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
| Government, council and bank sources: vacancies published as a PDF notice or
| a flyer, on sites that never take an old notice down. All fixtures, no network.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-27 10:00:00');
    Storage::fake('public');
    Http::preventStrayRequests();

    // Every host name resolves to a public address (attachments are fetched
    // through the same guarded fetcher as flyer images).
    app()->bind(RemoteImage::class, fn () => new RemoteImage(fn (string $host): array => ['93.184.216.34']));
});

/** A real PDF whose text is the given notice. */
function noticePdf(string $html): string
{
    return Pdf::loadHTML('<html><body style="font-family: DejaVu Sans">'.$html.'</body></html>')->output();
}

function pdfResponse(string $bytes)
{
    return Http::response($bytes, 200, ['Content-Type' => 'application/pdf']);
}

it('publishes a recent PDF notice with a copy of the file and its text, and never opens an old one', function () {
    $listing = <<<'HTML'
    <div class="resource-item-list">
      <a href="/resources/download/401" class="resource-doc-item">
        <h4 class="resource-doc-title">Water Engineer</h4><p class="resource-doc-desc">Grade 6 (1 Position)</p>
        <span>Uploaded: 20 Dec 2026</span>
      </a>
      <a href="/resources/download/319" class="resource-doc-item">
        <h4 class="resource-doc-title">Workshop Superintendent</h4><p class="resource-doc-desc">Grade 7 (1 Position)</p>
        <span>Uploaded: 20 Mar 2023</span>
      </a>
    </div>
    HTML;

    $pdf = noticePdf('<h3>VACANCY NOTICE</h3><p>Applications are invited from suitably qualified persons for the post of Water Engineer in the Department of Works, responsible for the design and upkeep of the water reticulation network.</p><p>To arrive not later than: 15 January 2027.</p>');

    Http::fake([
        'https://council.test/vacancies?page=1' => Http::response($listing, 200),
        'https://council.test/vacancies?page=2' => Http::response('', 404),
        'https://council.test/resources/download/401' => pdfResponse($pdf),
    ]);

    $source = Source::factory()->create([
        'name' => 'City of Testville',
        'adapter' => 'html',
        'feed_url' => 'https://council.test/vacancies',
        'config' => [
            'employer_site' => true,
            'company' => 'City of Testville',
            'page_url_template' => 'https://council.test/vacancies?page={page}',
            'max_pages' => 2,
            'cards' => [
                'selector' => "//a[contains(@class,'resource-doc-item')]",
                'document' => '.',
                'title' => ".//*[contains(@class,'resource-doc-title')]",
                'summary' => ".//*[contains(@class,'resource-doc-desc')]",
                'publishedAt' => ".//span[starts-with(normalize-space(),'Uploaded')]",
            ],
            'deadline_from_text' => true,
            'skip_closed' => true,
            'max_age_days' => 60,
            'require_date' => true,
        ],
    ]);

    $run = app(SourceIngestor::class)->run($source);

    expect($run->listings_created)->toBe(1)->and(Job::count())->toBe(1);

    $job = Job::firstOrFail();

    expect($job->title)->toBe('Water Engineer')
        ->and($job->company->name)->toBe('City of Testville')
        ->and($job->description)->toContain('water reticulation network')
        ->and($job->deadline_at->toDateString())->toBe('2027-01-15')
        ->and($job->published_at->toDateString())->toBe('2026-12-20')
        // Our own copy, addressed by path so it survives a change of domain.
        ->and($job->flyer_url)->toMatch('#^/storage/job-media/[0-9a-f]{2}/[0-9a-f]{40}\.pdf$#');

    Storage::disk('public')->assertExists(substr($job->flyer_url, strlen('/storage/')));

    // The 2023 notice was dropped on its upload date alone.
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/download/319'));
});

it('copies a PDF attached to a posting page and shows the page text when it says more', function () {
    $page = <<<'HTML'
    <html><body><h1>Chief Information Security Officer</h1>
    <div class="job-description">
      <p>The bank invites applications for the position of Chief Information Security Officer, reporting to the Chief Risk Officer and leading the cyber security strategy of the whole bank.</p>
      <p><strong>Closing Date:</strong> <strong>10 January 2027</strong></p>
      <p><a class="__cf_email__" href="/cdn-cgi/l/email-protection" data-cfemail="aa">[email&#160;protected]</a></p>
      <p><a href="/uploads/2026/12/Vacancy-CISO.pdf">DOWNLOAD VACANCY NOTICE</a></p>
    </div></body></html>
    HTML;

    Http::fake([
        'https://bank.test/vacancies/' => Http::response('<article class="job-preview"><h5><a href="https://bank.test/job/ciso/">CISO</a></h5></article>', 200),
        'https://bank.test/job/ciso/' => Http::response($page, 200),
        'https://bank.test/uploads/2026/12/Vacancy-CISO.pdf' => pdfResponse(noticePdf('<p>Short notice.</p>')),
    ]);

    $source = Source::factory()->create([
        'name' => 'Test Bank',
        'adapter' => 'html',
        'feed_url' => 'https://bank.test/vacancies/',
        'config' => [
            'employer_site' => true,
            'company' => 'Test Bank',
            'max_pages' => 1,
            'link_selector' => "//article[contains(@class,'job-preview')]//h5/a",
            'deadline_from_text' => true,
            'skip_closed' => true,
            'detect_document' => true,
        ],
    ]);

    app(SourceIngestor::class)->run($source);

    $job = Job::firstOrFail();

    expect($job->title)->toBe('Chief Information Security Officer')
        ->and($job->flyer_url)->toEndWith('.pdf')->toStartWith('/storage/job-media/')
        ->and($job->description)->toContain('cyber security strategy')
        ->and($job->deadline_at->toDateString())->toBe('2027-01-10')
        // A hidden email address is never printed as "[email protected]".
        ->and($job->description)->not->toContain('protected]')
        ->and($job->description)->toContain('email address shown on the original advert');
});

it('skips a posting whose own text says it has closed', function () {
    Http::fake([
        'https://bank.test/vacancies/' => Http::response('<article class="job-preview"><h5><a href="https://bank.test/job/old/">Old</a></h5></article>', 200),
        'https://bank.test/job/old/' => Http::response('<html><body><h1>Card Operations Specialist</h1><div class="job-description"><p>Manage card operations for the bank across all branches and channels.</p><p>Closing Date: 24 April 2026</p></div></body></html>', 200),
    ]);

    $source = Source::factory()->create([
        'adapter' => 'html',
        'feed_url' => 'https://bank.test/vacancies/',
        'config' => ['max_pages' => 1, 'link_selector' => '//h5/a', 'deadline_from_text' => true, 'skip_closed' => true],
    ]);

    $run = app(SourceIngestor::class)->run($source);

    expect($run->listings_found)->toBe(0)->and(Job::count())->toBe(0);
});

it('takes vacancies written out on the listing page itself, keeping only the open ones', function () {
    $page = <<<'HTML'
    <div class="accordion">
      <div class="eael-accordion-list">
        <div id="finance-officer" class="eael-accordion-header"><span class="eael-accordion-tab-title">Finance Officer.</span></div>
        <div class="eael-accordion-content"><p><strong>Job Purpose</strong></p><p>Assist in overseeing financial and management accounting for the institute.</p><p>Applications by not later than 16:00 hours Friday, 15 January 2027.</p></div>
      </div>
      <div class="eael-accordion-list">
        <div id="gardener" class="eael-accordion-header"><span class="eael-accordion-tab-title">Gardener</span></div>
        <div class="eael-accordion-content"><p>Keep the grounds. Apply by not later than 12 October 2023.</p></div>
      </div>
    </div>
    HTML;

    Http::fake(['https://institute.test/careers/' => Http::response($page, 200)]);

    $source = Source::factory()->create([
        'name' => 'Test Institute',
        'adapter' => 'html',
        'feed_url' => 'https://institute.test/careers/',
        'config' => [
            'employer_site' => true,
            'company' => 'Test Institute',
            'max_pages' => 1,
            'cards' => [
                'selector' => "//div[contains(@class,'eael-accordion-list')]",
                'title' => ".//span[contains(@class,'eael-accordion-tab-title')]",
                'description' => ".//div[contains(@class,'eael-accordion-content')]",
                'anchor' => ".//div[contains(@class,'eael-accordion-header')]",
            ],
            'deadline_from_text' => true,
            'skip_closed' => true,
            'require_date' => true,
        ],
    ]);

    app(SourceIngestor::class)->run($source);

    expect(Job::count())->toBe(1);

    $job = Job::firstOrFail();

    expect($job->title)->toBe('Finance Officer')
        ->and($job->source_url)->toBe('https://institute.test/careers/#finance-officer')
        ->and($job->description)->toContain('management accounting')
        ->and($job->deadline_at->toDateString())->toBe('2027-01-15');
});

it('reads employer, town and closing date from a job board feed and skips closed adverts', function () {
    $feed = <<<'XML'
    <?xml version="1.0" encoding="UTF-8"?>
    <rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:job_listing="https://vacancyboard.test">
    <channel>
      <item>
        <title>Chief Operations Officer (COO)</title>
        <link>https://vacancyboard.test/job/coo/</link>
        <pubDate>Sat, 26 Dec 2026 11:37:11 +0000</pubDate>
        <guid isPermaLink="false">https://vacancyboard.test/?p=1</guid>
        <description><![CDATA[DUE: 25 JAN 2027 RE-ADVERT]]></description>
        <content:encoded><![CDATA[<p><strong>DUE: 25 JAN 2027</strong></p><p>Allied Timbers invites applications for the position of Chief Operations Officer.</p><p>Email your CV to hr@alliedtimbers.test</p>]]></content:encoded>
        <job_listing:location><![CDATA[Mutare]]></job_listing:location>
        <job_listing:job_type><![CDATA[Full Time]]></job_listing:job_type>
        <job_listing:company><![CDATA[Allied Timbers Zimbabwe]]></job_listing:company>
      </item>
      <item>
        <title>Stores Clerk</title>
        <link>https://vacancyboard.test/job/stores-clerk/</link>
        <pubDate>Mon, 14 Dec 2026 08:00:00 +0000</pubDate>
        <description><![CDATA[DUE: 23 DEC 2026 Stores clerk wanted]]></description>
        <job_listing:company><![CDATA[Some Shop]]></job_listing:company>
      </item>
    </channel></rss>
    XML;

    Http::fake([
        'https://vacancyboard.test/?feed=job_feed' => Http::response($feed, 200),
        // The page hides the email address; the feed text must be the one kept.
        'https://vacancyboard.test/job/coo/' => Http::response('<html><body><div class="job_description"><p>DUE: 25 JAN 2027</p><p>Allied Timbers invites applications for the position of Chief Operations Officer. Email your CV to <a class="__cf_email__">[email protected]</a> and wait to hear from us soon.</p></div></body></html>', 200),
    ]);

    $source = Source::factory()->create([
        'name' => 'VacancyBoard',
        'adapter' => 'rss',
        'feed_url' => 'https://vacancyboard.test/?feed=job_feed',
        'config' => [
            'feed_content' => true,
            'keep_feed_description' => true,
            'deadline_from_text' => true,
            'skip_closed' => true,
            'detail_selectors' => ['description' => "//div[contains(@class,'job_description')]"],
        ],
    ]);

    $run = app(SourceIngestor::class)->run($source);

    expect($run->listings_found)->toBe(1)->and(Job::count())->toBe(1);

    $job = Job::firstOrFail();

    expect($job->title)->toBe('Chief Operations Officer (COO)')
        ->and($job->company->name)->toBe('Allied Timbers Zimbabwe')
        ->and($job->location_label)->toBe('Mutare')
        ->and($job->employment_type)->toBe('Full-time')
        ->and($job->deadline_at->toDateString())->toBe('2027-01-25')
        ->and($job->description)->toContain('hr@alliedtimbers.test');

    // The closed advert was dropped on the feed alone: its page was never opened.
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'stores-clerk'));
});

it('takes a flyer picture from the advert text only, never the employer logo beside it', function () {
    $png = function (int $width, int $height): string {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    };

    $page = fn (string $title, string $advert) => <<<HTML
    <html><body><h1>{$title}</h1>
    <div class="entry-content">
      <img class="company_logo" src="https://board.test/uploads/employer-512.png" alt="Employer">
      <div class="job_description">{$advert}</div>
    </div></body></html>
    HTML;

    $text = '<p>Applications are invited for the post of Workshop Administrator, who keeps the stores, job cards and service records of a busy vehicle workshop in good order.</p>';

    Http::fake([
        'https://board.test/jobs/' => Http::response('<h3><a href="https://board.test/job/with-flyer/">A</a></h3><h3><a href="https://board.test/job/text-only/">B</a></h3>', 200),
        'https://board.test/job/with-flyer/' => Http::response($page('Workshop Administrator', $text.'<p><img src="https://board.test/uploads/advert.png"></p>'), 200),
        'https://board.test/job/text-only/' => Http::response($page('Stores Clerk', $text), 200),
        'https://board.test/uploads/advert.png' => Http::response($png(800, 1000), 200, ['Content-Type' => 'image/png']),
        'https://board.test/uploads/employer-512.png' => Http::response($png(512, 512), 200, ['Content-Type' => 'image/png']),
    ]);

    $source = Source::factory()->create([
        'name' => 'Test Board',
        'adapter' => 'html',
        'feed_url' => 'https://board.test/jobs/',
        'config' => [
            'max_pages' => 1,
            'link_selector' => '//h3/a',
            'detect_flyer' => true,
            'detail_selectors' => ['description' => "//div[contains(@class,'job_description')]"],
        ],
    ]);

    app(SourceIngestor::class)->run($source);

    $flyers = Job::query()->orderBy('id')->pluck('flyer_url', 'source_url');

    expect($flyers)->toHaveCount(2)
        ->and($flyers['https://board.test/job/with-flyer/'])->toMatch('#^/storage/job-media/[0-9a-f]{2}/[0-9a-f]{40}\.png$#')
        ->and($flyers['https://board.test/job/text-only/'])->toBeNull();

    // The logo was never even downloaded as a flyer candidate.
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'employer-512'));
});
