<?php

namespace App\Domains\Seo\Contracts;

use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Data\SeoJob;

/**
 * The read-only seam between Stream E (SEO) and Stream A (Jobs).
 *
 * Stream E owns NONE of A's tables. Instead of querying `jobs`/`companies`
 * directly, every SEO feature depends on this contract and receives {@see SeoJob}
 * / {@see SeoFacet} DTOs. Two implementations ship:
 *
 *   - EloquentJobDataSource - reads A's tables when they exist (guarded), empty
 *     before A lands. This is the production seam.
 *   - ArrayJobDataSource - an in-memory fixture used by tests and demos.
 *
 * When Stream A merges, A can either keep the guarded reader or bind its own
 * implementation of this interface - no SEO code changes either way.
 */
interface JobDataSource
{
    /**
     * A single indexable job by slug, or null if unknown.
     */
    public function find(string $slug): ?SeoJob;

    /**
     * Open jobs for a hub, newest first. Closed jobs are excluded (see
     * closedForHub()). $limit caps the result for sitemap size safety.
     *
     * @return list<SeoJob>
     */
    public function forHub(string $hub, int $limit = 50000): array;

    /**
     * Closed jobs in a hub whose pages are still on the site (closed within the
     * retention window), most recently closed first. They stay in the sitemap
     * and stay indexable, but carry no JobPosting markup.
     *
     * @return list<SeoJob>
     */
    public function closedForHub(string $hub, int $limit = 50000): array;

    /**
     * Every indexable job across all hubs (sitemap index / counts).
     *
     * @return list<SeoJob>
     */
    public function all(int $limit = 50000): array;

    /**
     * Categories that have at least one live job in the given hub.
     *
     * @return list<SeoFacet>
     */
    public function categoriesForHub(string $hub): array;

    /**
     * Locations that have at least one live job in the given hub.
     *
     * @return list<SeoFacet>
     */
    public function locationsForHub(string $hub): array;

    /**
     * Companies that have at least one live job (optionally hub-scoped).
     *
     * @return list<SeoFacet>
     */
    public function companies(?string $hub = null): array;
}
