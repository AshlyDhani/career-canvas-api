<?php

namespace App\Domains\Jobs\Services;

use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * Builds the public job-listing query from validated filter input - shared by
 * the global (/api/jobs) and hub-scoped (/api/hubs/{hub}/jobs) endpoints.
 *
 * Full-text search (docs/BACKEND_PLAN.md §5) has two backends:
 *  - PostgreSQL (dev/CI/prod): the STORED `search_vector` tsvector + GIN index,
 *    queried with websearch_to_tsquery and ranked with ts_rank.
 *  - SQLite (default local test DB): a LIKE fallback over `search_document`.
 * Both read the same `search_document` the Job model keeps in sync.
 */
class JobQuery
{
    /**
     * @param  array<string, mixed>  $filters  validated JobIndexRequest input
     * @return Builder<Job>
     */
    public function build(array $filters): Builder
    {
        // Listings closed within the last 30 days stay visible (marked expired),
        // always after the open ones.
        $query = Job::query()->viewable()
            ->with(['hub', 'company', 'category', 'tags']);
        self::closedLast($query);

        $this->applyTextSearch($query, $this->term($filters));
        $this->applyFacetFilters($query, $filters);
        $this->applySort($query, $filters['sort'] ?? null, $this->term($filters), isset($filters['seed']) ? (int) $filters['seed'] : null);

        return $query;
    }

    /**
     * Suggestions for an empty result set (§5 "no results" suggestions): the
     * most active categories and locations in the same scope, so the frontend
     * can offer a way forward instead of a dead end.
     *
     * @param  Builder<Job>  $scoped  a base scope (e.g. hub-limited), without the
     *                                filters that produced zero results
     * @return array<string, mixed>
     */
    public function suggestions(Builder $scoped): array
    {
        $topCategories = (clone $scoped)
            ->published()
            ->whereNotNull('category_id')
            ->selectRaw('category_id, count(*) as aggregate')
            ->groupBy('category_id')
            ->orderByDesc('aggregate')
            ->with('category')
            ->limit(6)
            ->get()
            ->map(fn (Job $j) => $j->category ? [
                'slug' => $j->category->slug,
                'name' => $j->category->name,
                'jobs_count' => (int) $j->aggregate,
            ] : null)
            ->filter()
            ->values();

        $topLocations = (clone $scoped)
            ->published()
            ->whereNotNull('location_id')
            ->selectRaw('location_id, count(*) as aggregate')
            ->groupBy('location_id')
            ->orderByDesc('aggregate')
            ->with('location')
            ->limit(6)
            ->get()
            ->map(fn (Job $j) => $j->location ? [
                'slug' => $j->location->slug,
                'name' => $j->location->name,
                'jobs_count' => (int) $j->aggregate,
            ] : null)
            ->filter()
            ->values();

        return [
            'message' => 'No roles match these filters. Try a broader search or one of these.',
            'categories' => $topCategories,
            'locations' => $topLocations,
        ];
    }

    /** A fresh base scope for the same hub (used to build suggestions). */
    public function baseScope(?int $hubId = null): Builder
    {
        $query = Job::query();

        if ($hubId !== null) {
            $query->where('hub_id', $hubId);
        }

        return $query;
    }

    /**
     * websearch_to_tsquery needs PostgreSQL 11+; older servers (9.6/10) only
     * have plainto_tsquery (all words ANDed, no quoted phrases / OR / minus).
     *
     * @param  Builder<Job>  $query
     */
    private function tsQueryFn(Builder $query): string
    {
        static $fn = null;

        return $fn ??= ((int) $query->getConnection()->selectOne('show server_version_num')->server_version_num >= 110000)
            ? 'websearch_to_tsquery'
            : 'plainto_tsquery';
    }

    private function term(array $filters): ?string
    {
        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';

        return $q === '' ? null : $q;
    }

    /**
     * @param  Builder<Job>  $query
     */
    private function applyTextSearch(Builder $query, ?string $term): void
    {
        if ($term === null) {
            return;
        }

        if ($query->getConnection()->getDriverName() === 'pgsql') {
            $query->whereRaw("search_vector @@ {$this->tsQueryFn($query)}('english', ?)", [$term]);

            return;
        }

        // SQLite/other: case-insensitive LIKE over the denormalised haystack.
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($term)).'%';
        $query->whereRaw('lower(search_document) like ?', [$like]);
    }

    /**
     * @param  Builder<Job>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFacetFilters(Builder $query, array $filters): void
    {
        // Category: match by slug OR name, plus the cross-cutting "Remote" pseudo
        // category the frontend surfaces alongside real categories.
        if ($categories = $this->list($filters, 'category')) {
            $wantsRemote = (bool) array_filter($categories, fn ($c) => strcasecmp($c, 'remote') === 0);
            $real = array_values(array_filter($categories, fn ($c) => strcasecmp($c, 'remote') !== 0));
            // Old category slugs and labels still filter: they resolve to the
            // fixed category that absorbed them.
            $slugs = array_values(array_unique(array_merge(
                $real,
                array_filter(array_map(fn ($c) => CategoryTaxonomy::resolve((string) $c), $real)),
            )));

            $query->where(function (Builder $w) use ($real, $slugs, $wantsRemote) {
                if ($real) {
                    $w->orWhereHas('category', fn (Builder $c) => $c
                        ->whereIn('slug', $slugs)
                        ->orWhereIn('name', $real));
                }
                if ($wantsRemote) {
                    $w->orWhere('is_remote', true);
                }
            });
        }

        if ($locations = $this->list($filters, 'location')) {
            $query->whereHas('location', fn (Builder $l) => $l
                ->whereIn('slug', $locations)
                ->orWhereIn('name', $locations));
        }

        if ($companies = $this->list($filters, 'company')) {
            $query->whereHas('company', fn (Builder $c) => $c
                ->whereIn('slug', $companies)
                ->orWhereIn('name', $companies));
        }

        if ($types = $this->list($filters, 'type')) {
            $query->whereIn('employment_type', $types);
        }

        if ($levels = $this->list($filters, 'level')) {
            $query->whereIn('experience_level', $levels);
        }

        if ($modes = $this->list($filters, 'mode')) {
            $query->whereIn('work_mode', $modes);
        }

        if (array_key_exists('remote', $filters) && $filters['remote'] !== null) {
            $query->where('is_remote', filter_var($filters['remote'], FILTER_VALIDATE_BOOLEAN));
        }

        if (array_key_exists('featured', $filters) && $filters['featured'] !== null) {
            $query->where('is_featured', filter_var($filters['featured'], FILTER_VALIDATE_BOOLEAN));
        }

        if (($window = $filters['date'] ?? null) && $window !== 'any') {
            $since = match ($window) {
                'past_24h' => Carbon::now()->subDay(),
                'past_week' => Carbon::now()->subWeek(),
                'past_month' => Carbon::now()->subMonth(),
                default => null,
            };

            if ($since) {
                $query->where('published_at', '>=', $since);
            }
        }
    }

    /**
     * Stable pseudo-random order. The same seed always gives the same order, so
     * pagination does not repeat or skip jobs; a new seed reshuffles. Without an
     * explicit seed one is derived from the clock (10-minute buckets) so the
     * server render and the browser agree, and listings still change over time.
     * Plain integer arithmetic keeps it portable across Postgres and SQLite.
     *
     * @param  Builder<Job>  $query
     */
    public static function orderRandomly(Builder|Relation $query, ?int $seed = null): void
    {
        $seed ??= intdiv(time(), 600);

        $query->orderByRaw('(((id + ?) * 2654435761) % 2147483647)', [$seed])
            ->orderBy('id');
    }

    /** Sort closed listings after open ones; must run before any other orderBy. */
    public static function closedLast(Builder|Relation $query): void
    {
        $query->orderByRaw(
            'case when status = ? or (deadline_at is not null and deadline_at < ?) then 1 else 0 end',
            ['expired', now()],
        );
    }

    /**
     * @param  Builder<Job>  $query
     */
    private function applySort(Builder $query, ?string $sort, ?string $term, ?int $seed = null): void
    {
        $sort ??= $term !== null ? 'relevance' : 'newest';

        switch ($sort) {
            case 'random':
                self::orderRandomly($query, $seed);
                break;

            case 'closing_soon':
                // Imminent deadlines first; listings with no deadline sink to the end.
                $query->orderByRaw('deadline_at is null')
                    ->orderBy('deadline_at', 'asc')
                    ->orderByDesc('published_at');
                break;

            case 'salary':
                $query->orderByRaw('salary_max is null')
                    ->orderByDesc('salary_max')
                    ->orderByDesc('published_at');
                break;

            case 'relevance':
                if ($term !== null && $query->getConnection()->getDriverName() === 'pgsql') {
                    $query->orderByRaw(
                        "ts_rank(search_vector, {$this->tsQueryFn($query)}('english', ?)) desc",
                        [$term]
                    )->orderByDesc('is_featured')->orderByDesc('published_at');
                    break;
                }
                // Fallback relevance ≈ featured first, then newest.
                $query->orderByDesc('is_featured')->orderByDesc('published_at');
                break;

            case 'newest':
            default:
                $query->orderByDesc('is_featured')
                    ->orderByDesc('published_at')
                    ->orderByDesc('id');
                break;
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, string>
     */
    private function list(array $filters, string $key): array
    {
        $value = $filters[$key] ?? null;

        if ($value === null || $value === '') {
            return [];
        }

        return array_values(array_filter(
            is_array($value) ? $value : [$value],
            fn ($v) => is_string($v) && $v !== '',
        ));
    }
}
