<?php

namespace App\Domains\Aggregation\Services;

use App\Domains\Aggregation\Models\RawListing;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;
use Illuminate\Support\Carbon;

/**
 * Expires aggregated listings whose deadline has passed.
 *
 * WRITE-CONFINEMENT: only listings A2 itself promoted are touched — the set of
 * `job_listings.id` referenced from `raw_listings.job_listing_id`. Direct/
 * employer posts (Stream A/C) are never mutated here, even if their deadline has
 * passed; their own lifecycle owns that. This keeps A2's writes to `job_listings`
 * confined to rows it created (see JobIngestionService).
 */
class ListingExpiry
{
    /**
     * Mark published aggregated listings past their deadline as expired.
     *
     * @return int number of listings expired
     */
    public function sweep(): int
    {
        $aggregatedIds = RawListing::query()
            ->whereNotNull('job_listing_id')
            ->distinct()
            ->pluck('job_listing_id');

        if ($aggregatedIds->isEmpty()) {
            return 0;
        }

        return Job::query()
            ->whereIn('id', $aggregatedIds)
            ->where('status', JobStatus::Published->value)
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', Carbon::now())
            ->update(['status' => JobStatus::Expired->value]);
    }
}
