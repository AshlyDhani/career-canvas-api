<?php

namespace App\Domains\Aggregation\Jobs;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\SourceIngestor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * QUEUED per-source scraper (docs/BACKEND_PLAN.md §5, docs/AGGREGATION.md).
 * Dispatched by the `aggregation:run` scheduler command onto the `scrapers`
 * queue, which persistent Supervisor/Horizon workers drain (§7 — VPS committed,
 * no cron-only fallback).
 *
 * Thin wrapper: all logic lives in SourceIngestor so it stays unit-testable
 * without the queue. WithoutOverlapping stops two workers scraping the same
 * source at once (polite to the target site + avoids racing the dedup upserts).
 */
class ScrapeSource implements ShouldQueue
{
    use Queueable;

    /** Retry attempts before the job is marked failed. */
    public int $tries = 3;

    /** Seconds to wait before each retry (exponential-ish backoff). */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $sourceId)
    {
        $this->onQueue('scrapers');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("scrape-source-{$this->sourceId}"))->dontRelease()];
    }

    public function handle(SourceIngestor $ingestor): void
    {
        $source = Source::find($this->sourceId);

        if ($source === null || ! $source->is_enabled) {
            return;
        }

        $ingestor->run($source);
    }
}
