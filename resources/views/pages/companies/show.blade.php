@extends('layouts.app')

@php
    $website = $company->website && preg_match('#^https?://#i', $company->website) ? $company->website : null;
    $base = '/companies/'.$company->slug;
    $groups = $facets['groups'];
    $dates = $facets['dates'];
    $hasJobs = $filtered || $jobs->total() > 0;
    $term = $filters['q'] ?? '';

    // The current filters minus one key, or one value of it: used by the chips.
    $state = $filters + array_filter(['hub' => $hub?->slug]);
    $without = function (string $key, ?string $value = null) use ($state, $base) {
        if ($value === null || ! is_array($state[$key] ?? null)) {
            unset($state[$key]);
        } else {
            $state[$key] = array_values(array_diff($state[$key], [$value]));
        }
        $state = array_filter($state, fn ($v) => $v !== [] && $v !== null && $v !== '');

        return $base.($state ? '?'.http_build_query($state) : '');
    };
    $labelOf = fn (string $group, string $value) => collect($groups[$group]['options'] ?? [])->firstWhere('value', $value)['label'] ?? $value;
    $dateLabels = ['past_24h' => 'Past 24 hours', 'past_week' => 'Past week', 'past_month' => 'Past month'];
    // With a search the default order is best match; otherwise newest first.
    $sorts = array_filter(['' => $term !== '' ? 'Best match' : 'Most recent', 'newest' => $term !== '' ? 'Most recent' : null, 'closing_soon' => 'Closing soon', 'salary' => 'Highest salary']);
    $heading = 'text-xs font-semibold uppercase tracking-widest text-muted-foreground';
    $chip = 'inline-flex items-center gap-1.5 rounded-full border border-brand/40 bg-brand-soft px-3 py-1 text-xs font-semibold text-brand transition-colors hover:border-brand';
    $fact = 'inline-flex items-center gap-1.5';
    $option = 'flex cursor-pointer items-center gap-2 text-sm text-foreground';
@endphp

@section('content')
<div class="bg-background">
    <x-page-hero :trail="['Home' => '/', 'Companies' => '/companies', $company->name => $base]" :heading="$company->name.' jobs'" eyebrow="Company">
        <x-slot:media>
            <x-company-logo :company="$company" class="size-16 rounded-2xl shadow-lg sm:size-20" textClass="text-xl sm:text-2xl" />
        </x-slot:media>

        <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-white/65">
            @if ($company->industry)<span class="{{ $fact }}"><x-icon name="building-2" /> {{ $company->industry }}</span>@endif
            @if ($company->location)<span class="{{ $fact }}"><x-icon name="map-pin" /> {{ $company->location }}</span>@endif
            @if ($company->size && $company->size !== '-')<span class="{{ $fact }}"><x-icon name="users" /> {{ $company->size }}</span>@endif
            <span class="{{ $fact }} font-semibold text-lime"><x-icon name="briefcase" /> {{ $company->jobs_count }} open {{ Str::plural('role', $company->jobs_count) }}</span>
            @if ($website)
                <a href="{{ $website }}" target="_blank" rel="noopener noreferrer nofollow" class="{{ $fact }} font-semibold text-white underline-offset-4 transition-colors hover:text-lime hover:underline">
                    Company website <x-icon name="external-link" />
                </a>
            @endif
        </div>
        @if ($company->description)
            <p class="mt-4 max-w-3xl text-base leading-relaxed text-white/60">{{ $company->description }}</p>
        @endif
    </x-page-hero>

    <section class="mx-auto max-w-7xl px-6 py-10">
        @if (! $hasJobs)
            <div class="rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center">
                <p class="text-sm font-medium text-foreground">No open roles at {{ $company->name }} right now</p>
                <p class="mt-1 text-sm text-muted-foreground">New vacancies are added every day.</p>
                <a href="/jobs" class="mt-4 inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-4 py-2 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">Browse all jobs <x-icon name="arrow-right" /></a>
            </div>
        @else
            <form action="{{ $base }}" method="get" id="company-job-filters" x-data="{ open: @js($filtered) }" x-ref="form" class="grid grid-cols-1 gap-8 lg:grid-cols-12">
                <aside class="min-w-0 lg:col-span-3" aria-label="Search and filter {{ $company->name }} jobs">
                    <div class="space-y-6 rounded-2xl border border-border/70 bg-card p-6 lg:sticky lg:top-24">
                        <div>
                            <label for="company-job-q" class="{{ $heading }}">Search these jobs</label>
                            <div class="mt-3 flex items-center gap-2 rounded-lg border border-border bg-background px-3 transition-colors focus-within:border-brand">
                                <x-icon name="search" class="size-4 shrink-0 text-muted-foreground" />
                                <input id="company-job-q" type="search" name="q" value="{{ $term }}" maxlength="200" placeholder="Job title or keyword"
                                       class="h-10 w-full min-w-0 bg-transparent text-sm font-medium text-foreground outline-none placeholder:text-muted-foreground/70">
                            </div>
                            <button type="submit" class="mt-2 inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-primary text-sm font-semibold text-primary-foreground transition-all hover:opacity-90 active:scale-[0.98]">
                                <x-icon name="search" /> Search
                            </button>
                        </div>

                        @if ($groups || $dates)
                            <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="company-filter-groups"
                                    class="flex w-full items-center justify-between rounded-lg border border-border bg-surface px-4 py-2.5 text-sm font-semibold text-foreground lg:hidden">
                                <span class="inline-flex items-center gap-2"><x-icon name="sliders-horizontal" class="size-4 text-brand" /> Filters</span>
                                <span class="transition-transform" :class="open && 'rotate-180'"><x-icon name="chevron-down" class="size-4" /></span>
                            </button>

                            {{-- Collapsed on phones until asked for; always open on wide screens and without JavaScript. --}}
                            <div id="company-filter-groups" data-test="company-filter-groups" class="space-y-6 max-lg:hidden" :class="open && '!block'">
                                <div class="hidden items-center gap-2 text-sm font-semibold text-foreground lg:flex">
                                    <x-icon name="sliders-horizontal" class="size-4 text-brand" /> Filters
                                </div>

                                @foreach ($groups as $key => $group)
                                    <fieldset data-test="filter-{{ $key }}">
                                        <legend class="{{ $heading }}">{{ $group['title'] }}</legend>
                                        <div class="mt-3 space-y-2 {{ count($group['options']) > 8 ? 'max-h-64 overflow-y-auto pr-1' : '' }}">
                                            @if ($key === 'hub')
                                                <label class="{{ $option }}">
                                                    <input type="radio" name="hub" value="" @checked($hub === null) @change="$refs.form.submit()" class="size-4 shrink-0 border-border accent-brand">
                                                    <span class="min-w-0 flex-1 truncate">All</span>
                                                </label>
                                            @endif
                                            @foreach ($group['options'] as $choice)
                                                <label class="{{ $option }}">
                                                    <input type="{{ $key === 'hub' ? 'radio' : 'checkbox' }}" name="{{ $key === 'hub' ? 'hub' : $key.'[]' }}" value="{{ $choice['value'] }}"
                                                           @checked($choice['selected']) @change="$refs.form.submit()" class="size-4 shrink-0 rounded border-border accent-brand">
                                                    <span class="min-w-0 flex-1 truncate">{{ $choice['label'] }}</span>
                                                    <span class="font-mono text-[11px] text-muted-foreground">{{ $choice['count'] }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endforeach

                                @if ($dates)
                                    <fieldset data-test="filter-date">
                                        <legend class="{{ $heading }}">Date posted</legend>
                                        <div class="mt-3 space-y-2">
                                            <label class="{{ $option }}">
                                                <input type="radio" name="date" value="" @checked(empty($filters['date'])) @change="$refs.form.submit()" class="size-4 shrink-0 border-border accent-brand">
                                                <span class="min-w-0 flex-1 truncate">Any time</span>
                                            </label>
                                            @foreach ($dates as $choice)
                                                <label class="{{ $option }}">
                                                    <input type="radio" name="date" value="{{ $choice['value'] }}" @checked($choice['selected']) @change="$refs.form.submit()" class="size-4 shrink-0 border-border accent-brand">
                                                    <span class="min-w-0 flex-1 truncate">{{ $choice['label'] }}</span>
                                                    <span class="font-mono text-[11px] text-muted-foreground">{{ $choice['count'] }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endif

                                <noscript>
                                    <style>#company-filter-groups { display: block !important; }</style>
                                    <button type="submit" class="w-full rounded-lg border border-border bg-surface px-4 py-2.5 text-sm font-semibold text-foreground">Apply filters</button>
                                </noscript>
                            </div>
                        @endif

                        @if ($filtered)
                            <a href="{{ $base }}" class="block w-full rounded-xl border border-border bg-surface px-4 py-2.5 text-center text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">Clear filters</a>
                        @endif

                    </div>
                </aside>

                <div class="min-w-0 lg:col-span-9">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Vacancies at {{ $company->name }}</h2>
                            <p class="mt-1.5 text-sm text-muted-foreground" data-test="company-job-count">
                                @if ($jobs->total() > 0)
                                    Showing <span class="font-semibold text-foreground">{{ $jobs->firstItem() }} to {{ $jobs->lastItem() }} of {{ number_format($jobs->total()) }}</span> {{ Str::plural('role', $jobs->total()) }}.
                                    @if (empty($filters['sort']) && $term === '') Newest first; closed jobs are listed after live ones. @endif
                                @else
                                    No roles found.
                                @endif
                            </p>
                        </div>
                        @if ($jobs->total() > 1)
                            <select name="sort" aria-label="Sort jobs" @change="$refs.form.submit()"
                                    class="h-10 max-w-[11rem] cursor-pointer rounded-lg border border-border bg-card px-3 text-sm font-medium text-foreground outline-none focus:border-brand">
                                @foreach ($sorts as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['sort'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>

                    @if ($filtered)
                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            @if ($term !== '')
                                <a href="{{ $without('q') }}" aria-label="Remove search" class="{{ $chip }}">"{{ $term }}" <x-icon name="x" class="size-3" /></a>
                            @endif
                            @if ($hub)
                                <a href="{{ $without('hub') }}" aria-label="Remove {{ $hub->name }} filter" class="{{ $chip }}">{{ $hub->name }} <x-icon name="x" class="size-3" /></a>
                            @endif
                            @foreach (['category', 'location', 'type', 'mode'] as $key)
                                @foreach ((array) ($filters[$key] ?? []) as $value)
                                    <a href="{{ $without($key, $value) }}" aria-label="Remove {{ $labelOf($key, $value) }} filter" class="{{ $chip }}">{{ $labelOf($key, $value) }} <x-icon name="x" class="size-3" /></a>
                                @endforeach
                            @endforeach
                            @if (! empty($filters['date']))
                                <a href="{{ $without('date') }}" aria-label="Remove date filter" class="{{ $chip }}">{{ $dateLabels[$filters['date']] ?? $filters['date'] }} <x-icon name="x" class="size-3" /></a>
                            @endif
                        </div>
                    @endif

                    @if ($jobs->isEmpty())
                        <div class="mt-6 rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center">
                            <p class="text-sm font-medium text-foreground">No jobs at {{ $company->name }} match these filters</p>
                            <p class="mt-1 text-sm text-muted-foreground">Try a different word, or remove a filter.</p>
                            <a href="{{ $base }}" class="mt-4 inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-4 py-2 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand"><x-icon name="x" /> Clear filters</a>
                        </div>
                    @else
                        <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            @foreach ($jobs as $i => $job)
                                {{-- An ad after every two rows of cards (two cards to a row). --}}
                                @if ($i > 0 && $i % 4 === 0)
                                    <x-ad-slot variant="native" position="company_feed" class="sm:col-span-2" />
                                @endif
                                <x-job-card :job="$job" :delay="min($i, 10) * 30" />
                            @endforeach
                        </div>
                        <x-pagination :paginator="$jobs" />
                    @endif
                </div>
            </form>
        @endif

        <div class="mt-12"><x-ad-slot variant="leaderboard" position="company_bottom" /></div>
    </section>
</div>
@endsection
