@extends('layouts.app')

@php
    $popular = $site->activeCategories()->sortByDesc('jobs_count')->take(8);
    $cities = $site->locations()->take(10);
@endphp

@section('content')
<div class="bg-background">
    <section class="border-b border-border/60 bg-surface">
        <div class="mx-auto max-w-7xl px-6 py-14">
            <span class="inline-flex items-center gap-2 rounded-full border border-border/70 bg-background px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-brand">
                <span class="size-1.5 rounded-full bg-brand"></span> Browse by field
            </span>
            <h1 class="mt-4 font-display text-4xl font-semibold tracking-tight text-foreground md:text-5xl">Job categories</h1>
            <p class="mt-4 max-w-2xl text-lg text-muted-foreground">
                Explore {{ $total > 0 ? number_format($total).' ' : '' }}open roles across {{ $categories->count() }} fields, updated daily.
            </p>
        </div>
    </section>

    {{-- Ad under the hero. --}}
    <div class="mx-auto max-w-7xl px-6 pt-8"><x-ad-slot variant="leaderboard" position="categories_top" /></div>

    <section class="mx-auto max-w-7xl px-6 pb-14 pt-8">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($categories as $i => $category)
                @php $style = \App\Domains\Web\Support\CategoryStyle::for($category->slug); @endphp
                {{-- An ad after every two rows of cards (three cards to a row), unless
                     less than a row is left: the ad above the footer follows those. --}}
                @if ($i > 0 && $i % 6 === 0 && $categories->count() - $i >= 3)
                    <x-ad-slot variant="native" position="categories_feed" class="sm:col-span-2 lg:col-span-3" data-test="categories-feed-ad" />
                @endif
                <a href="{{ $site->categoryUrl($category) }}" aria-label="Browse {{ $category->name }} jobs"
                   class="card-lift animate-fade-up group relative flex flex-col overflow-hidden rounded-2xl border border-border/70 bg-card p-6" style="animation-delay: {{ min($i, 12) * 30 }}ms">
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex size-12 items-center justify-center rounded-xl bg-gradient-to-br {{ $style['tint'] }} text-foreground ring-1 ring-inset ring-border/60 transition-transform group-hover:scale-105">
                            <x-icon :name="$style['icon']" class="size-5" />
                        </span>
                        <span class="inline-flex items-center gap-1 rounded-full border border-border/60 bg-background/60 px-2.5 py-1 font-mono text-xs font-semibold {{ $category->jobs_count > 0 ? 'text-emerald-600' : 'text-muted-foreground' }}">
                            {{ $category->jobs_count }} {{ Str::plural('job', $category->jobs_count) }}
                        </span>
                    </div>
                    <h2 class="mt-5 text-lg font-semibold text-foreground transition-colors group-hover:text-brand">{{ $category->name }}</h2>
                    <p class="mt-1.5 text-sm leading-relaxed text-muted-foreground">{{ $category->blurb }}</p>
                    <div class="mt-auto">
                        <div class="mt-5 flex items-center border-t border-border/60 pt-4 text-sm font-semibold text-brand">
                            <span class="ml-auto inline-flex items-center gap-1 transition-transform group-hover:translate-x-0.5">Browse jobs <x-icon name="arrow-right" /></span>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-12"><x-ad-slot variant="leaderboard" position="categories_bottom" /></div>
    </section>

    @if ($cities->isNotEmpty())
        <section class="border-t border-border/60 bg-surface py-14">
            <div class="mx-auto max-w-7xl px-6">
                <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Jobs by city</h2>
                <div class="mt-6 flex flex-wrap gap-2">
                    @foreach ($cities as $city)
                        <a href="{{ $site->locationUrl($city) }}" class="inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-4 py-2 text-sm font-medium text-foreground transition-all hover:border-brand/50 hover:bg-brand-soft hover:text-brand">
                            <x-icon name="map-pin" class="size-3.5 opacity-60" /> {{ $city->name }}
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</div>
@endsection
