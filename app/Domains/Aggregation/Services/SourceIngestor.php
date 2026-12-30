<?php

namespace App\Domains\Aggregation\Services;

use App\Domains\Aggregation\Enums\RawListingStatus;
use App\Domains\Aggregation\Enums\RunStatus;
use App\Domains\Aggregation\Models\RawListing;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Models\SourceRun;
use App\Domains\Aggregation\Scrapers\ScraperFactory;
use App\Domains\Aggregation\Support\NormalizedListing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * The end-to-end ingest pipeline for ONE source (docs/AGGREGATION.md):
 *
 *   raw fetch → stage (raw_listings) → dedup (title+company+location hash) →
 *   promote into job_listings with attribution → record run + last-checked.
 *
 * Queue-independent so it is unit-testable directly; the ScrapeSource queued job
 * is a thin wrapper that calls run(). Every execution is recorded as a
 * SourceRun for observability.
 */
class SourceIngestor
{
    public function __construct(
        private readonly ScraperFactory $scrapers,
        private readonly JobIngestionService $ingestion,
        private readonly DuplicateListings $duplicates,
        private readonly KnownEmployers $employers,
    ) {}

    /**
     * Scrape a source once. Persists a SourceRun (success or failed) and updates
     * the source's last-checked timestamps. Re-throws on failure so the queue
     * can retry, but only after the failed run is durably recorded.
     */
    public function run(Source $source): SourceRun
    {
        $run = $source->runs()->create([
            'status' => RunStatus::Running,
            'started_at' => Carbon::now(),
        ]);

        $source->forceFill(['last_run_at' => Carbon::now()])->save();

        try {
            $counts = $this->ingest($source, $run);

            $run->forceFill([
                'status' => RunStatus::Success,
                'finished_at' => Carbon::now(),
                ...$counts,
            ])->save();

            $source->forceFill(['last_success_at' => Carbon::now()])->save();

            return $run;
        } catch (Throwable $e) {
            $run->forceFill([
                'status' => RunStatus::Failed,
                'finished_at' => Carbon::now(),
                'error' => Str::limit($e->getMessage(), 1000),
            ])->save();

            throw $e;
        }
    }

    /**
     * Fetch, stage, dedup and promote every item. Returns the run's counters.
     *
     * @return array{listings_found: int, listings_created: int, listings_updated: int, listings_duplicated: int}
     */
    private function ingest(Source $source, SourceRun $run): array
    {
        $listings = $this->scrapers->for($source)->fetch($source);

        // Copies of a vacancy are looked for among what is on the site now.
        $this->duplicates->forget();
        $this->employers->forget();

        $created = 0;
        $updated = 0;
        $duplicated = 0;

        /** @var array<string, true> $seen fingerprints promoted within THIS run */
        $seen = [];

        foreach ($listings as $listing) {
            if (! $listing->isPromotable()) {
                $this->stage($source, $run, $listing, RawListingStatus::Ignored);

                continue;
            }

            $fingerprint = $listing->fingerprint();

            // Same job appearing twice in one feed → the first item already
            // staged (and promoted) the canonical raw_listings row for this
            // fingerprint. The unique (source_id, fingerprint) constraint means
            // re-staging would only overwrite that promoted row, so we just
            // count the duplicate and move on.
            if (isset($seen[$fingerprint])) {
                $duplicated++;

                continue;
            }
            $seen[$fingerprint] = true;

            // Purged after its retention window and still on the source: leave it
            // deleted unless the source is clearly advertising it afresh.
            if ($this->isStalePurged($listing, $fingerprint)) {
                RawListing::query()->where('fingerprint', $fingerprint)
                    ->where('status', RawListingStatus::Purged->value)
                    ->update(['fetched_at' => Carbon::now()]);
                $duplicated++;

                continue;
            }

            ['job' => $job, 'created' => $wasCreated, 'duplicate' => $isCopy] = $this->ingestion->upsert($source, $listing);

            // Another source's copy of a listing already on the site: no row of
            // its own. It is tied to that listing (unless that is an employer's
            // own post, which collection never touches) so its closing is shared.
            if ($isCopy) {
                $this->stage($source, $run, $listing, RawListingStatus::Duplicate, $job->job_post_id === null ? $job->id : null);
                $duplicated++;

                continue;
            }

            $this->stage($source, $run, $listing, RawListingStatus::Promoted, $job->id);

            $wasCreated ? $created++ : $updated++;
        }

        return [
            'listings_found' => count($listings),
            'listings_created' => $created,
            'listings_updated' => $updated,
            'listings_duplicated' => $duplicated,
        ];
    }

    /**
     * True when this listing's job was deleted by `jobs:purge-expired` and
     * nothing says it has been re-advertised. Without this a source that never
     * takes old adverts down would resurrect a purged job as brand new, because
     * dateless items get "now" as their posting date.
     *
     * A re-advert is recognised by a closing date in the future or a posting
     * date after the purge; the tombstones are then cleared and it is ingested
     * normally.
     */
    private function isStalePurged(NormalizedListing $listing, string $fingerprint): bool
    {
        $tombstones = RawListing::query()
            ->where('fingerprint', $fingerprint)
            ->where('status', RawListingStatus::Purged->value);

        $purgedAt = (clone $tombstones)->max('purged_at');
        if ($purgedAt === null) {
            return false;
        }

        $readvertised = ($listing->deadlineAt !== null && $listing->deadlineAt->isFuture())
            || ($listing->publishedAt !== null && $listing->publishedAt->greaterThan(Carbon::parse($purgedAt)));

        if ($readvertised) {
            $tombstones->delete();

            return false;
        }

        return true;
    }

    /**
     * Upsert a raw_listings staging row (unique per source+fingerprint), so a
     * re-seen item updates its `fetched_at` (last-checked) rather than duplicating.
     */
    private function stage(
        Source $source,
        SourceRun $run,
        NormalizedListing $listing,
        RawListingStatus $status,
        ?int $jobListingId = null,
    ): void {
        $source->rawListings()->updateOrCreate(
            ['fingerprint' => $listing->fingerprint()],
            [
                'source_run_id' => $run->id,
                'external_id' => $listing->externalId,
                'content_hash' => $listing->contentHash(),
                'title' => $listing->title,
                'company' => $listing->company,
                'location' => $listing->location,
                'url' => $listing->url,
                'apply_url' => $listing->applyUrl,
                'payload' => $listing->raw,
                'status' => $status,
                'job_listing_id' => $jobListingId,
                'fetched_at' => Carbon::now(),
                'promoted_at' => $status === RawListingStatus::Promoted ? Carbon::now() : null,
                'purged_at' => null,
            ],
        );
    }
}
