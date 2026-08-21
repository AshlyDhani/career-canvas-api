<?php

use App\Domains\Aggregation\Jobs\ScrapeSource;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\SourceIngestor;
use App\Domains\Jobs\Models\Job;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('is a queued job on the scrapers queue', function () {
    $job = new ScrapeSource(1);

    expect($job)->toBeInstanceOf(ShouldQueue::class)
        ->and($job->queue)->toBe('scrapers')
        ->and($job->tries)->toBe(3);
});

it('aggregation:run dispatches a scraper job for each due source', function () {
    Queue::fake();

    Source::factory()->create(['is_enabled' => true, 'last_run_at' => null]);            // due
    Source::factory()->disabled()->create();                                             // skip
    Source::factory()->robotsDisallowed()->create();                                     // skip
    Source::factory()->create(['last_run_at' => now(), 'fetch_frequency_minutes' => 360]); // not due yet

    $this->artisan('aggregation:run')->assertSuccessful();

    Queue::assertPushed(ScrapeSource::class, 1);
});

it('aggregation:run --force ignores the fetch frequency', function () {
    Queue::fake();

    Source::factory()->create(['last_run_at' => now(), 'fetch_frequency_minutes' => 360]);

    $this->artisan('aggregation:run --force')->assertSuccessful();

    Queue::assertPushed(ScrapeSource::class, 1);
});

it('aggregation:run --sync ingests inline through the pipeline', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://vacancymail.test/feed' => Http::response(
            file_get_contents(base_path('tests/Fixtures/Aggregation/vacancymail.xml')),
            200,
        ),
    ]);

    Source::factory()->create([
        'slug' => 'vacancymail',
        'adapter' => 'rss',
        'feed_url' => 'https://vacancymail.test/feed',
        'config' => ['company_separator' => ' at '],
    ]);

    $this->artisan('aggregation:run --sync --source=vacancymail')->assertSuccessful();

    expect(Job::count())->toBe(3);
});

it('the queued job runs the ingestor when handled', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://vacancymail.test/feed' => Http::response(
            file_get_contents(base_path('tests/Fixtures/Aggregation/vacancymail.xml')),
            200,
        ),
    ]);

    $source = Source::factory()->create([
        'adapter' => 'rss',
        'feed_url' => 'https://vacancymail.test/feed',
        'config' => ['company_separator' => ' at '],
    ]);

    (new ScrapeSource($source->id))->handle(app(SourceIngestor::class));

    expect(Job::count())->toBe(3)
        ->and($source->runs()->count())->toBe(1);
});
