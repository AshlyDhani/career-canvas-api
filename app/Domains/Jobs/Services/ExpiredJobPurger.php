<?php

namespace App\Domains\Jobs\Services;

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Services\SearchEngineNotifier;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Deletes listings whose retention window is over (Job::scopePurgeable): closed
 * for more than Job::CLOSED_RETENTION_DAYS. Until then a closed listing stays on
 * the site, marked closed, because old job pages still bring search traffic.
 *
 * What goes with the listing:
 *  - job_tags / job_eligibility_labels: removed by their cascading FKs.
 *  - raw_listings: kept as tombstones (status `purged`, payload dropped) so the
 *    next scrape does not re-create a job the source never took down.
 *  - saved_jobs pointing at it: deleted (the page they link to is gone).
 *  - applications_tracker entries: kept as the candidate's own record, with the
 *    dead reference cleared (they carry a title/company snapshot).
 *  - featured_placements on it: marked expired.
 * Employer posts (`job_posts`) are not touched; only their public projection goes.
 */
class ExpiredJobPurger
{
    public function __construct(private readonly SearchEngineNotifier $notifier) {}

    /**
     * @return array{count: int, slugs: list<string>}
     */
    public function purge(bool $dryRun = false): array
    {
        $slugs = [];
        $googleUrls = [];
        $blocked = array_map('strtolower', (array) config('seo.no_job_posting_sources', []));

        Job::query()->purgeable()->with('company')->chunkById(200, function ($jobs) use (&$slugs, &$googleUrls, $blocked, $dryRun) {
            foreach ($jobs as $job) {
                $slugs[] = $job->slug;

                // Google's Indexing API only ever heard about pages that carried
                // JobPosting markup: a named employer and a source that allows it.
                $employer = trim((string) $job->company?->name);
                if ($employer !== '' && ! in_array(strtolower((string) $job->source_name), $blocked, true)) {
                    $googleUrls[] = SiteUrl::job($job->slug);
                }
            }

            if (! $dryRun) {
                $this->delete($jobs->modelKeys());
            }
        });

        if (! $dryRun && $slugs !== []) {
            $this->tellSearchEngines(array_map(fn (string $slug) => SiteUrl::job($slug), $slugs), $googleUrls);
        }

        return ['count' => count($slugs), 'slugs' => $slugs];
    }

    /** @param  list<int>  $ids */
    private function delete(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            if (Schema::hasTable('raw_listings')) {
                DB::table('raw_listings')->whereIn('job_listing_id', $ids)->update([
                    'status' => 'purged',
                    'job_listing_id' => null,
                    'payload' => null,
                    'purged_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (Schema::hasTable('saved_jobs')) {
                DB::table('saved_jobs')->where('job_source', 'listing')->whereIn('job_id', $ids)->delete();
            }

            if (Schema::hasTable('applications_tracker')) {
                DB::table('applications_tracker')->where('job_source', 'listing')->whereIn('job_id', $ids)
                    ->update(['job_source' => null, 'job_id' => null, 'job_url' => null]);
            }

            if (Schema::hasTable('featured_placements')) {
                DB::table('featured_placements')->where('placeable_type', 'job_listing')->whereIn('placeable_id', $ids)
                    ->where('status', 'active')->update(['status' => 'expired', 'updated_at' => now()]);
            }

            Job::query()->whereIn('id', $ids)->delete();
        });
    }

    /**
     * The pages now 404; say so rather than wait for a crawl. Best effort: a
     * failed ping must never undo or block the purge.
     *
     * @param  list<string>  $urls
     * @param  list<string>  $googleUrls
     */
    private function tellSearchEngines(array $urls, array $googleUrls): void
    {
        try {
            if ($this->notifier->indexNowEnabled()) {
                $this->notifier->indexNow($urls);
            }
            if ($this->notifier->googleEnabled() && $googleUrls !== []) {
                $this->notifier->google($googleUrls, 'URL_DELETED');
            }
        } catch (Throwable $e) {
            Log::warning('Could not notify search engines about purged jobs', ['error' => $e->getMessage()]);
        }
    }
}
