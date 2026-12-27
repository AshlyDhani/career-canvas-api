<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * The employer directory (/companies) and its filters. Company rows rarely say
 * where a company hires or in which field, so every filter is worked out from
 * the company's live listings: one grouped query, then plain arithmetic.
 */
final class CompanyDirectory
{
    public const PER_PAGE = 27;

    /** "At least this many open roles". */
    public const MINIMUMS = [2, 5, 10];

    public const SORTS = ['roles' => 'Most open roles', 'name' => 'Name (A to Z)', 'recent' => 'Recently posted'];

    private const HUB_ORDER = ['zimbabwe' => 0, 'remote' => 1, 'cruise-ship' => 2];

    public function __construct(private readonly SiteData $site) {}

    /**
     * @return array{
     *     companies: LengthAwarePaginator,
     *     filters: array<string, mixed>,
     *     options: array<string, list<array{value: string, label: string, count: int}>>,
     *     labels: array<string, string>,
     *     total: int,
     * }
     */
    public function page(Request $request): array
    {
        // One row per company, hub, category and location that has live listings.
        $rows = Job::query()->published()->whereNotNull('company_id')->toBase()
            ->selectRaw('company_id, hub_id, category_id, location_id, count(*) as jobs, max(published_at) as latest')
            ->groupBy('company_id', 'hub_id', 'category_id', 'location_id')
            ->get();

        $companies = Company::query()->whereIn('id', $rows->pluck('company_id')->unique())->get()->keyBy('id');
        $hubs = $this->site->hubs()->keyBy('id');
        $categories = $this->site->categories()->keyBy('id');
        $locations = $this->site->locations()->keyBy('id');

        $text = fn (string $key): string => is_string($v = $request->query($key)) ? trim($v) : '';
        $q = mb_substr($text('q'), 0, 100);
        $hub = $hubs->firstWhere('slug', $text('hub'));
        $category = $categories->firstWhere('slug', $text('category'));
        $location = $locations->firstWhere('slug', $text('location'));
        $min = in_array((int) $text('min'), self::MINIMUMS, true) ? (int) $text('min') : null;
        $sort = isset(self::SORTS[$text('sort')]) ? $text('sort') : 'roles';

        // Companies whose name matches the search; null when there is no search.
        $named = $q === '' ? null : $companies
            ->filter(fn (Company $c) => str_contains(mb_strtolower($c->name), mb_strtolower($q)))
            ->keys()->flip();

        $match = fn (object $row, array $skip = []) => ($named === null || $named->has($row->company_id))
            && ($hub === null || in_array('hub', $skip, true) || (int) $row->hub_id === $hub->id)
            && ($category === null || in_array('category', $skip, true) || (int) $row->category_id === $category->id)
            && ($location === null || in_array('location', $skip, true) || (int) $row->location_id === $location->id);

        $open = [];      // every live listing of the company
        $matching = [];  // the ones that fit the filters
        $latest = [];
        $fields = [];
        $places = [];
        foreach ($rows as $row) {
            $id = (int) $row->company_id;
            $open[$id] = ($open[$id] ?? 0) + (int) $row->jobs;
            if ($row->category_id !== null) {
                $fields[$id][$row->category_id] = ($fields[$id][$row->category_id] ?? 0) + (int) $row->jobs;
            }
            if ($row->hub_id !== null) {
                $places[$id][$row->hub_id] = true;
            }
            if ($match($row)) {
                $matching[$id] = ($matching[$id] ?? 0) + (int) $row->jobs;
                $latest[$id] = max($latest[$id] ?? '', (string) $row->latest);
            }
        }

        $found = collect($matching)
            ->filter(fn (int $count) => $min === null || $count >= $min)
            ->map(function (int $count, int $id) use ($companies, $open, $latest, $fields, $places, $categories, $hubs) {
                $ranked = $fields[$id] ?? [];
                arsort($ranked);

                return (object) [
                    'company' => $companies[$id],
                    'open' => $open[$id],
                    'matching' => $count,
                    'latest' => $latest[$id],
                    'fields' => collect(array_keys($ranked))->take(2)
                        ->map(fn ($categoryId) => $categories->get($categoryId)?->name)->filter()->values()->all(),
                    'hubs' => collect(array_keys($places[$id] ?? []))
                        ->map(fn ($hubId) => $hubs->get($hubId))->filter()
                        ->sortBy(fn ($h) => self::HUB_ORDER[$h->slug] ?? 9)->values()->all(),
                ];
            });

        $byName = fn (object $entry) => mb_strtolower($entry->company->name);
        $found = (match ($sort) {
            'name' => $found->sortBy($byName),
            'recent' => $found->sortBy([fn ($a, $b) => $b->latest <=> $a->latest, fn ($a, $b) => $byName($a) <=> $byName($b)]),
            default => $found->sortBy([
                fn ($a, $b) => $b->company->is_featured <=> $a->company->is_featured,
                fn ($a, $b) => $b->matching <=> $a->matching,
                fn ($a, $b) => $byName($a) <=> $byName($b),
            ]),
        })->values();

        $page = max(1, (int) $request->query('page', 1));
        $paginator = new LengthAwarePaginator(
            $found->forPage($page, self::PER_PAGE)->values(),
            $found->count(),
            self::PER_PAGE,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );

        $filters = array_filter([
            'q' => $q,
            'hub' => $hub?->slug,
            'category' => $category?->slug,
            'location' => $location?->slug,
            'min' => $min,
            'sort' => $sort === 'roles' ? null : $sort,
        ], fn ($v) => $v !== null && $v !== '');
        $paginator->appends($filters);

        // How many companies each option would give, with the other filters kept.
        $counts = function (string $group, string $column) use ($rows, $match): array {
            $seen = [];
            foreach ($rows as $row) {
                if ($row->{$column} !== null && $match($row, [$group])) {
                    $seen[$row->{$column}][$row->company_id] = true;
                }
            }

            return array_map('count', $seen);
        };
        $options = function (string $group, string $column, Collection $models, ?object $picked) use ($counts): array {
            $found = $counts($group, $column);
            if ($picked !== null) {
                $found += [$picked->id => 0];
            }

            return $models->only(array_keys($found))
                ->map(fn ($model) => ['value' => $model->slug, 'label' => $model->name, 'count' => $found[$model->id]])
                ->values()->all();
        };

        return [
            'companies' => $paginator,
            'filters' => $filters,
            'options' => [
                'hub' => $options('hub', 'hub_id', $hubs->sortBy(fn ($h) => self::HUB_ORDER[$h->slug] ?? 9), $hub),
                'category' => $options('category', 'category_id', $categories->sortBy('name'), $category),
                'location' => $options('location', 'location_id', $locations->sortBy('name'), $location),
            ],
            'labels' => array_filter([
                'hub' => $hub?->name,
                'category' => $category?->name,
                'location' => $location?->name,
            ]),
            'total' => $companies->count(),
        ];
    }
}
