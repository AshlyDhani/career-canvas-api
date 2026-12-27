<?php

namespace App\Domains\Seo\Services;

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Data\SeoCompany;
use App\Domains\Seo\Data\SeoJob;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Production {@see JobDataSource}: read-only projection over Stream A's tables.
 *
 * PARALLEL-SAFETY: this NEVER creates, alters or writes A's tables, and never
 * imports A's Eloquent models. It reads via the query builder and is fully
 * guarded - if the listings table (or a related table/column) is absent, the
 * affected read degrades to empty rather than throwing, so the whole SEO
 * surface stays green even against a bare foundation.
 *
 * Stream A's business listings table is `job_listings` (NOT `jobs` - the
 * Foundation's DB queue driver already owns `jobs`; streams never collide on a
 * table name, §3). A relates everything by FK: the hub lives in `hub_id`
 * (→ `hubs`), the company in `company_id` (→ `companies`), category/location
 * likewise, and eligibility labels / tags are child rows
 * (`job_eligibility_labels`, `job_tags`). This reader joins the parents and
 * hydrates the children so JobPosting gets its hub slug, hiringOrganization,
 * applicantLocationRequirements (← eligibility) and keywords (← tags).
 * (Closes E-FU-1 + folds in A-FU-1 - see docs/BACKEND_PLAN.md §9.)
 */
final class EloquentJobDataSource implements JobDataSource
{
    /** Stream A's business listings table (its `JobListing` model → `job_listings`). */
    private const TABLE = 'job_listings';

    public function find(string $slug): ?SeoJob
    {
        if (! $this->available() || ! Schema::hasColumn(self::TABLE, 'slug')) {
            return null;
        }

        // A single job, closed ones included: their pages stay up for the
        // retention window and still need meta.
        $rows = $this->baseQuery()->where(self::TABLE.'.slug', $slug)->limit(1)->get();

        return $this->hydrate($rows)[0] ?? null;
    }

    public function forHub(string $hub, int $limit = 50000): array
    {
        if (! $this->available() || ! $this->hasHubJoin()) {
            return [];
        }

        $rows = $this->liveQuery()
            ->where('hubs.slug', $hub)
            ->limit($limit)
            ->get();

        return $this->hydrate($rows);
    }

    public function closedForHub(string $hub, int $limit = 50000): array
    {
        if (! $this->available() || ! $this->hasHubJoin()
            || ! Schema::hasColumn(self::TABLE, 'status') || ! Schema::hasColumn(self::TABLE, 'deadline_at')) {
            return [];
        }

        $t = self::TABLE;
        $cutoff = now()->subDays(Job::CLOSED_RETENTION_DAYS);

        // Mirrors Job::scopeViewable() minus the open listings: expired or past
        // the deadline, but not yet past the retention window.
        $rows = $this->baseQuery()
            ->where('hubs.slug', $hub)
            ->whereIn("{$t}.status", ['published', 'expired'])
            ->where(fn ($w) => $w->whereNull("{$t}.published_at")->orWhere("{$t}.published_at", '<=', now()))
            ->where(fn ($w) => $w->where("{$t}.status", 'expired')->orWhere("{$t}.deadline_at", '<', now()))
            ->where(fn ($w) => $w->whereNull("{$t}.deadline_at")->orWhere("{$t}.deadline_at", '>=', $cutoff))
            ->orderByDesc("{$t}.deadline_at")
            ->limit($limit)
            ->get();

        return $this->hydrate($rows);
    }

    public function all(int $limit = 50000): array
    {
        if (! $this->available()) {
            return [];
        }

        return $this->hydrate($this->liveQuery()->limit($limit)->get());
    }

    public function categoriesForHub(string $hub): array
    {
        return $this->wrap($this->forHub($hub))->categoriesForHub($hub);
    }

    public function locationsForHub(string $hub): array
    {
        return $this->wrap($this->forHub($hub))->locationsForHub($hub);
    }

    public function companies(?string $hub = null): array
    {
        $jobs = $hub === null ? $this->all() : $this->forHub($hub);

        return $this->wrap($jobs)->companies($hub);
    }

    /**
     * Base projection: the listing row plus its resolved parents (hub slug,
     * company, category, location) via LEFT JOINs. Each join is guarded on its
     * FK column + table so the reader stays resilient against a partial schema.
     * Children (eligibility labels, tags) are attached later in {@see hydrate()}
     * to avoid row multiplication.
     */
    private function baseQuery(): Builder
    {
        $q = DB::table(self::TABLE)->select(self::TABLE.'.*');

        if ($this->hasHubJoin()) {
            $q->leftJoin('hubs', 'hubs.id', '=', self::TABLE.'.hub_id')
                ->addSelect('hubs.slug as hub');
        }
        if (Schema::hasColumn(self::TABLE, 'company_id') && Schema::hasTable('companies')) {
            $q->leftJoin('companies', 'companies.id', '=', self::TABLE.'.company_id')
                ->addSelect([
                    'companies.name as company_name',
                    'companies.slug as company_slug',
                    'companies.website as company_website',
                ]);
        }
        if (Schema::hasColumn(self::TABLE, 'category_id') && Schema::hasTable('categories')) {
            $q->leftJoin('categories', 'categories.id', '=', self::TABLE.'.category_id')
                ->addSelect([
                    'categories.name as category',
                    'categories.slug as category_slug',
                ]);
        }
        if (Schema::hasColumn(self::TABLE, 'location_id') && Schema::hasTable('locations')) {
            $q->leftJoin('locations', 'locations.id', '=', self::TABLE.'.location_id')
                ->addSelect([
                    'locations.name as location_locality',
                    'locations.province as location_region',
                    'locations.country as location_country',
                ]);
        }

        return $q;
    }

    /**
     * Base query for live (indexable) jobs, newest first. Excludes rows past
     * their closing date or flagged expired, guarding on optional columns.
     */
    private function liveQuery(): Builder
    {
        $q = $this->baseQuery();

        if (Schema::hasColumn(self::TABLE, 'expired_at')) {
            $q->whereNull(self::TABLE.'.expired_at');
        }
        if (Schema::hasColumn(self::TABLE, 'status')) {
            $q->whereIn(self::TABLE.'.status', ['published', 'live', 'active']);
        }
        // Scheduled listings (published_at in the future) 404 on the job API, so
        // they must not be advertised in the sitemap either.
        if (Schema::hasColumn(self::TABLE, 'published_at')) {
            $q->where(fn ($w) => $w->whereNull(self::TABLE.'.published_at')->orWhere(self::TABLE.'.published_at', '<=', now()));
        }
        foreach (['deadline_at', 'expires_at', 'valid_through'] as $col) {
            if (Schema::hasColumn(self::TABLE, $col)) {
                $q->where(fn ($w) => $w->whereNull(self::TABLE.".{$col}")->orWhere(self::TABLE.".{$col}", '>=', now()));

                break;
            }
        }

        $orderCol = collect(['published_at', 'created_at'])
            ->first(fn (string $c): bool => Schema::hasColumn(self::TABLE, $c)) ?? 'id';

        return $q->orderByDesc(self::TABLE.".{$orderCol}");
    }

    /**
     * Turn raw listing rows into {@see SeoJob} DTOs, attaching each row's
     * eligibility labels and tags fetched in two batched child queries (one
     * `whereIn` each - no N+1).
     *
     * @param  Collection<int, object>  $rows
     * @return list<SeoJob>
     */
    private function hydrate(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('id')->all();
        $eligibility = $this->childValues('job_eligibility_labels', $ids, 'label');
        $tags = $this->childValues('job_tags', $ids, 'label');

        return $rows->map(function (object $row) use ($eligibility, $tags): SeoJob {
            $data = (array) $row;
            $data['eligibility_labels'] = $eligibility[$row->id] ?? [];
            $data['tags'] = $tags[$row->id] ?? [];

            return $this->map($data);
        })->all();
    }

    /**
     * Fetch a child table's string column grouped by parent listing id. Guarded
     * so a missing child table simply yields no labels rather than throwing.
     *
     * @param  list<int>  $ids
     * @return array<int, list<string>>
     */
    private function childValues(string $table, array $ids, string $column): array
    {
        if ($ids === [] || ! Schema::hasTable($table)) {
            return [];
        }

        $out = [];
        DB::table($table)
            ->whereIn('job_listing_id', $ids)
            ->orderBy('id')
            ->get(['job_listing_id', $column])
            ->each(function (object $r) use (&$out, $column): void {
                $out[$r->job_listing_id][] = (string) $r->{$column};
            });

        return $out;
    }

    /**
     * Map a projected listing row (parents joined, children pre-attached) into
     * the SEO DTO. Reads through fromArray so column-name flexibility lives in
     * one place.
     *
     * @param  array<string, mixed>  $data
     */
    private function map(array $data): SeoJob
    {
        $company = new SeoCompany(
            name: (string) ($data['company_name'] ?? 'Unknown'),
            slug: $this->companyField($data, 'slug'),
            logoUrl: $this->companyField($data, 'logo') ?? $this->companyField($data, 'logo_url'),
            websiteUrl: $this->companyField($data, 'website') ?? $this->companyField($data, 'website_url'),
        );

        $data['company'] = $company;
        $data['eligibility_labels'] = $this->decodeList($data['eligibility_labels'] ?? $data['eligibility'] ?? null);
        $data['tags'] = $this->decodeList($data['tags'] ?? null);

        // A stores the salary cadence as `salary_period` (month|year|hour); the
        // DTO/JSON-LD want a schema.org unitText (MONTH|YEAR|HOUR|…).
        if (! isset($data['salary_unit']) && ! empty($data['salary_period'])) {
            $data['salary_unit'] = strtoupper((string) $data['salary_period']);
        }

        // Closed flag (no JobPosting markup): derive from lifecycle status.
        if (! isset($data['expired']) && isset($data['status'])) {
            $data['expired'] = in_array($data['status'], ['expired', 'closed'], true);
        }
        // Withdrawn (noindex): taken down or never published, so the page 404s.
        if (! isset($data['withdrawn']) && isset($data['status'])) {
            $data['withdrawn'] = in_array($data['status'], ['closed', 'draft'], true);
        }

        return SeoJob::fromArray($data);
    }

    /**
     * Resolve a company attribute from either a denormalised column on the job
     * row (company_slug, …) or a joined value. Returns null when unavailable so
     * the reader stays resilient to A's final column layout.
     *
     * @param  array<string, mixed>  $data
     */
    private function companyField(array $data, string $field): ?string
    {
        $val = $data["company_{$field}"] ?? null;

        return $val === null ? null : (string) $val;
    }

    /**
     * Postgres text[]/JSON columns arrive as strings; normalise to a PHP list.
     *
     * @return list<string>
     */
    private function decodeList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_map('strval', $value));
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return array_values(array_map('strval', $decoded));
            }

            // Postgres array literal like {A,B}
            $trimmed = trim($value, '{}');

            return $trimmed === '' ? [] : array_map(fn (string $s): string => trim($s, '"'), explode(',', $trimmed));
        }

        return [];
    }

    /**
     * @param  list<SeoJob>  $jobs
     */
    private function wrap(array $jobs): ArrayJobDataSource
    {
        return new ArrayJobDataSource($jobs);
    }

    /**
     * True when the listing → hub join is available (A's `hub_id` FK + `hubs`).
     * Hub scoping keys off `hubs.slug`, so without it hub reads yield nothing.
     */
    private function hasHubJoin(): bool
    {
        return Schema::hasColumn(self::TABLE, 'hub_id') && Schema::hasTable('hubs');
    }

    /**
     * True only when Stream A's listings table exists. Cached per request so the
     * reader stays dormant (and crash-free) until A merges.
     */
    private function available(): bool
    {
        static $has = null;

        return $has ??= Schema::hasTable(self::TABLE);
    }
}
