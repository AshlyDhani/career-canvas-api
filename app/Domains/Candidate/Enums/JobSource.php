<?php

namespace App\Domains\Candidate\Enums;

/**
 * Which table a saved/tracked job points at. A candidate can save or apply to
 * jobs from two independent sources, so references are polymorphic:
 *
 *  - listing → `job_listings` (Stream A, aggregated/scraped listings)
 *  - post    → `job_posts`    (Stream C, direct employer posts)
 *
 * The reference is by (job_source, job_id) value only — NO database-level FK.
 * Both target tables are owned by other streams (docs/BACKEND_PLAN.md §3) and
 * may not both be present at migrate time, and a denormalised snapshot keeps
 * the entry meaningful even if the upstream row is expired/removed.
 */
enum JobSource: string
{
    case Listing = 'listing';
    case Post = 'post';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
