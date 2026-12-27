<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Services\JobQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * The filters worth showing on one company's page: only the hubs, categories,
 * places, job types and work modes that company's listings actually have, and
 * only when there is a real choice to make (two or more options).
 */
final class CompanyJobFacets
{
    /** Group => [jobs column, filter key]. */
    private const GROUPS = [
        'hub' => ['hub_id', 'hub'],
        'category' => ['category_id', 'category'],
        'location' => ['location_id', 'location'],
        'type' => ['employment_type', 'type'],
        'mode' => ['work_mode', 'mode'],
    ];

    private const TITLES = [
        'hub' => 'Where',
        'category' => 'Category',
        'location' => 'Location',
        'type' => 'Job type',
        'mode' => 'Work mode',
    ];

    private const DATES = ['past_24h' => 'Past 24 hours', 'past_week' => 'Past week', 'past_month' => 'Past month'];

    private const HUB_ORDER = ['zimbabwe' => 0, 'remote' => 1, 'cruise-ship' => 2];

    public function __construct(
        private readonly JobQuery $jobQuery,
        private readonly SiteData $site,
    ) {}

    /** The hub picked with ?hub=, when this company has listings in it. */
    public function hub(Company $company, mixed $slug): ?Hub
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }
        $hub = $this->site->hubs()->firstWhere('slug', $slug);

        return $hub !== null && $this->base($company)->where('hub_id', $hub->id)->exists() ? $hub : null;
    }

    /**
     * @param  array<string, mixed>  $filters  validated listing filters
     * @return array{
     *     groups: array<string, array{title: string, options: list<array{value: string, label: string, count: int, selected: bool}>}>,
     *     dates: list<array{value: string, label: string, count: int, selected: bool}>,
     * }
     */
    public function for(Company $company, array $filters, ?Hub $hub): array
    {
        $rows = $this->base($company)->toBase()
            ->get(['hub_id', 'category_id', 'location_id', 'employment_type', 'work_mode']);

        $labels = [
            'hub' => $this->site->hubs()->mapWithKeys(fn ($h) => [$h->id => [$h->slug, $h->name]]),
            'category' => $this->site->categories()->mapWithKeys(fn ($c) => [$c->id => [$c->slug, $c->name]]),
            'location' => Location::query()->whereIn('id', $rows->pluck('location_id')->filter()->unique())
                ->get()->mapWithKeys(fn ($l) => [$l->id => [$l->slug, $l->name]]),
        ];

        $groups = [];
        foreach (self::GROUPS as $group => [$column, $key]) {
            // Everything this company has, in this group.
            $all = $rows->pluck($column)->filter(fn ($v) => $v !== null && $v !== '')->countBy()->all();
            if (count($all) < 2) {
                continue;
            }

            $selected = $group === 'hub' ? array_filter([$hub?->slug]) : (array) ($filters[$key] ?? []);
            $counts = $this->counts($company, $column, Arr::except($filters, [$key]), $group === 'hub' ? null : $hub, $all);

            $options = [];
            foreach (array_keys($all) as $value) {
                [$slug, $label] = isset($labels[$group]) ? ($labels[$group][$value] ?? [null, null]) : [(string) $value, (string) $value];
                if ($slug === null) {
                    continue;
                }
                $count = (int) ($counts[$value] ?? 0);
                $isSelected = in_array($slug, $selected, true);
                // An option that would give nothing with the other filters is left out.
                if ($count > 0 || $isSelected) {
                    $options[] = ['value' => $slug, 'label' => $label, 'count' => $count, 'selected' => $isSelected];
                }
            }

            usort($options, $group === 'hub'
                ? fn ($a, $b) => (self::HUB_ORDER[$a['value']] ?? 9) <=> (self::HUB_ORDER[$b['value']] ?? 9)
                : fn ($a, $b) => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

            if ($options !== []) {
                $groups[$group] = ['title' => self::TITLES[$group], 'options' => $options];
            }
        }

        return ['groups' => $groups, 'dates' => $this->dates($company, $filters, $hub)];
    }

    /** @return Builder<Job> */
    private function base(Company $company)
    {
        return Job::query()->viewable()->where('company_id', $company->id);
    }

    /**
     * Listings per value of one column, with the other filters applied.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<int|string, int>  $all  the unfiltered counts
     * @return array<int|string, int>
     */
    private function counts(Company $company, string $column, array $filters, ?Hub $hub, array $all): array
    {
        if ($filters === [] && $hub === null) {
            return $all;
        }

        return $this->scoped($company, $filters, $hub)
            ->selectRaw("{$column} as value, count(*) as jobs")
            ->groupBy($column)
            ->pluck('jobs', 'value')
            ->all();
    }

    /**
     * "Date posted" windows, kept only when they would narrow the list.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{value: string, label: string, count: int, selected: bool}>
     */
    private function dates(Company $company, array $filters, ?Hub $hub): array
    {
        $published = $this->scoped($company, Arr::except($filters, ['date']), $hub)->pluck('published_at')
            ->filter()->map(fn ($at) => Carbon::parse($at));
        $picked = $filters['date'] ?? null;

        $windows = [];
        foreach (self::DATES as $value => $label) {
            $since = match ($value) {
                'past_24h' => now()->subDay(),
                'past_week' => now()->subWeek(),
                default => now()->subMonth(),
            };
            $count = $published->filter(fn (Carbon $at) => $at->gte($since))->count();
            if (($count > 0 && $count < $published->count()) || $picked === $value) {
                $windows[] = ['value' => $value, 'label' => $label, 'count' => $count, 'selected' => $picked === $value];
            }
        }

        return $windows;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return \Illuminate\Database\Query\Builder
     */
    private function scoped(Company $company, array $filters, ?Hub $hub)
    {
        // The sort is irrelevant to a count, and its bindings would get in the way.
        $query = $this->jobQuery->build(Arr::except($filters, ['sort']))->where('company_id', $company->id);
        if ($hub !== null) {
            $query->where('hub_id', $hub->id);
        }

        return $query->reorder()->toBase();
    }
}
