<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Data\SeoCompany;
use App\Domains\Seo\Data\SeoJob;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Production {@see JobDataSource}: read-only projection over Stream A's tables.
 *
 * PARALLEL-SAFETY: this NEVER creates, alters or writes A's tables, and never
 * imports A's Eloquent models (which don't exist until A lands). It reads via
 * the query builder and is fully guarded — if the listings table is absent,
 * every method returns empty, so the whole SEO surface stays green before A
 * merges. Column names track the documented schema (BACKEND_PLAN §5); unknown
 * columns degrade to null rather than throwing.
 *
 * Stream A's business listings table is `job_listings` (NOT `jobs` — the
 * Foundation's DB queue driver already owns `jobs`; streams never collide on a
 * table name, §3). When A lands, A may keep this reader or bind its own
 * JobDataSource implementation — no SEO code changes either way.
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

        $row = DB::table(self::TABLE)->where('slug', $slug)->first();

        return $row ? $this->map($row) : null;
    }

    public function forHub(string $hub, int $limit = 50000): array
    {
        if (! $this->available()) {
            return [];
        }

        $rows = $this->liveQuery()
            ->where(self::TABLE.'.hub', $hub)
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => $this->map($r))->all();
    }

    public function all(int $limit = 50000): array
    {
        if (! $this->available()) {
            return [];
        }

        return $this->liveQuery()->limit($limit)->get()
            ->map(fn ($r) => $this->map($r))->all();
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
     * Base query for live (indexable) jobs, newest first. Excludes rows past
     * their closing date or flagged expired, guarding on optional columns.
     */
    private function liveQuery(): Builder
    {
        $q = DB::table(self::TABLE);

        if (Schema::hasColumn(self::TABLE, 'expired_at')) {
            $q->whereNull(self::TABLE.'.expired_at');
        }
        if (Schema::hasColumn(self::TABLE, 'status')) {
            $q->whereIn(self::TABLE.'.status', ['published', 'live', 'active']);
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
     * Map a raw listings row (+ resolved company) into the SEO DTO. Reads through
     * fromArray so column-name flexibility lives in one place.
     */
    private function map(object $row): SeoJob
    {
        $data = (array) $row;

        $company = new SeoCompany(
            name: (string) ($data['company_name'] ?? $this->companyField($data, 'name') ?? 'Unknown'),
            slug: $this->companyField($data, 'slug'),
            logoUrl: $this->companyField($data, 'logo') ?? $this->companyField($data, 'logo_url'),
            websiteUrl: $this->companyField($data, 'website') ?? $this->companyField($data, 'website_url'),
        );

        $data['company'] = $company;
        $data['eligibility_labels'] = $this->decodeList($data['eligibility_labels'] ?? $data['eligibility'] ?? null);
        $data['tags'] = $this->decodeList($data['tags'] ?? null);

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
     * True only when Stream A's listings table exists. Cached per request so the
     * reader stays dormant (and crash-free) until A merges.
     */
    private function available(): bool
    {
        static $has = null;

        return $has ??= Schema::hasTable(self::TABLE);
    }
}
