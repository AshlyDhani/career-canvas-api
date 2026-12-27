@extends('layouts.app')

@php
    $cover = fn ($article) => $article->cover_image_url && preg_match('#^https://#i', $article->cover_image_url) ? $article->cover_image_url : null;
    $pill = 'inline-flex items-center rounded-full border px-3.5 py-1.5 text-sm font-medium transition-colors';
@endphp

@section('content')
<div class="bg-background">
    <section class="border-b border-border/60 bg-surface">
        <div class="mx-auto max-w-7xl px-6 py-14">
            <h1 class="font-display text-4xl font-semibold tracking-tight text-foreground md:text-5xl">Career advice that actually helps</h1>
            <p class="mt-3 max-w-2xl text-lg text-muted-foreground">
                Practical guides on CVs, interviews and pay, written for the Zimbabwean job market, cruise-ship contracts and remote work.
            </p>

            @if ($categories->isNotEmpty())
                <div class="mt-8 flex flex-wrap gap-2">
                    <a href="/blog" class="{{ $pill }} {{ $active ? 'border-border/70 bg-card text-foreground hover:border-brand' : 'border-brand bg-brand-soft text-brand' }}">All</a>
                    @foreach ($categories as $category)
                        <a href="/blog?category={{ $category->slug }}" class="{{ $pill }} {{ $active?->id === $category->id ? 'border-brand bg-brand-soft text-brand' : 'border-border/70 bg-card text-foreground hover:border-brand' }}">{{ $category->name }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="mx-auto max-w-7xl px-6 py-14">
        @if ($articles->isEmpty())
            <div class="rounded-2xl border border-dashed border-border/70 bg-card p-12 text-center text-sm text-muted-foreground">
                No articles published yet. Check back soon.
            </div>
        @else
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($articles as $i => $article)
                    @php $lead = $i === 0 && $articles->onFirstPage(); @endphp
                    <a href="{{ route('blog.show', $article->slug) }}"
                       class="card-lift group flex flex-col overflow-hidden rounded-2xl border border-border/70 bg-card shadow-card {{ $lead ? 'sm:col-span-2 lg:col-span-3 lg:flex-row' : '' }}">
                        @if ($cover($article))
                            <img src="{{ $cover($article) }}" alt="" loading="{{ $lead ? 'eager' : 'lazy' }}" class="{{ $lead ? 'h-56 w-full object-cover lg:h-auto lg:w-1/2' : 'h-44 w-full object-cover' }}">
                        @else
                            <div class="flex items-center justify-center bg-ink text-lime {{ $lead ? 'h-56 w-full lg:h-auto lg:min-h-64 lg:w-1/2' : 'h-44 w-full' }}" aria-hidden="true">
                                <x-icon name="book-open" class="size-10 opacity-70" />
                            </div>
                        @endif
                        <div class="flex flex-1 flex-col p-6">
                            <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                @if ($article->category)
                                    <span class="rounded-full bg-brand-soft px-2 py-0.5 font-semibold text-brand">{{ $article->category->name }}</span>
                                @endif
                                @if ($article->published_at)
                                    <time datetime="{{ $article->published_at->toDateString() }}">{{ $article->published_at->format('j M Y') }}</time>
                                @endif
                            </div>
                            <h2 class="mt-3 font-display font-semibold tracking-tight text-foreground transition-colors group-hover:text-brand {{ $lead ? 'text-2xl md:text-3xl' : 'text-lg' }}">{{ $article->title }}</h2>
                            @if ($article->excerpt)
                                <p class="mt-2 text-sm leading-relaxed text-muted-foreground {{ $lead ? '' : 'line-clamp-3' }}">{{ $article->excerpt }}</p>
                            @endif
                            <span class="mt-auto inline-flex items-center gap-1 pt-4 text-sm font-semibold text-brand">Read article <x-icon name="arrow-right" /></span>
                        </div>
                    </a>
                @endforeach
            </div>
            <x-pagination :paginator="$articles" />
        @endif

        <div class="mt-12"><x-ad-slot variant="leaderboard" position="blog_bottom" /></div>
    </section>
</div>
@endsection
