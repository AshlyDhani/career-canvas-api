@extends('layouts.app')

@php
    use App\Domains\Web\Support\CompanyDirectory;

    $hubIcons = ['zimbabwe' => 'flag', 'cruise-ship' => 'ship', 'remote' => 'globe'];
    // The current filters minus one, for the chips.
    $without = function (string $key) use ($filters) {
        $rest = array_diff_key($filters, [$key => 1]);

        return '/companies'.($rest ? '?'.http_build_query($rest) : '');
    };
    // A hub, category or town filter changes what "open roles" means on a card.
    $narrowed = isset($filters['hub']) || isset($filters['category']) || isset($filters['location']);
    $select = 'mt-1.5 h-10 w-full cursor-pointer rounded-lg border border-border bg-card px-3 text-sm font-medium text-foreground outline-none transition-colors focus:border-brand';
    $caption = 'text-[11px] font-semibold uppercase tracking-widest text-muted-foreground';
    $chip = 'inline-flex items-center gap-1.5 rounded-full border border-brand/40 bg-brand-soft px-3 py-1 text-xs font-semibold text-brand transition-colors hover:border-brand';
    $chips = array_filter([
        'q' => isset($filters['q']) ? '"'.$filters['q'].'"' : null,
        'hub' => isset($labels['hub']) ? 'Hiring in '.$labels['hub'] : null,
        'category' => $labels['category'] ?? null,
        'location' => $labels['location'] ?? null,
        'min' => isset($filters['min']) ? $filters['min'].' or more open roles' : null,
    ]);
@endphp

@section('content')
<div class="bg-background">
    <form action="/companies" method="get" id="company-filters" x-data x-ref="form">
        <x-page-hero :trail="['Home' => '/', 'Companies' => '/companies']" heading="Companies hiring now" eyebrow="Employer directory" icon="building-2">
            @if ($total > 0)
                <div role="search" aria-label="Company search"
                     class="mt-8 flex max-w-3xl flex-col gap-2 rounded-2xl border border-white/10 bg-white/[0.04] p-2 shadow-2xl backdrop-blur sm:flex-row sm:items-stretch">
                    <div class="flex flex-1 items-center gap-3 rounded-xl px-4 py-3 transition-colors focus-within:bg-white/[0.06]">
                        <x-icon name="search" class="size-5 shrink-0 text-white/45" />
                        <label for="company-q" class="sr-only">Company name</label>
                        <input id="company-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Search by company name"
                               class="w-full bg-transparent text-[15px] font-medium text-white outline-none placeholder:text-white/45">
                    </div>
                    <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-7 py-3 text-sm font-bold text-lime-foreground transition-all hover:brightness-105 active:scale-[0.98]">
                        <x-icon name="search" /> Search
                    </button>
                </div>
            @endif
        </x-page-hero>

        @if ($total > 0)
            <div class="mx-auto max-w-7xl px-6">
                <div class="relative -mt-5 rounded-2xl border border-border/70 bg-card p-4 shadow-card sm:p-5" data-test="company-filter-bar">
                    <div class="grid grid-cols-2 gap-x-3 gap-y-3 sm:gap-x-4 lg:grid-cols-5">
                        <label class="block min-w-0">
                            <span class="{{ $caption }}">Hiring in</span>
                            <select name="hub" @change="$refs.form.submit()" class="{{ $select }}">
                                <option value="">Anywhere</option>
                                @foreach ($options['hub'] as $option)
                                    <option value="{{ $option['value'] }}" @selected(($filters['hub'] ?? null) === $option['value'])>{{ $option['label'] }} ({{ $option['count'] }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block min-w-0">
                            <span class="{{ $caption }}">Field</span>
                            <select name="category" @change="$refs.form.submit()" class="{{ $select }}">
                                <option value="">All categories</option>
                                @foreach ($options['category'] as $option)
                                    <option value="{{ $option['value'] }}" @selected(($filters['category'] ?? null) === $option['value'])>{{ $option['label'] }} ({{ $option['count'] }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block min-w-0">
                            <span class="{{ $caption }}">Town or city</span>
                            <select name="location" @change="$refs.form.submit()" class="{{ $select }}" @disabled($options['location'] === [])>
                                <option value="">{{ $options['location'] === [] ? 'No towns for this choice' : 'All locations' }}</option>
                                @foreach ($options['location'] as $option)
                                    <option value="{{ $option['value'] }}" @selected(($filters['location'] ?? null) === $option['value'])>{{ $option['label'] }} ({{ $option['count'] }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block min-w-0">
                            <span class="{{ $caption }}">Open roles</span>
                            <select name="min" @change="$refs.form.submit()" class="{{ $select }}">
                                <option value="">Any number</option>
                                @foreach (CompanyDirectory::MINIMUMS as $minimum)
                                    <option value="{{ $minimum }}" @selected(($filters['min'] ?? null) === $minimum)>{{ $minimum }} or more</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="col-span-2 block min-w-0 lg:col-span-1">
                            <span class="{{ $caption }}">Sort by</span>
                            <select name="sort" @change="$refs.form.submit()" class="{{ $select }}">
                                @foreach (CompanyDirectory::SORTS as $value => $label)
                                    <option value="{{ $value === 'roles' ? '' : $value }}" @selected(($filters['sort'] ?? 'roles') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <noscript>
                        <button type="submit" class="mt-4 rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground">Apply filters</button>
                    </noscript>
                </div>
            </div>
        @endif
    </form>

    <section class="mx-auto max-w-7xl px-6 pb-12 pt-8">
        @if ($total > 0)
            <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-3">
                <p class="text-sm text-muted-foreground" data-test="company-count">
                    @if ($companies->total() > 0)
                        Showing <span class="font-semibold text-foreground">{{ $companies->firstItem() }} to {{ $companies->lastItem() }} of {{ number_format($companies->total()) }}</span> {{ Str::plural('company', $companies->total()) }}.
                    @else
                        No companies found.
                    @endif
                </p>
                @if ($chips)
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($chips as $key => $label)
                            <a href="{{ $without($key) }}" aria-label="Remove filter: {{ $label }}" class="{{ $chip }}">{{ $label }} <x-icon name="x" class="size-3" /></a>
                        @endforeach
                        <a href="/companies" class="text-xs font-semibold text-muted-foreground underline-offset-4 transition-colors hover:text-brand hover:underline">Clear all</a>
                    </div>
                @endif
            </div>
        @endif

        @if ($total === 0)
            <div class="rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center text-sm text-muted-foreground">
                No employers with open roles right now. Check back soon.
            </div>
        @elseif ($companies->isEmpty())
            <div class="rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center">
                <p class="text-sm font-medium text-foreground">No companies match these filters</p>
                <p class="mt-1 text-sm text-muted-foreground">Try a shorter name, or remove a filter.</p>
                <a href="/companies" class="mt-4 inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-4 py-2 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand"><x-icon name="x" /> Clear all filters</a>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($companies as $i => $entry)
                    @php
                        $company = $entry->company;
                        $facts = collect([$company->industry, $company->location])->filter()->all() ?: $entry->fields;
                        $partial = $narrowed && $entry->matching !== $entry->open;
                    @endphp
                    {{-- An ad after every three rows of cards (three cards to a row). --}}
                    @if ($i > 0 && $i % 9 === 0)
                        <x-ad-slot variant="native" position="companies_feed" class="sm:col-span-2 lg:col-span-3" />
                    @endif
                    <a href="{{ route('companies.show', $company->slug) }}" data-test="company-card"
                       class="card-lift group flex min-w-0 items-start gap-4 rounded-2xl border bg-card p-5 shadow-card {{ $company->is_featured ? 'border-lime ring-1 ring-lime/40' : 'border-border/70' }}">
                        <x-company-logo :company="$company" class="size-14 rounded-xl" />
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-[15px] font-semibold text-foreground transition-colors group-hover:text-brand">{{ $company->name }}</h2>
                            @if ($facts)
                                <p class="mt-0.5 truncate text-xs text-muted-foreground">{{ implode(' · ', $facts) }}</p>
                            @endif
                            <p class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold text-emerald-600">
                                <span class="inline-flex items-center gap-1.5">
                                    <x-icon name="briefcase" class="size-3.5" />
                                    @if ($partial)
                                        {{ $entry->matching }} matching {{ Str::plural('role', $entry->matching) }}
                                    @else
                                        {{ $entry->open }} open {{ Str::plural('role', $entry->open) }}
                                    @endif
                                </span>
                                @if ($partial)
                                    <span class="text-xs font-medium text-muted-foreground">of {{ $entry->open }} open</span>
                                @endif
                            </p>
                            @if ($entry->hubs)
                                <p class="mt-2.5 flex flex-wrap gap-1.5">
                                    @foreach ($entry->hubs as $hub)
                                        <span class="inline-flex items-center gap-1 rounded-full border border-border/70 bg-surface px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                            <x-icon :name="$hubIcons[$hub->slug] ?? 'layout-grid'" class="size-3" /> {{ $hub->name }}
                                        </span>
                                    @endforeach
                                </p>
                            @endif
                        </div>
                        <x-icon name="arrow-up-right" class="size-4 shrink-0 text-muted-foreground/50 transition-all group-hover:text-brand" />
                    </a>
                @endforeach
            </div>
            <x-pagination :paginator="$companies" />
        @endif

        <div class="mt-12"><x-ad-slot variant="leaderboard" position="companies_bottom" /></div>
    </section>
</div>
@endsection
