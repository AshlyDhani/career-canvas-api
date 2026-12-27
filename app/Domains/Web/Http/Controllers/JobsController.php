<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Jobs\Enums\EmploymentType;
use App\Domains\Jobs\Enums\WorkMode;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Services\JobQuery;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Services\MetaService;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Seo\Support\Hub as SeoHub;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\ApplyRoute;
use App\Domains\Web\Support\CategoryStyle;
use App\Domains\Web\Support\ListingFilters;
use App\Domains\Web\Support\ListingUrl;
use App\Domains\Web\Support\Seo;
use App\Domains\Web\Support\SiteData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The job listing and the job page.
 *
 * There is one listing page. /jobs, the hub pages (/zimbabwe, /remote,
 * /cruise-ship) and their category and town pages all render it with a
 * different filter already applied, and ListingUrl gives every state a single
 * address so search engines never see the same list at two URLs.
 */
class JobsController extends Controller
{
    public const PER_PAGE = 20;

    /** The listing shows local jobs unless the visitor picks another hub. */
    public const DEFAULT_HUB = Hubs::ZIMBABWE;

    /** `?hub=all`: every hub together. */
    public const ALL_HUBS = ListingUrl::ALL;

    private const HUB_ICONS = [Hubs::ZIMBABWE => 'flag', Hubs::REMOTE => 'globe', Hubs::CRUISE_SHIP => 'ship'];

    public function __construct(
        private readonly JobQuery $jobQuery,
        private readonly SiteData $site,
        private readonly MetaService $meta,
        private readonly StructuredData $schema,
    ) {}

    /** /jobs: the local listing, the same page as /zimbabwe. */
    public function index(Request $request): View|RedirectResponse
    {
        return $this->listing($request, self::DEFAULT_HUB, implicit: true);
    }

    /** /{hub} */
    public function hub(Request $request, string $hub): View|RedirectResponse
    {
        return $this->listing($request, $hub);
    }

    /** /{hub}/category/{category} */
    public function category(Request $request, string $hub, Category $category): View|RedirectResponse
    {
        return $this->listing($request, $hub, category: $category);
    }

    /** /{hub}/location/{location} */
    public function location(Request $request, string $hub, Location $location): View|RedirectResponse
    {
        return $this->listing($request, $hub, location: $location);
    }

    /** /jobs/category/{category}: the old site-wide category page, now the local one. */
    public function legacyCategory(Request $request, string $category): RedirectResponse
    {
        $slug = Category::query()->where('slug', $category)->exists() ? $category : CategoryTaxonomy::resolve($category);
        abort_if($slug === null, 404);

        return $this->moved('/'.self::DEFAULT_HUB.'/category/'.$slug, $request);
    }

    /** /jobs/location/{location}: sent to the hub the town's jobs are in. */
    public function legacyLocation(Request $request, string $location): RedirectResponse
    {
        $place = Location::query()->where('slug', $location)->firstOrFail();
        $hubId = Job::query()->viewable()->where('location_id', $place->id)->toBase()
            ->selectRaw('hub_id, count(*) as live')->groupBy('hub_id')->orderByDesc('live')->value('hub_id');
        $hub = $this->site->hubs()->firstWhere('id', $hubId)?->slug ?? self::DEFAULT_HUB;

        return $this->moved("/{$hub}/location/{$place->slug}", $request);
    }

    private function moved(string $path, Request $request): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect($path.($query ? '?'.$query : ''), 301);
    }

    private function listing(Request $request, string $scope, ?Category $category = null, ?Location $location = null, bool $implicit = false): View|RedirectResponse
    {
        $filters = ListingFilters::from($request, $this->site);
        if ($category !== null) {
            $filters['category'] = array_values(array_unique([$category->slug, ...($filters['category'] ?? [])]));
        }
        if ($location !== null) {
            $filters['location'] = array_values(array_unique([$location->slug, ...($filters['location'] ?? [])]));
        }

        // ?hub= moves the listing to that hub's own address.
        $picked = $request->query('hub');
        $picked = is_string($picked) && ($picked === self::ALL_HUBS || Hubs::exists($picked)) ? $picked : null;
        if ($picked !== null) {
            $scope = $picked;
            $implicit = false;
        }

        $urls = new ListingUrl(
            $this->site->categories()->pluck('slug')->all(),
            array_values(array_unique([...$this->site->locations()->pluck('slug')->all(), ...array_filter([$location?->slug])])),
        );

        // One address per listing: anything that arrives in another shape
        // (?hub=remote, ?category=technology, an old link) is sent to it.
        $path = $urls->path($scope, $filters);
        $staysOnJobs = $implicit && $path === '/'.self::DEFAULT_HUB;
        $strayHubParam = $picked !== null && $scope !== self::ALL_HUBS;
        if ((! $staysOnJobs && $path !== '/'.ltrim($request->path(), '/')) || $strayHubParam) {
            return redirect($urls->to($scope, $filters, max(1, (int) $request->query('page', 1))), 301);
        }

        $seoHub = Hubs::find($scope);
        // A hub that is configured but was never ingested into has no row, and no jobs.
        $hub = $seoHub === null ? null : ($this->site->hubs()->firstWhere('slug', $scope) ?? new Hub(['slug' => $scope, 'name' => $seoHub->name]));

        $query = $this->jobQuery->build($filters);
        if ($hub !== null) {
            $query->where('hub_id', $hub->id ?? 0);
        }
        $jobs = $query->paginate(self::PER_PAGE)->withPath($path)->appends($urls->query($scope, $filters));

        $page = $this->describe($scope, $seoHub, $hub, $category, $location, $jobs->total());
        $rest = $urls->rest($scope, $filters);

        return view('pages.jobs.index', [
            'jobs' => $jobs,
            'filters' => $filters,
            'scope' => $scope,
            'hub' => $hub,
            'urls' => $urls,
            'page' => $page,
            // Where the filter form posts: the hub being viewed (or /jobs itself).
            'action' => $implicit ? '/jobs' : $urls->path($scope),
            'tabFilters' => $tabFilters = array_diff_key($filters, ['location' => 1]),
            'tabCounts' => $this->tabCounts($tabFilters),
            'categories' => $this->options($this->site->categories(), 'category_id', $hub, $filters['category'] ?? []),
            'locations' => $this->options($this->site->locations(), 'location_id', $hub, $filters['location'] ?? [], $location),
            'companies' => $this->options($this->site->companies(), 'company_id', $hub, $filters['company'] ?? [])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'suggestions' => $jobs->total() === 0 ? $this->jobQuery->suggestions($this->jobQuery->baseScope($hub?->id)) : null,
            'types' => array_map(fn (EmploymentType $t) => $t->value, EmploymentType::cases()),
            'modes' => array_map(fn (WorkMode $m) => $m->value, WorkMode::cases()),
            'seo' => Seo::bundle($this->listingMeta($page['meta'], $jobs, $scope !== self::ALL_HUBS && $rest === []), [
                $this->schema->breadcrumbList(collect($page['trail'])->map(fn (string $url) => $url === '/' ? SiteUrl::home() : SiteUrl::to($url))->all()),
                Seo::jobList($jobs, $page['heading']),
            ]),
        ]);
    }

    /**
     * Only a hub page and its single-category and single-town pages belong in
     * the index. Searches and filter combinations are endless: they are marked
     * noindex and carry no canonical, so the two signals never disagree.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function listingMeta(array $meta, LengthAwarePaginator $jobs, bool $clean): array
    {
        if (! $clean) {
            $meta['robots'] = Seo::NOINDEX;
            $meta['canonical'] = null;

            return $meta;
        }

        // A page with nothing on it is thin content: keep it out of the index
        // until it has listings again.
        if ($jobs->isEmpty()) {
            $meta['robots'] = Seo::NOINDEX;
        }

        if (($number = $jobs->currentPage()) > 1) {
            $meta['canonical'] .= '?page='.$number;
            $meta['title'] = Str::replaceLast(' | ', " - Page {$number} | ", $meta['title']);
            $meta['open_graph']['og:url'] = $meta['canonical'];
            $meta['open_graph']['og:title'] = $meta['title'];
            $meta['twitter']['twitter:title'] = $meta['title'];
        }

        return $meta;
    }

    /**
     * Heading, intro, breadcrumbs and head metadata of a listing.
     *
     * @return array{heading: string, eyebrow: string, intro: string, icon: string, trail: array<string, string>, meta: array<string, mixed>}
     */
    private function describe(string $scope, ?SeoHub $seoHub, ?Hub $hub, ?Category $category, ?Location $location, int $total): array
    {
        if ($seoHub === null) {
            return [
                'heading' => 'All jobs',
                'eyebrow' => 'Every hub',
                'intro' => 'Vacancies in Zimbabwe, remote roles open to Zimbabweans and cruise-ship contracts, in one list.',
                'icon' => 'layout-grid',
                'trail' => ['Home' => '/', 'All jobs' => '/jobs?hub='.self::ALL_HUBS],
                'meta' => $this->meta->jobsIndex(),
            ];
        }

        $trail = ['Home' => '/', "{$seoHub->name} jobs" => '/'.$scope];
        $tail = match ($scope) {
            Hubs::REMOTE => 'Work-from-anywhere roles open to people based in Zimbabwe, newest first.',
            Hubs::CRUISE_SHIP => 'Contracts with cruise lines that accept Zimbabwean applicants, newest first.',
            default => 'Vacancies across Zimbabwe, newest first.',
        };

        if ($category !== null) {
            return [
                'heading' => $seoHub->jobsOf($category->name),
                'eyebrow' => "{$seoHub->name} · Category",
                'intro' => trim(($category->blurb ? rtrim($category->blurb, '.').'. ' : '').$tail),
                'icon' => CategoryStyle::for($category->slug)['icon'],
                'trail' => $trail + [$category->name => "/{$scope}/category/{$category->slug}"],
                'meta' => $this->meta->category($seoHub, new SeoFacet($category->slug, $category->name, $total)),
            ];
        }

        if ($location !== null) {
            return [
                'heading' => $seoHub->jobsIn($location->name),
                'eyebrow' => "{$seoHub->name} · Town or city",
                'intro' => "Every vacancy in {$location->name}, across all categories, newest first.",
                'icon' => 'map-pin',
                'trail' => $trail + [$location->name => "/{$scope}/location/{$location->slug}"],
                'meta' => $this->meta->location($seoHub, new SeoFacet($location->slug, $location->name, $total)),
            ];
        }

        return [
            'heading' => $seoHub->title,
            'eyebrow' => match ($scope) {
                Hubs::REMOTE => 'Work from anywhere',
                Hubs::CRUISE_SHIP => 'Work on a cruise ship',
                default => 'Local jobs',
            },
            // A one-line stored description says less than the written one.
            'intro' => mb_strlen((string) $hub?->description) >= 60 ? $hub->description : $seoHub->description,
            'icon' => self::HUB_ICONS[$scope] ?? 'briefcase',
            'trail' => $trail,
            'meta' => $this->meta->hub($seoHub),
        ];
    }

    /**
     * Matching jobs per hub for the filters in force, so each hub tab says what
     * is behind it. Null when nothing is filtered: the tabs then show each
     * hub's live total.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, int>|null
     */
    private function tabCounts(array $filters): ?array
    {
        if (array_diff_key($filters, ['sort' => 1]) === []) {
            return null;
        }

        return $this->jobQuery->build($filters)->reorder()->toBase()
            ->selectRaw('hub_id, count(*) as matches')
            ->groupBy('hub_id')
            ->pluck('matches', 'hub_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * Filter options that have live jobs in the hub being viewed (every hub
     * when none is), plus whatever is already selected.
     *
     * @param  Collection<int, mixed>  $items
     * @param  list<string>  $selected
     * @return Collection<int, array{slug: string, name: string, count: int}>
     */
    private function options(Collection $items, string $column, ?Hub $hub, array $selected, ?Location $extra = null): Collection
    {
        $counts = $hub === null ? null : ($this->site->hubCounts($column)[$hub->id ?? 0] ?? []);

        $options = $items
            ->map(fn ($item) => [
                'slug' => $item->slug,
                'name' => $item->name,
                'count' => $counts === null ? (int) $item->jobs_count : ($counts[$item->id] ?? 0),
            ])
            ->filter(fn (array $option) => $option['count'] > 0 || in_array($option['slug'], $selected, true))
            ->values();

        if ($extra !== null && ! $options->contains('slug', $extra->slug)) {
            $options->push(['slug' => $extra->slug, 'name' => $extra->name, 'count' => 0]);
        }

        return $options->toBase();
    }

    public function show(string $slug, JobDataSource $source, MetaService $meta, StructuredData $schema): View
    {
        $job = Job::query()
            ->viewable()
            ->with(['hub', 'company', 'category', 'location', 'tags', 'eligibilityLabels'])
            ->where('slug', $slug)
            ->firstOrFail();

        $related = Job::query()
            ->published()
            ->with(['hub', 'company', 'category', 'tags'])
            ->whereKeyNot($job->id)
            ->where('hub_id', $job->hub_id)
            ->when($job->category_id !== null, fn ($q) => $q->where('category_id', $job->category_id))
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();

        if ($related->count() < 3) {
            $related = $related->concat(
                Job::query()
                    ->published()
                    ->with(['hub', 'company', 'category', 'tags'])
                    ->whereKeyNot($job->id)
                    ->whereNotIn('id', $related->modelKeys())
                    ->where('hub_id', $job->hub_id)
                    ->orderByDesc('published_at')
                    ->limit(3 - $related->count())
                    ->get()
            );
        }

        return view('pages.jobs.show', [
            'job' => $job,
            'related' => $related,
            'apply' => ApplyRoute::for($job),
            'questions' => $job->job_post_id === null ? [] : $job->jobPost?->screeningQuestions
                ->map(fn ($question) => [
                    'id' => $question->id,
                    'question' => $question->question,
                    'type' => $question->type,
                    'options' => $question->options ?? [],
                    'is_required' => (bool) $question->is_required,
                ])->values()->all() ?? [],
            'seo' => $this->jobSeo($job, $source, $meta, $schema),
        ]);
    }

    /** @return array{meta: array<string, mixed>, json_ld: list<array<string, mixed>>} */
    private function jobSeo(Job $job, JobDataSource $source, MetaService $meta, StructuredData $schema): array
    {
        $trail = ['Home' => SiteUrl::home()];
        if (($hub = Hubs::find($job->hub?->slug)) !== null) {
            $trail["{$hub->name} jobs"] = SiteUrl::hub($hub->slug);
            if ($job->category !== null) {
                $trail[$job->category->name] = SiteUrl::category($hub->slug, $job->category->slug);
            }
        }
        $trail[$job->title] = SiteUrl::job($job->slug);

        $seoJob = $source->find($job->slug);

        if ($seoJob === null) {
            return Seo::page($job->title, str($job->description)->stripTags()->squish()->limit(200)->value(), '/jobs/'.$job->slug, [$schema->breadcrumbList($trail)], type: 'article');
        }

        return Seo::bundle($meta->job($seoJob), [
            // A closed vacancy keeps its page but must not claim to be an open
            // posting (Google's job posting policy).
            ! $job->isClosed() && $schema->canEmitJobPosting($seoJob) ? $schema->jobPosting($seoJob) : null,
            $schema->breadcrumbList($trail),
        ]);
    }
}
