<?php

use App\Domains\Aggregation\Enums\RawListingStatus;
use App\Domains\Aggregation\Enums\RunStatus;
use App\Domains\Aggregation\Models\RawListing;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\SourceIngestor;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * DoD (docs/BACKEND_PLAN.md §5, Stream A2): one source scraped end-to-end into
 * live listings with attribution + dedup — using a fixture, never the network.
 */
function fakeVacancyMail(): Source
{
    // A real network call would throw, proving the scraper only uses the fake.
    Http::preventStrayRequests();
    Http::fake([
        'https://vacancymail.test/feed' => Http::response(
            file_get_contents(base_path('tests/Fixtures/Aggregation/vacancymail.xml')),
            200,
            ['Content-Type' => 'application/rss+xml'],
        ),
    ]);

    return Source::factory()->create([
        'slug' => 'vacancymail',
        'name' => 'VacancyMail',
        'hub_slug' => 'zimbabwe',
        'adapter' => 'rss',
        'feed_url' => 'https://vacancymail.test/feed',
        'website_url' => 'https://vacancymail.co.zw',
        // fetch_detail off: this suite asserts the pure feed→ingest path. The
        // open-the-posting enrichment is covered by JobDetailFetcherTest and
        // ScraperDetailEnrichmentTest with their own fixtures.
        'config' => ['company_separator' => ' at ', 'fetch_detail' => false],
    ]);
}

it('scrapes a source end-to-end into live listings with attribution', function () {
    $source = fakeVacancyMail();

    $run = app(SourceIngestor::class)->run($source);

    // Three unique listings promoted; the 4th feed item is a same-fingerprint dupe.
    expect(Job::count())->toBe(3);
    expect($run->status)->toBe(RunStatus::Success)
        ->and($run->listings_found)->toBe(4)
        ->and($run->listings_created)->toBe(3)
        ->and($run->listings_updated)->toBe(0)
        ->and($run->listings_duplicated)->toBe(1);

    $job = Job::where('title', 'Senior Software Engineer')->firstOrFail();

    // Attribution (Module 10) written onto Stream A's columns.
    expect($job->source_name)->toBe('VacancyMail')
        ->and($job->source_url)->toBe('https://vacancymail.co.zw/jobs/senior-software-engineer-dpo')
        ->and($job->apply_url)->toBe('https://vacancymail.co.zw/jobs/senior-software-engineer-dpo')
        ->and($job->status)->toBe(JobStatus::Published)
        ->and($job->hub->slug)->toBe('zimbabwe')
        ->and($job->company->name)->toBe('DPO Group')   // split from "Title at Company"
        ->and($job->category->name)->toBe('Technology')
        ->and($job->published_at)->not->toBeNull()
        ->and($job->search_document)->toContain('Senior Software Engineer');
});

it('stages every fetched item in raw_listings with a promotion back-link', function () {
    $source = fakeVacancyMail();

    app(SourceIngestor::class)->run($source);

    // 3 unique fingerprints staged (the duplicate collapses onto the same row).
    expect($source->rawListings()->count())->toBe(3);

    $promoted = RawListing::where('status', RawListingStatus::Promoted)->get();
    expect($promoted)->toHaveCount(3);
    $promoted->each(fn (RawListing $r) => expect($r->job_listing_id)->not->toBeNull());
});

it('is idempotent: a second run dedups instead of duplicating', function () {
    $source = fakeVacancyMail();
    $ingestor = app(SourceIngestor::class);

    $ingestor->run($source);
    $second = $ingestor->run($source->fresh());

    // No new job_listings or raw_listings; the re-seen items update in place.
    expect(Job::count())->toBe(3)
        ->and($source->rawListings()->count())->toBe(3)
        ->and($second->listings_created)->toBe(0)
        ->and($second->listings_updated)->toBe(3)
        ->and($second->listings_duplicated)->toBe(1);
});

it('records last-checked timestamps on the source', function () {
    $source = fakeVacancyMail();

    app(SourceIngestor::class)->run($source);
    $source->refresh();

    expect($source->last_run_at)->not->toBeNull()
        ->and($source->last_success_at)->not->toBeNull();
});

it('records a failed run and rethrows when the feed is unreachable', function () {
    Http::preventStrayRequests();
    Http::fake(['https://broken.test/feed' => Http::response('nope', 500)]);

    $source = Source::factory()->create([
        'adapter' => 'rss',
        'feed_url' => 'https://broken.test/feed',
    ]);

    expect(fn () => app(SourceIngestor::class)->run($source))
        ->toThrow(RequestException::class);

    expect($source->runs()->first()->status)->toBe(RunStatus::Failed);
    expect(Job::count())->toBe(0);
});

it('keeps a dateless listing\'s first-seen time across re-scrapes', function () {
    Http::preventStrayRequests();
    Http::fake(['https://vacancymail.test/feed' => Http::response(
        '<?xml version="1.0"?><rss version="2.0"><channel><item>'
        .'<title>Driver - Expiry Date: 2099-01-01</title>'
        .'<link>https://vacancymail.test/jobs/driver-1/</link>'
        .'<guid>https://vacancymail.test/jobs/driver-1/</guid>'
        .'<description>Drive.</description></item></channel></rss>',
        200,
    )]);

    $source = Source::factory()->create([
        'slug' => 'vacancymail', 'name' => 'VacancyMail', 'hub_slug' => 'zimbabwe',
        'adapter' => 'rss', 'feed_url' => 'https://vacancymail.test/feed',
        'config' => ['fetch_detail' => false],
    ]);
    $ingestor = app(SourceIngestor::class);

    $ingestor->run($source);

    $job = Job::where('title', 'Driver')->firstOrFail();
    expect($job->deadline_at->toDateString())->toBe('2099-01-01');

    $job->forceFill(['published_at' => now()->subDays(3)])->save();
    $firstSeen = $job->fresh()->published_at;

    // Re-ingesting the same dateless feed must not bump it back to "just now".
    $ingestor->run($source);

    expect($job->fresh()->published_at->equalTo($firstSeen))->toBeTrue();
});
