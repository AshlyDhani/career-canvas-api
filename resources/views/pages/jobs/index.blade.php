@extends('layouts.app')

{{--
    The one job listing. /jobs, /zimbabwe, /remote, /cruise-ship and their
    category and town pages all render this with a filter already applied
    (JobsController::listing); ListingUrl builds every link so each state has a
    single address.
--}}
@php
    $all = \App\Domains\Web\Support\ListingUrl::ALL;
    $selected = fn (string $key) => (array) ($filters[$key] ?? []);
    // Lets partner promotions aimed at a hub or a category show on this listing.
    app(\App\Domains\Admin\Services\Promotions::class)->context(
        $scope === $all ? null : $scope,
        count($selected('category')) === 1 ? (string) array_values($selected('category'))[0] : null,
    );
    // The listing without one filter, or without one value of it: for the chips.
    $without = function (string $key, ?string $value = null) use ($filters, $urls, $scope) {
        $next = $filters;
        if ($value === null || ! is_array($next[$key] ?? null)) {
            unset($next[$key]);
        } else {
            $next[$key] = array_values(array_diff($next[$key], [$value]));
        }

        return $urls->to($scope, $next);
    };
    $clearUrl = $urls->to($scope);
    $active = array_diff_key($filters, ['sort' => 1]);
    $activeCount = collect($active)->sum(fn ($v) => is_array($v) ? count($v) : 1);
    $names = [
        'category' => $categories->pluck('name', 'slug'),
        'location' => $locations->pluck('name', 'slug'),
        'company' => $companies->pluck('name', 'slug'),
    ];
    $dates = ['any' => 'Any time', 'past_24h' => 'Past 24 hours', 'past_week' => 'Past week', 'past_month' => 'Past month'];
    // Newest first, unless there is a search: then the best match leads.
    $sortDefault = empty($filters['q']) ? 'newest' : 'relevance';
    $sorts = array_filter(['relevance' => empty($filters['q']) ? null : 'Best match', 'newest' => 'Most recent', 'closing_soon' => 'Closing soon', 'salary' => 'Highest salary']);
    $select = 'h-10 w-full cursor-pointer rounded-lg border border-border bg-card px-3 text-sm font-medium text-foreground outline-none focus:border-brand';
    $group = 'text-xs font-semibold uppercase tracking-widest text-muted-foreground';
    $chip = 'inline-flex items-center gap-1.5 rounded-full border border-brand/40 bg-brand-soft px-3 py-1 text-xs font-semibold text-brand transition-colors hover:border-brand';
    $pill = 'inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-3.5 py-1.5 text-sm font-medium text-foreground transition-all hover:border-brand/50 hover:bg-brand-soft hover:text-brand';
    // Matching roles in the other hubs, offered when this one comes up empty.
    $elsewhere = $tabCounts === null ? collect() : $site->hubs()
        ->filter(fn ($h) => $h->slug !== $scope && ($tabCounts[$h->id] ?? 0) > 0)
        ->map(fn ($h) => ['name' => $h->name, 'count' => $tabCounts[$h->id], 'url' => $urls->to($h->slug, $tabFilters)])
        ->values();
@endphp

@section('content')
<div class="bg-background">
    <form action="{{ $action }}" method="get" id="job-filters" x-data="{ filtersOpen: false }" x-ref="form">
        @if ($scope === $all)<input type="hidden" name="hub" value="{{ $all }}">@endif

        <x-page-hero :trail="$page['trail']" :heading="$page['heading']" :eyebrow="$page['eyebrow']" :icon="$page['icon']">
            <div role="search" aria-label="Job search"
                 class="mt-8 flex max-w-4xl flex-col gap-2 rounded-2xl border border-white/10 bg-white/[0.05] p-2 shadow-2xl backdrop-blur md:flex-row md:items-stretch">
                <div class="flex flex-1 items-center gap-3 rounded-xl px-4 py-3 transition-colors focus-within:bg-white/[0.06]">
                    <x-icon name="search" class="size-5 shrink-0 text-white/45" />
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" aria-label="Job title, keyword or company" placeholder="Job title, keyword or company"
                           class="w-full bg-transparent text-[15px] font-medium text-white outline-none placeholder:text-white/45">
                </div>
                @if ($locations->isNotEmpty())
                    <div class="hidden w-px self-stretch bg-white/10 md:block" aria-hidden="true"></div>
                    <div class="flex items-center gap-3 rounded-xl px-4 py-3 transition-colors focus-within:bg-white/[0.06] md:w-64">
                        <x-icon name="map-pin" class="size-5 shrink-0 text-white/45" />
                        <select name="location" aria-label="Town or city" class="w-full cursor-pointer bg-transparent text-[15px] font-medium text-white outline-none [&>option]:text-foreground">
                            <option value="">All towns and cities</option>
                            @foreach ($locations as $option)
                                <option value="{{ $option['slug'] }}" @selected(in_array($option['slug'], $selected('location'), true))>{{ $option['name'] }} ({{ $option['count'] }})</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-7 py-3.5 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                    <x-icon name="search" /> Search jobs
                </button>
            </div>

            <div class="mt-5">
                <div class="-mx-6 max-w-[100vw] overflow-x-auto px-6 sm:mx-0 sm:max-w-full sm:px-0">
                    <x-hub-tabs tone="dark" :hubs="$site->hubs()" :active="$scope" :counts="$tabCounts"
                                :allUrl="$urls->to($all, $tabFilters)" :urlFor="fn ($h) => $urls->to($h->slug, $tabFilters)" />
                </div>
            </div>
        </x-page-hero>

        <div class="mx-auto max-w-7xl px-6 pt-8"><x-ad-slot variant="leaderboard" position="jobs_top" /></div>

        <div class="mx-auto max-w-7xl px-6 py-10">
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-12">
                <aside class="min-w-0 lg:col-span-3" aria-label="Job filters">
                    <button type="button" @click="filtersOpen = !filtersOpen" :aria-expanded="filtersOpen" aria-controls="filter-panel"
                            class="flex w-full items-center justify-between rounded-xl border border-border/70 bg-card px-4 py-3 text-sm font-semibold text-foreground lg:hidden">
                        <span class="inline-flex items-center gap-2"><x-icon name="sliders-horizontal" class="size-4 text-brand" /> Filters
                            @if ($activeCount > 0)<span class="rounded-full bg-brand px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $activeCount }}</span>@endif
                        </span>
                        <x-icon name="chevron-down" class="size-4 transition-transform" ::class="filtersOpen && 'rotate-180'" />
                    </button>

                    <div id="filter-panel" class="mt-3 hidden space-y-6 rounded-2xl border border-border/70 bg-card p-6 lg:sticky lg:top-24 lg:mt-0 lg:block" :class="filtersOpen && '!block'">
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-2 text-sm font-semibold text-foreground"><x-icon name="sliders-horizontal" class="size-4 text-brand" /> Filters</span>
                            @if ($activeCount > 0)
                                <a href="{{ $clearUrl }}" class="text-xs font-semibold text-brand underline-offset-4 hover:underline">Clear all</a>
                            @endif
                        </div>

                        @if ($categories->isNotEmpty())
                            <div>
                                <h2 class="{{ $group }}">Category</h2>
                                <select name="category" aria-label="Category" @change="$refs.form.submit()" class="mt-3 {{ $select }}">
                                    <option value="">All categories</option>
                                    @foreach ($categories as $option)
                                        <option value="{{ $option['slug'] }}" @selected(in_array($option['slug'], $selected('category'), true))>{{ $option['name'] }} ({{ $option['count'] }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @if ($companies->count() > 1)
                            <div>
                                <h2 class="{{ $group }}">Company</h2>
                                <select name="company" aria-label="Company" @change="$refs.form.submit()" class="mt-3 {{ $select }}">
                                    <option value="">All companies</option>
                                    @foreach ($companies as $option)
                                        <option value="{{ $option['slug'] }}" @selected(in_array($option['slug'], $selected('company'), true))>{{ $option['name'] }} ({{ $option['count'] }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @foreach ([['type', 'Job type', $types], ['mode', 'Work mode', $modes]] as [$key, $title, $options])
                            <div>
                                <h2 class="{{ $group }}">{{ $title }}</h2>
                                <div class="mt-3 space-y-2">
                                    @foreach ($options as $option)
                                        <label class="flex cursor-pointer items-center gap-2 text-sm text-foreground">
                                            <input type="checkbox" name="{{ $key }}[]" value="{{ $option }}" @checked(in_array($option, $selected($key), true)) @change="$refs.form.submit()" class="size-4 rounded border-border accent-brand">
                                            {{ $option }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        <div>
                            <h2 class="{{ $group }}">Date posted</h2>
                            <div class="mt-3 space-y-2">
                                @foreach ($dates as $value => $label)
                                    <label class="flex cursor-pointer items-center gap-2 text-sm text-foreground">
                                        <input type="radio" name="date" value="{{ $value === 'any' ? '' : $value }}" @checked(($filters['date'] ?? 'any') === $value) @change="$refs.form.submit()" class="size-4 border-border accent-brand">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <noscript><button type="submit" class="w-full rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground">Apply filters</button></noscript>

                        <x-ad-slot variant="sidebar" position="jobs_sidebar" class="!rounded-xl" />
                    </div>
                </aside>

                <div class="min-w-0 lg:col-span-9">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-muted-foreground">
                            @if ($jobs->total() > 0)
                                Showing <span class="font-semibold text-foreground">{{ $jobs->firstItem() }} to {{ $jobs->lastItem() }} of {{ number_format($jobs->total()) }}</span> {{ Str::plural('role', $jobs->total()) }}.
                                @if (($filters['sort'] ?? 'newest') === 'newest' && empty($filters['q'])) Newest first; closed jobs are listed after live ones. @endif
                            @else
                                No roles found.
                            @endif
                        </p>
                        <label class="flex items-center gap-2 text-sm text-muted-foreground">
                            <span class="hidden sm:inline">Sort by</span>
                            <select name="sort" aria-label="Sort jobs" @change="$refs.form.submit()" class="{{ $select }} !w-auto">
                                @foreach ($sorts as $value => $label)
                                    <option value="{{ $value === $sortDefault ? '' : $value }}" @selected(($filters['sort'] ?? $sortDefault) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>

                    @if ($active !== [])
                        <div class="mb-5 flex flex-wrap items-center gap-2" aria-label="Filters in use">
                            @if (! empty($filters['q']))
                                <a href="{{ $without('q') }}" aria-label="Remove the search for {{ $filters['q'] }}" class="{{ $chip }}">"{{ $filters['q'] }}" <x-icon name="x" class="size-3" /></a>
                            @endif
                            @foreach (\App\Domains\Web\Support\ListingFilters::LISTS as $key)
                                @foreach ($selected($key) as $value)
                                    <a href="{{ $without($key, $value) }}" aria-label="Remove the {{ ($names[$key] ?? collect())->get($value, $value) }} filter" class="{{ $chip }}">
                                        {{ ($names[$key] ?? collect())->get($value, $value) }} <x-icon name="x" class="size-3" />
                                    </a>
                                @endforeach
                            @endforeach
                            @if (! empty($filters['date']))
                                <a href="{{ $without('date') }}" aria-label="Remove the date filter" class="{{ $chip }}">{{ $dates[$filters['date']] }} <x-icon name="x" class="size-3" /></a>
                            @endif
                            <a href="{{ $clearUrl }}" class="ml-1 text-xs font-semibold text-muted-foreground underline-offset-4 hover:text-brand hover:underline">Clear all</a>
                        </div>
                    @endif

                    @if ($jobs->isEmpty())
                        <div class="rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center">
                            @if ($active === [])
                                <p class="text-sm font-medium text-foreground">No live roles here right now</p>
                                <p class="mt-1 text-sm text-muted-foreground">Check back soon. New listings are added every day.</p>
                            @else
                                <p class="text-sm font-medium text-foreground">No roles match these filters</p>
                                <p class="mt-1 text-sm text-muted-foreground">Try removing a filter, or pick one of these.</p>
                            @endif

                            @if ($elsewhere->isNotEmpty())
                                <div class="mt-5 flex flex-wrap justify-center gap-2">
                                    @foreach ($elsewhere as $other)
                                        <a href="{{ $other['url'] }}" class="inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground transition-opacity hover:opacity-90">
                                            {{ number_format($other['count']) }} {{ Str::plural('match', $other['count']) }} in {{ $other['name'] }} <x-icon name="arrow-right" class="size-3.5" />
                                        </a>
                                    @endforeach
                                </div>
                            @endif

                            @if ($suggestions)
                                <div class="mt-4 flex flex-wrap justify-center gap-2">
                                    @foreach ($suggestions['categories'] as $s)
                                        <a href="{{ $urls->to($scope, ['category' => [$s['slug']]]) }}" class="rounded-full border border-border bg-surface px-3 py-1.5 text-xs font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">{{ $s['name'] }}</a>
                                    @endforeach
                                    @foreach ($suggestions['locations'] as $s)
                                        <a href="{{ $urls->to($scope, ['location' => [$s['slug']]]) }}" class="rounded-full border border-border bg-surface px-3 py-1.5 text-xs font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">{{ $s['name'] }}</a>
                                    @endforeach
                                </div>
                            @endif

                            @if ($active !== [])
                                <a href="{{ $clearUrl }}" class="mt-5 inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-4 py-2 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand"><x-icon name="x" /> Clear all filters</a>
                            @endif
                        </div>
                    @else
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            @foreach ($jobs as $i => $job)
                                {{-- An ad after every two rows of cards (two cards to a row). --}}
                                @if ($i > 0 && $i % 4 === 0)
                                    <x-ad-slot variant="native" position="jobs_feed" class="sm:col-span-2" />
                                @endif
                                <x-job-card :job="$job" :delay="min($i, 10) * 30" />
                            @endforeach
                        </div>
                        <x-pagination :paginator="$jobs" />
                    @endif
                </div>
            </div>
        </div>
    </form>

    {{-- Plain links to the hub's category and town pages, for people and for crawlers. --}}
    @if ($hub !== null && ($categories->where('count', '>', 0)->isNotEmpty() || $locations->where('count', '>', 0)->isNotEmpty()))
        <section class="border-t border-border/60 bg-surface" aria-labelledby="browse-more-title">
            <div class="mx-auto max-w-7xl px-6 py-10">
                <h2 id="browse-more-title" class="font-display text-xl font-semibold tracking-tight text-foreground">Browse {{ $hub->name }} jobs</h2>
                @if ($categories->where('count', '>', 0)->isNotEmpty())
                    <h3 class="mt-5 {{ $group }}">By category</h3>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($categories->where('count', '>', 0) as $option)
                            <a href="{{ $urls->to($scope, ['category' => [$option['slug']]]) }}" class="{{ $pill }}">{{ $option['name'] }} <span class="font-mono text-[11px] text-muted-foreground">{{ $option['count'] }}</span></a>
                        @endforeach
                    </div>
                @endif
                @if ($locations->where('count', '>', 0)->isNotEmpty())
                    <h3 class="mt-6 {{ $group }}">By town or city</h3>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($locations->where('count', '>', 0) as $option)
                            <a href="{{ $urls->to($scope, ['location' => [$option['slug']]]) }}" class="{{ $pill }}"><x-icon name="map-pin" class="size-3.5 text-muted-foreground" /> {{ $option['name'] }} <span class="font-mono text-[11px] text-muted-foreground">{{ $option['count'] }}</span></a>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- Ad above the footer. --}}
    <div class="mx-auto max-w-7xl px-6 py-10"><x-ad-slot variant="leaderboard" position="jobs_bottom" /></div>
</div>
@endsection
