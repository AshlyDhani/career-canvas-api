@extends('layouts.app')

@php
    $categories = $site->activeCategories();
    $locations = $site->locations();
    $employers = $site->companies()->take(12);
    // Logos for the faint tiles behind the hero: the client logos kept in public/images/hero-logos, taken in turn
    // with the logos of the busiest employers on the site. There are more logos than tiles: the tiles keep
    // swapping, and whichever logos are not showing wait their turn.
    $clientLogos = ['british council' => 'british-council', 'econet' => 'econet', 'huawei' => 'huawei', 'fnb' => 'fnb', 'tata motors' => 'tata-motors', 'children international' => 'children-international', 'meru' => 'meru', 'swedish embassy' => 'swedish-embassy', 'irvine' => 'irvines', 'proton' => 'proton', 'le menn' => 'le-menn'];
    // An employer already among the client logos is left out, so no brand is in the rotation twice.
    $employerLogos = $site->companies()
        ->filter(fn ($company) => preg_match('#^https://#i', (string) $company->logo_url) && ! Str::contains(Str::lower($company->name), array_keys($clientLogos)))
        ->pluck('logo_url')->unique()->take(15)->values();
    $clientLogos = collect($clientLogos)->values()->map(fn ($file) => "/images/hero-logos/{$file}.webp");
    $heroLogos = collect(range(0, max($clientLogos->count(), $employerLogos->count()) - 1))
        ->flatMap(fn ($i) => [$clientLogos->get($i), $employerLogos->get($i)])->filter()->values();
    // [side offset, top, height in px, tilt in degrees, extra classes]. Kept to the edges so nothing sits behind
    // the search box; the pair level with it only shows on wide screens.
    $logoSpots = [
        ['left: 3.5%', '11%', 68, -9], ['right: 4%', '9%', 62, 8],
        ['left: 13%', '27%', 48, 7], ['right: 10.5%', '25%', 74, -6],
        ['left: 4%', '47%', 58, 5, 'hidden xl:block'], ['right: 4.5%', '46%', 50, -11, 'hidden xl:block'],
        ['left: 17%', '6%', 42, 12], ['right: 18%', '5%', 44, 4],
        ['left: 1.5%', '70%', 46, -5], ['right: 2%', '69%', 56, 9],
    ];
    $tints = ['from-sky-500/25 to-blue-600/15', 'from-amber-500/25 to-orange-600/15', 'from-rose-500/25 to-red-600/15', 'from-emerald-500/25 to-green-600/15', 'from-indigo-500/25 to-violet-600/15', 'from-cyan-500/25 to-teal-600/15'];
@endphp

@section('content')
{{-- Hero --}}
<section class="relative overflow-hidden bg-ink text-white">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_100%_80%_at_50%_-10%,#12305c_0%,transparent_60%)]"></div>
        <div class="absolute inset-0 opacity-40"
             style="background-image: linear-gradient(to right, rgba(120,170,255,0.10) 1px, transparent 1px), linear-gradient(to bottom, rgba(120,170,255,0.10) 1px, transparent 1px); background-size: 58px 58px; mask-image: radial-gradient(ellipse 85% 70% at 50% 0%, #000 30%, transparent 100%); -webkit-mask-image: radial-gradient(ellipse 85% 70% at 50% 0%, #000 30%, transparent 100%)"></div>
        <div class="absolute -right-24 top-1/2 size-[620px] -translate-y-1/2 rounded-full bg-[#2b7fff]/25 blur-[90px]"></div>
        <div class="absolute -left-40 top-10 size-[520px] rounded-full bg-[#3b5bff]/15 blur-[110px]"></div>
        <div class="absolute -bottom-40 left-1/3 size-[460px] rounded-full bg-lime/10 blur-[120px]"></div>

        {{-- Faint logo tiles floating down both sides: client logos and employers' own logos. Every few seconds
             one tile swaps its logo for the next one waiting (heroLogos in app.js). Decoration only, and not
             loaded on small screens. --}}
        <div class="absolute inset-0 hidden lg:block" x-data="heroLogos(@js($heroLogos))">
            @foreach ($logoSpots as $i => $spot)
                @php $width = (int) round($spot[2] * 1.5); @endphp
                <div class="animate-hero-float absolute opacity-[0.16] {{ $spot[4] ?? '' }}"
                     style="{{ $spot[0] }}; top: {{ $spot[1] }}; animation-delay: -{{ $i * 1.3 }}s; animation-duration: {{ 7 + ($i % 4) }}s">
                    <div data-hero-tile class="relative overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-white/40 grayscale"
                         style="width: {{ $width }}px; height: {{ $spot[2] }}px; transform: rotate({{ $spot[3] }}deg)">
                        <img src="{{ $heroLogos[$i] }}" alt="" width="{{ $width }}" height="{{ $spot[2] }}" loading="lazy" decoding="async" fetchpriority="low"
                             referrerpolicy="no-referrer" class="hero-logo">
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="relative mx-auto max-w-5xl px-6 pb-12 pt-16 text-center lg:pt-20">
        <h1 class="animate-fade-up font-display text-4xl font-semibold leading-[1.05] tracking-tight text-white sm:text-5xl md:text-6xl">Find Jobs in Zimbabwe</h1>
        <p class="animate-fade-up stagger-1 mx-auto mt-5 text-lg text-white/60">
            Search {{ $totalJobs > 0 ? number_format($totalJobs).' live' : 'the latest' }} vacancies across Zimbabwe, remote and on cruise ships.
        </p>

        <form action="/jobs" method="get" role="search" aria-label="Job search"
              class="animate-fade-up stagger-2 mx-auto mt-10 flex w-full flex-col gap-2 rounded-2xl border border-white/10 bg-white/[0.04] p-2 text-left shadow-2xl backdrop-blur md:flex-row md:items-stretch">
            <div class="flex flex-1 items-center gap-3 rounded-xl px-4 py-3 transition-colors focus-within:bg-white/[0.06]">
                <x-icon name="search" class="size-5 shrink-0 text-white/45" />
                <label for="q" class="sr-only">Job title, keywords or company</label>
                <input id="q" name="q" type="search" placeholder="Job title, keywords or company"
                       class="w-full bg-transparent text-[15px] font-medium text-white outline-none placeholder:text-white/45">
            </div>
            <div class="hidden w-px self-stretch bg-white/10 md:block" aria-hidden="true"></div>
            <div class="flex flex-1 items-center gap-3 rounded-xl px-4 py-3 transition-colors focus-within:bg-white/[0.06]">
                <x-icon name="map-pin" class="size-5 shrink-0 text-white/45" />
                <label for="where" class="sr-only">City or remote</label>
                <input id="where" name="where" type="text" list="city-list" placeholder="City or remote"
                       class="w-full bg-transparent text-[15px] font-medium text-white outline-none placeholder:text-white/45">
                <datalist id="city-list">
                    @foreach ($locations as $location)<option value="{{ $location->name }}"></option>@endforeach
                    <option value="Remote"></option>
                </datalist>
            </div>
            <div class="hidden w-px self-stretch bg-white/10 md:block" aria-hidden="true"></div>
            <div class="flex items-center gap-3 rounded-xl px-4 py-3 transition-colors focus-within:bg-white/[0.06] md:w-56">
                <x-icon name="briefcase" class="size-5 shrink-0 text-white/45" />
                <label for="hero-category" class="sr-only">Category</label>
                <select id="hero-category" name="category" class="w-full cursor-pointer bg-transparent text-[15px] font-medium text-white outline-none [&>option]:text-foreground">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)<option value="{{ $category->slug }}">{{ $category->name }}</option>@endforeach
                </select>
            </div>
            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-8 py-4 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">Search Jobs</button>
        </form>

        @if ($categories->isNotEmpty())
            <div class="animate-fade-up stagger-3 mt-6 flex flex-wrap items-center justify-center gap-2 text-sm">
                <span class="text-white/45">Popular:</span>
                @foreach ($categories->sortByDesc('jobs_count')->take(6) as $category)
                    <a href="{{ $site->categoryUrl($category) }}" class="rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 font-medium text-white/75 transition-colors hover:border-lime/40 hover:text-lime">{{ $category->name }}</a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Latest from top companies: a slim ticker, one small pill per employer. --}}
    @if ($spotlight->count() >= 3)
        <div class="animate-fade-up stagger-4 relative pb-12" aria-labelledby="spotlight-title">
            <h2 id="spotlight-title" class="flex items-center justify-center gap-2.5 text-[11px] font-semibold uppercase tracking-[0.2em] text-white/45">
                <span class="relative flex size-1.5" aria-hidden="true">
                    <span class="absolute inline-flex size-full animate-ping rounded-full bg-lime opacity-60"></span>
                    <span class="relative inline-flex size-1.5 rounded-full bg-lime"></span>
                </span>
                Latest from top companies
            </h2>

            {{-- The list is printed twice so the loop has no seam; the copy is hidden from assistive tech and the keyboard. --}}
            <div class="hero-ticker mx-auto mt-4 max-w-7xl overflow-hidden"
                 style="mask-image: linear-gradient(to right, transparent, #000 8%, #000 92%, transparent); -webkit-mask-image: linear-gradient(to right, transparent, #000 8%, #000 92%, transparent)">
                <div class="animate-ticker flex w-max hover:[animation-play-state:paused] focus-within:[animation-play-state:paused]" style="--marquee-duration: {{ max(30, $spotlight->count() * 5) }}s">
                    @foreach ([false, true] as $copy)
                        <ul class="flex shrink-0 gap-3 pr-3" @if ($copy) aria-hidden="true" @endif>
                            @foreach ($spotlight as $item)
                                @php $pick = $item['job']; @endphp
                                <li>
                                    <a href="{{ route('jobs.show', $pick->slug) }}" @if ($copy) tabindex="-1" @endif
                                       class="group flex w-56 items-center gap-2.5 rounded-full border border-white/10 bg-white/[0.05] py-1.5 pl-1.5 pr-4 text-left backdrop-blur transition-colors hover:border-lime/40 hover:bg-white/[0.09]">
                                        <x-company-logo :company="$pick->company" class="size-8 rounded-full" textClass="text-[10px]" />
                                        <span class="min-w-0">
                                            <span class="block truncate text-[13px] font-semibold leading-tight text-white transition-colors group-hover:text-lime">{{ $pick->title }}</span>
                                            <span class="block truncate text-[11px] leading-tight text-white/50">{{ $pick->company?->name }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</section>

{{-- Latest jobs board --}}
<section class="bg-[#f4f3ef] py-14" aria-labelledby="latest-jobs-title">
    <div class="mx-auto max-w-7xl px-6">
        <x-ad-slot variant="leaderboard" position="home_top" class="mb-10" />

        {{-- Local jobs show first. Remote and Cruise Ship are already in the page, so their tabs switch instantly. --}}
        @php
            $hubIcons = ['zimbabwe' => 'flag', 'cruise-ship' => 'ship', 'remote' => 'globe'];
            $firstHub = $boards->first()['hub']->slug ?? '';
            // Cards shown before the in-feed ad: two rows of three.
            $adAfter = 6;
        @endphp
        <h2 id="latest-jobs-title" class="sr-only">Latest jobs</h2>
        <div x-data="{ hub: @js($firstHub) }">
            @if ($boards->isEmpty())
                <div class="rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center text-sm text-muted-foreground">
                    No live jobs right now. New listings are added every day, so check back soon.
                </div>
            @else
                <div class="mb-6 overflow-x-auto">
                    <div role="tablist" aria-label="Choose which jobs to list" class="inline-flex items-center gap-1 rounded-3xl border border-border/70 bg-surface p-1">
                        @foreach ($boards as $board)
                            @php $slug = $board['hub']->slug; @endphp
                            <button type="button" role="tab" id="board-tab-{{ $slug }}" aria-controls="board-{{ $slug }}"
                                    @click="hub = '{{ $slug }}'" :aria-selected="hub === '{{ $slug }}'"
                                    :class="hub === '{{ $slug }}' ? 'bg-card text-foreground shadow-[var(--shadow-lift)] ring-1 ring-border/60' : 'text-muted-foreground hover:text-foreground'"
                                    class="inline-flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold tracking-tight transition-all">
                                <x-icon :name="$hubIcons[$slug] ?? 'layout-grid'" />
                                {{ $board['hub']->name }}
                                <span class="rounded-full bg-background/70 px-1.5 py-0.5 font-mono text-[10px] font-bold text-muted-foreground">{{ number_format($board['hub']->jobs_count) }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Two rows of cards, an ad, then the rest. The ad sits outside the tab panels so it is the same one whichever hub is showing. --}}
                @foreach ($boards as $board)
                    @php $slug = $board['hub']->slug; @endphp
                    <div id="board-{{ $slug }}" role="tabpanel" aria-labelledby="board-tab-{{ $slug }}" x-show="hub === '{{ $slug }}'" @unless ($loop->first) x-cloak @endunless>
                        @if ($board['jobs']->isEmpty())
                            <div class="rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center text-sm text-muted-foreground">
                                No live {{ $board['hub']->name }} jobs right now. New listings are added every day, so check back soon.
                            </div>
                        @else
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($board['jobs']->take($adAfter) as $i => $job)
                                    <x-job-card :job="$job" :delay="$loop->parent->first ? $i * 30 : 0" />
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach

                <x-ad-slot variant="leaderboard" position="home_feed" class="my-6" />

                @foreach ($boards as $board)
                    @php
                        $slug = $board['hub']->slug;
                        $all = '/'.$slug;
                    @endphp
                    @if ($board['jobs']->isNotEmpty())
                        <div id="board-{{ $slug }}-more" x-show="hub === '{{ $slug }}'" @unless ($loop->first) x-cloak @endunless>
                            @if ($board['jobs']->count() > $adAfter)
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($board['jobs']->skip($adAfter) as $job)
                                        <x-job-card :job="$job" />
                                    @endforeach
                                </div>
                            @endif
                            <div class="mt-8 flex justify-center">
                                <a href="{{ $all }}" class="inline-flex items-center gap-2 rounded-xl border border-border bg-card px-6 py-3 text-sm font-semibold text-foreground shadow-sm transition-all hover:border-brand hover:text-brand">
                                    View all {{ number_format($board['hub']->jobs_count) }} {{ $slug === 'zimbabwe' ? 'jobs in Zimbabwe' : \Illuminate\Support\Str::lower($board['hub']->name).' jobs' }}
                                    <x-icon name="arrow-up-right" />
                                </a>
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif
        </div>

        {{-- CV services: the one thing the old sidebar carried that has no other place on this page. --}}
        <div class="relative mt-12 overflow-hidden rounded-3xl border border-white/5 bg-ink px-6 py-7 text-white shadow-card sm:px-9">
            <div class="pointer-events-none absolute -left-16 -top-20 size-64 rounded-full bg-[#1d6fe0]/30 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 right-10 size-64 rounded-full bg-lime/15 blur-3xl"></div>
            <div class="relative flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
                <div class="flex items-start gap-4">
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl border border-lime/30 bg-lime/10 text-lime"><x-icon name="file-text" class="size-6" /></span>
                    <div>
                        <h2 class="font-display text-xl font-semibold tracking-tight text-white sm:text-2xl">Apply with a CV that gets you shortlisted</h2>
                        <p class="mt-1.5 max-w-xl text-sm leading-relaxed text-white/60">Build one free in minutes with our CV builder, or have a professional writer do it for you.</p>
                    </div>
                </div>
                <div class="flex shrink-0 flex-col gap-2 sm:flex-row">
                    <a href="/cv/builder" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                        Build my CV free <x-icon name="arrow-right" />
                    </a>
                    <a href="/cv" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/15 bg-white/[0.04] px-6 py-3 text-sm font-semibold text-white transition-colors hover:border-lime/50 hover:text-lime">
                        CV writing service
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="bg-[#f4f3ef] pb-14">
    <div class="mx-auto max-w-7xl px-6"><x-ad-slot variant="leaderboard" position="home_middle" /></div>
</div>

{{-- Browse: categories / regions / employers --}}
@if ($categories->isNotEmpty() || $locations->isNotEmpty() || $employers->isNotEmpty())
<section class="bg-background py-16" aria-label="Browse jobs" x-data="{ tab: 'categories' }">
    <div class="mx-auto max-w-7xl px-6">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div>
                <div role="tablist" aria-label="Browse jobs by" class="inline-flex items-center rounded-full border border-border/70 bg-surface p-1">
                    @foreach ([['categories', 'Categories', 'layout-grid'], ['regions', 'Regions', 'map-pin'], ['employers', 'Employers', 'building-2']] as [$id, $label, $icon])
                        <button type="button" role="tab" @click="tab = '{{ $id }}'" :aria-selected="tab === '{{ $id }}'"
                                :class="tab === '{{ $id }}' ? 'bg-card text-foreground shadow-[var(--shadow-lift)] ring-1 ring-border/60' : 'text-muted-foreground hover:text-foreground'"
                                class="flex items-center justify-center gap-2 rounded-full px-3 py-2 font-display text-sm font-semibold tracking-tight transition-colors sm:px-7 sm:text-base">
                            <x-icon :name="$icon" /> {{ $label }}
                        </button>
                    @endforeach
                </div>
                <h2 class="mt-5 font-display text-3xl font-semibold tracking-tight text-foreground md:text-4xl">
                    <span x-show="tab === 'categories'">Explore career categories</span>
                    <span x-show="tab === 'regions'" x-cloak>Jobs by location</span>
                    <span x-show="tab === 'employers'" x-cloak>Employers hiring now</span>
                </h2>
            </div>
            <a :href="{ categories: '/categories', regions: '/jobs', employers: '/companies' }[tab]" href="/categories"
               class="group inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-5 py-2.5 text-sm font-semibold text-foreground transition-all hover:border-brand hover:text-brand">
                View all <x-icon name="arrow-up-right" />
            </a>
        </div>

        <div class="mt-10">
            <div x-show="tab === 'categories'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($categories->take(12) as $category)
                    @php $style = \App\Domains\Web\Support\CategoryStyle::for($category->slug); @endphp
                    <a href="{{ $site->categoryUrl($category) }}" aria-label="{{ $category->name }}: {{ $category->jobs_count }} roles"
                       class="card-lift group relative flex items-center gap-4 overflow-hidden rounded-2xl border border-border/70 bg-gradient-to-br from-card to-surface p-4 hover:border-brand/50">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br {{ $style['tint'] }} text-foreground ring-1 ring-inset ring-border/60 transition-transform group-hover:scale-105">
                            <x-icon :name="$style['icon']" class="size-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="truncate text-[15px] font-semibold text-foreground">{{ $category->name }}</h3>
                                <span class="shrink-0 font-mono text-xs font-bold text-emerald-600">{{ $category->jobs_count }}</span>
                            </div>
                            <p class="mt-0.5 truncate text-xs text-muted-foreground">{{ $category->blurb }}</p>
                        </div>
                    </a>
                @endforeach
            </div>

            <div x-show="tab === 'regions'" x-cloak class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($locations->take(12) as $location)
                    <a href="{{ $site->locationUrl($location) }}" aria-label="Jobs in {{ $location->name }}"
                       class="card-lift group relative flex items-center gap-4 overflow-hidden rounded-2xl border border-border/70 bg-gradient-to-br from-card to-surface p-4 hover:border-lime/50">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-ink text-lime ring-1 ring-white/10"><x-icon name="map-pin" class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="truncate text-[15px] font-semibold text-foreground">{{ $location->name }}</h3>
                                <span class="shrink-0 font-mono text-xs font-bold text-emerald-600">{{ $location->jobs_count }}</span>
                            </div>
                            <p class="mt-0.5 truncate text-xs text-muted-foreground">{{ $location->province ?: $location->country }}</p>
                        </div>
                    </a>
                @endforeach
            </div>

            <div x-show="tab === 'employers'" x-cloak class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($employers as $i => $employer)
                    <a href="{{ route('companies.show', $employer->slug) }}" aria-label="{{ $employer->name }}: view open roles"
                       class="group flex items-center gap-3 rounded-2xl border border-border/70 bg-card px-4 py-3 transition-all duration-300 hover:-translate-y-0.5 hover:border-brand/40 hover:shadow-[var(--shadow-lift)]">
                        <x-company-logo :company="$employer" class="size-11 rounded-xl" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-foreground">{{ $employer->name }}</span>
                            <span class="block truncate text-xs text-muted-foreground">{{ $employer->jobs_count }} open {{ Str::plural('role', $employer->jobs_count) }}</span>
                        </span>
                        <x-icon name="arrow-up-right" class="size-4 shrink-0 text-muted-foreground/50 transition-all group-hover:text-brand" />
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</section>
@endif

<div class="border-t border-border/60 bg-surface">
    <div class="mx-auto max-w-7xl px-6 py-3"><x-ad-slot variant="leaderboard" position="home_bottom" /></div>
</div>
@endsection
