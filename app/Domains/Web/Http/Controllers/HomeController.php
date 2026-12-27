<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Services\MetaService;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\Seo;
use App\Domains\Web\Support\SiteData;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

class HomeController extends Controller
{
    public const BOARD_SIZE = 12;

    /** Companies shown in the hero slider. */
    public const SPOTLIGHT_SIZE = 12;

    public function __invoke(SiteData $site, MetaService $meta, StructuredData $schema): View
    {
        // One board per hub. The local one shows first; Remote and Cruise Ship
        // are rendered alongside it so their tabs switch without a page load.
        $order = [JobsController::DEFAULT_HUB => 0, 'remote' => 1, 'cruise-ship' => 2];
        $boards = $site->hubs()
            ->sortBy(fn ($hub) => $order[$hub->slug] ?? 9)
            ->values()
            ->map(fn ($hub) => [
                'hub' => $hub,
                'jobs' => Job::query()
                    ->published()
                    ->where('hub_id', $hub->id)
                    ->with(['hub', 'company', 'category', 'tags'])
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->limit(self::BOARD_SIZE)
                    ->get(),
            ]);
        $jobs = $boards->first()['jobs'] ?? collect();

        return view('pages.home', [
            'boards' => $boards,
            'spotlight' => $this->spotlight($site),
            'totalJobs' => (int) $site->hubs()->sum('jobs_count'),
            'seo' => Seo::bundle($meta->home(), [
                $schema->organization(),
                Seo::website(),
                Seo::jobList($jobs, 'Latest jobs'),
            ]),
        ]);
    }

    /**
     * The hero slider: the companies with the most open roles, each with its
     * newest listing. Local employers come first, like the rest of the page;
     * other hubs only fill the row when there are too few of them.
     *
     * @return Collection<int, array{job: Job, open: int}>
     */
    private function spotlight(SiteData $site): Collection
    {
        $local = $site->hubs()->firstWhere('slug', JobsController::DEFAULT_HUB);

        $rows = $this->topCompanies($local?->id);
        if ($local !== null && $rows->count() < 6) {
            $rows = $rows->concat($this->topCompanies(null)->reject(fn (array $row) => $rows->contains('job.company_id', $row['job']->company_id)));
        }

        return $rows->take(self::SPOTLIGHT_SIZE)->values();
    }

    /** @return Collection<int, array{job: Job, open: int}> */
    private function topCompanies(?int $hubId): Collection
    {
        $counts = Job::query()
            ->published()
            ->whereNotNull('company_id')
            ->when($hubId, fn ($q) => $q->where('hub_id', $hubId))
            ->selectRaw('company_id, count(*) as open_roles, max(published_at) as latest_at')
            ->groupBy('company_id')
            ->orderByDesc('open_roles')
            ->orderByDesc('latest_at')
            ->limit(self::SPOTLIGHT_SIZE)
            ->toBase()
            ->pluck('open_roles', 'company_id');

        if ($counts->isEmpty()) {
            return collect();
        }

        // Newest listing per company, kept in the order of the counts above.
        $latest = Job::query()
            ->published()
            ->whereIn('company_id', $counts->keys())
            ->when($hubId, fn ($q) => $q->where('hub_id', $hubId))
            ->with(['company', 'hub'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->unique('company_id')
            ->keyBy('company_id');

        return $counts
            ->map(fn ($open, $companyId) => isset($latest[$companyId]) ? ['job' => $latest[$companyId], 'open' => (int) $open] : null)
            ->filter()
            ->values();
    }
}
