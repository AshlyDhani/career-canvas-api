<?php

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\SourceIngestor;
use App\Domains\Jobs\Models\Job;
use Illuminate\Support\Facades\Http;

/**
 * Proves the scrapers OPEN each posting and ingest the real job data - the full
 * description, salary, employment type and real deadline - instead of the feed
 * snippet, and that the HTML adapter paginates listing pages. All fixtures, no
 * network (Http::preventStrayRequests would throw on any un-faked call).
 */
function detailFixture(string $name): string
{
    return file_get_contents(base_path("tests/Fixtures/Aggregation/{$name}"));
}

it('opens each RSS item and promotes the full posting, not the snippet', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://agency.test/feed' => Http::response(detailFixture('feed-with-detail.xml'), 200),
        'https://agency.test/jobs/accountant/' => Http::response(detailFixture('job-jsonld.html'), 200),
    ]);

    $source = Source::factory()->create([
        'adapter' => 'rss',
        'feed_url' => 'https://agency.test/feed',
        'config' => ['fetch_detail' => true],
    ]);

    app(SourceIngestor::class)->run($source);

    $job = Job::where('title', 'Accountant at Acme Widgets')->firstOrFail();

    // Full description from the opened page replaced the RSS snippet.
    expect($job->description)->toContain('general ledger')
        ->and($job->description)->not->toContain('Short RSS snippet')
        // Structured fields only available by opening the posting.
        ->and($job->employment_type)->toBe('Full-time')
        ->and($job->salary_display)->toBe('USD 1200–1800 / month')
        ->and($job->deadline_at->toDateString())->toBe('2026-08-15');
});

it('paginates HTML listing pages and opens every job for full data', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://agency.test/jobs' => Http::response(detailFixture('listing-page-1.html'), 200),
        // Page 2 repeats page 1's links → no new jobs → paging stops.
        'https://agency.test/jobs/page/2/' => Http::response(detailFixture('listing-page-2.html'), 200),
        'https://agency.test/jobs/accountant/' => Http::response(detailFixture('job-jsonld.html'), 200),
        'https://agency.test/jobs/driver/' => Http::response(detailFixture('job-heuristic.html'), 200),
    ]);

    $source = Source::factory()->create([
        'adapter' => 'html',
        'feed_url' => 'https://agency.test/jobs',
        'config' => ['max_pages' => 5],
    ]);

    $run = app(SourceIngestor::class)->run($source);

    // Two distinct jobs harvested across pagination and opened for real data.
    expect($run->listings_found)->toBe(2)
        ->and($run->listings_created)->toBe(2)
        ->and(Job::count())->toBe(2);

    $accountant = Job::where('title', 'Accountant')->firstOrFail();
    expect($accountant->company->name)->toBe('Acme Widgets')
        ->and($accountant->location_label)->toBe('Harare, ZW')
        ->and($accountant->description)->toContain('general ledger');

    $driver = Job::where('title', 'Delivery Driver')->firstOrFail();
    expect($driver->description)->toContain("Class 2 driver's licence");
});

it('keeps the base listing when a posting page is unreachable', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://agency.test/feed' => Http::response(detailFixture('feed-with-detail.xml'), 200),
        'https://agency.test/jobs/accountant/' => Http::response('gone', 500),
    ]);

    $source = Source::factory()->create([
        'adapter' => 'rss',
        'feed_url' => 'https://agency.test/feed',
        'config' => ['fetch_detail' => true],
    ]);

    // A failed detail fetch must not fail the run; the snippet-level listing survives.
    app(SourceIngestor::class)->run($source);

    $job = Job::where('title', 'Accountant at Acme Widgets')->firstOrFail();
    expect($job->description)->toContain('Short RSS snippet');
});

it('drops postings without JobPosting JSON-LD when the source requires it', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://agency.test/jobs' => Http::response(detailFixture('listing-page-1.html'), 200),
        'https://agency.test/jobs/page/2/' => Http::response(detailFixture('listing-page-2.html'), 200),
        'https://agency.test/jobs/accountant/' => Http::response(detailFixture('job-jsonld.html'), 200),
        // No JSON-LD: on boards like Recruitment263 this means the vacancy closed.
        'https://agency.test/jobs/driver/' => Http::response(detailFixture('job-heuristic.html'), 200),
    ]);

    $source = Source::factory()->create([
        'adapter' => 'html',
        'feed_url' => 'https://agency.test/jobs',
        'config' => ['max_pages' => 5, 'require_json_ld' => true],
    ]);

    app(SourceIngestor::class)->run($source);

    expect(Job::count())->toBe(1)
        ->and(Job::where('title', 'Accountant')->exists())->toBeTrue()
        ->and(Job::where('title', 'Delivery Driver')->exists())->toBeFalse();
});
