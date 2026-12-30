<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Seo\Support\Hubs;
use Illuminate\Database\Eloquent\Collection;

/**
 * Facets shared by several public pages and the site chrome (hubs, categories,
 * locations, employers), each with its count of live listings. Memoised per
 * request so the layout and the page body never repeat a query.
 */
final class SiteData
{
    /** @var array<string, mixed> */
    private array $memo = [];

    /** @return Collection<int, Hub> */
    public function hubs(): Collection
    {
        return $this->memo['hubs'] ??= Hub::query()
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->orderBy('position')
            ->orderBy('name')
            ->get();
    }

    /**
     * Every category, in its fixed order, with live counts. Only the fixed
     * list: a row outside it (left by an old copy of the code, say) is never
     * shown or offered as a choice, and is cleared away on the schedule
     * (CategoryAssigner::retireLegacy).
     *
     * @return Collection<int, Category>
     */
    public function categories(): Collection
    {
        return $this->memo['categories'] ??= Category::query()
            ->whereIn('slug', CategoryTaxonomy::slugs())
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->orderBy('position')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Category> */
    public function activeCategories(): Collection
    {
        return $this->categories()->where('jobs_count', '>', 0)->values();
    }

    /**
     * Locations that currently have live listings, busiest first.
     *
     * @return Collection<int, Location>
     */
    public function locations(): Collection
    {
        return $this->memo['locations'] ??= Location::query()
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->whereHas('jobs', fn ($q) => $q->published())
            ->orderByDesc('jobs_count')
            ->orderBy('name')
            ->get();
    }

    /**
     * Employers with live listings: featured first, then by open roles.
     *
     * @return Collection<int, Company>
     */
    public function companies(): Collection
    {
        return $this->memo['companies'] ??= Company::query()
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->whereHas('jobs', fn ($q) => $q->published())
            ->orderByDesc('is_featured')
            ->orderByDesc('jobs_count')
            ->orderBy('name')
            ->get();
    }

    /**
     * Live listings per hub for one facet column, so a listing only offers the
     * filters that have jobs in the hub being viewed.
     *
     * @param  'category_id'|'location_id'|'company_id'  $column
     * @return array<int, array<int, int>> hub id => [facet id => live jobs]
     */
    public function hubCounts(string $column): array
    {
        if (! in_array($column, ['category_id', 'location_id', 'company_id'], true)) {
            return [];
        }

        return $this->memo['hub:'.$column] ??= Job::query()
            ->published()
            ->whereNotNull($column)
            ->toBase()
            ->selectRaw("hub_id, {$column} as facet_id, count(*) as live")
            ->groupBy('hub_id', $column)
            ->get()
            ->reduce(function (array $counts, object $row) {
                $counts[(int) $row->hub_id][(int) $row->facet_id] = (int) $row->live;

                return $counts;
            }, []);
    }

    /**
     * The page to link a category to: the local one, or the busiest hub's when
     * the category has no local jobs (a field that only hires remotely, say).
     */
    public function categoryUrl(Category $category): string
    {
        return '/'.$this->busiestHub('category_id', (int) $category->id).'/category/'.$category->slug;
    }

    /** The page to link a town to, in the hub its jobs are in. */
    public function locationUrl(Location $location): string
    {
        return '/'.$this->busiestHub('location_id', (int) $location->id).'/location/'.$location->slug;
    }

    private function busiestHub(string $column, int $id): string
    {
        $slugs = $this->hubs()->pluck('slug', 'id');
        $best = Hubs::ZIMBABWE;
        $most = 0;

        foreach ($this->hubCounts($column) as $hubId => $counts) {
            $live = $counts[$id] ?? 0;
            $slug = $slugs[$hubId] ?? null;

            if ($slug === Hubs::ZIMBABWE && $live > 0) {
                return $slug;
            }
            if ($slug !== null && $live > $most) {
                [$best, $most] = [$slug, $live];
            }
        }

        return $best;
    }
}
