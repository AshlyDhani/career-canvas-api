@extends('layouts.app')

@php
    $cover = $article->cover_image_url && preg_match('#^https://#i', $article->cover_image_url) ? $article->cover_image_url : null;

    // Ads on this page match the hub the article is about, when it is about one.
    app(\App\Domains\Admin\Services\Promotions::class)->context($article->hub);

    $headings = $body['headings'];
    $shareUrl = \App\Domains\Seo\Support\SiteUrl::article($article->slug);
    $shareText = rawurlencode($article->title);
    $shareLink = rawurlencode($shareUrl);
    $shares = [
        ['WhatsApp', 'https://wa.me/?text='.$shareText.'%20'.$shareLink, null],
        ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u='.$shareLink, 'facebook'],
        ['X', 'https://twitter.com/intent/tweet?text='.$shareText.'&url='.$shareLink, 'twitter'],
        ['LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url='.$shareLink, 'linkedin'],
    ];
    $jobsUrl = $jobsHub && $jobsHub->slug !== \App\Domains\Web\Http\Controllers\JobsController::DEFAULT_HUB ? '/'.$jobsHub->slug : '/jobs';

    $card = 'rounded-2xl border border-border/70 bg-card p-5 shadow-card';
    $cardTitle = 'flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-muted-foreground';
    $shareButton = 'inline-flex size-10 items-center justify-center rounded-xl border border-border bg-background text-muted-foreground transition-colors hover:border-brand hover:text-brand';
@endphp

@section('content')
<article class="bg-background">
    <header class="border-b border-border/60 bg-surface">
        <div class="mx-auto max-w-7xl px-6 py-12">
            <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-sm text-muted-foreground">
                <a href="/blog" class="transition-colors hover:text-brand">Blog</a>
                @if ($article->category)
                    <x-icon name="chevron-right" class="size-3.5 shrink-0" />
                    <a href="/blog?category={{ $article->category->slug }}" class="transition-colors hover:text-brand">{{ $article->category->name }}</a>
                @endif
            </nav>
            <h1 class="mt-5 max-w-4xl font-display text-3xl font-semibold tracking-tight text-foreground md:text-4xl lg:text-[2.75rem] lg:leading-[1.1]">{{ $article->title }}</h1>
            @if ($article->excerpt)
                <p class="mt-4 max-w-3xl text-lg leading-relaxed text-muted-foreground">{{ $article->excerpt }}</p>
            @endif
            <p class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                @if ($article->author_name)
                    <span class="inline-flex items-center gap-2 font-medium text-foreground">
                        <span class="flex size-8 items-center justify-center rounded-full bg-ink text-xs font-bold text-lime" aria-hidden="true">{{ mb_strtoupper(mb_substr($article->author_name, 0, 1)) }}</span>
                        {{ $article->author_name }}
                    </span>
                @endif
                @if ($article->published_at)
                    <span class="inline-flex items-center gap-1.5">
                        <x-icon name="calendar" class="size-4 opacity-70" />
                        <time datetime="{{ $article->published_at->toDateString() }}">{{ $article->published_at->format('j F Y') }}</time>
                    </span>
                @endif
                <span class="inline-flex items-center gap-1.5" data-test="reading-time"><x-icon name="clock" class="size-4 opacity-70" /> {{ $body['minutes'] }} min read</span>
            </p>
        </div>
    </header>

    <div class="mx-auto max-w-7xl px-6 py-10">
        {{-- Ad under the title. --}}
        <x-ad-slot variant="leaderboard" position="article_top" class="mb-10" />

        <div class="grid grid-cols-1 gap-10 lg:grid-cols-12">
            <div class="min-w-0 lg:col-span-8">
                @if ($cover)
                    <img src="{{ $cover }}" alt="" class="mb-10 w-full rounded-2xl border border-border/70 object-cover">
                @endif

                {{-- Article bodies are written by site editors in the admin, not by visitors.
                     A long one gets an ad in its text (two when it is very long): above a
                     heading where there is one, never inside a sentence. --}}
                @foreach ($body['parts'] as $part)
                    @unless ($loop->first)
                        <x-ad-slot variant="native" position="article_body" class="my-10" data-test="article-body-ad" />
                    @endunless
                    <div class="prose-article">{{ $part }}</div>
                @endforeach

                {{-- Share --}}
                <div class="mt-10 flex flex-wrap items-center gap-3 border-t border-border/60 pt-6">
                    <span class="text-sm font-semibold text-foreground">Share this article</span>
                    <div class="flex items-center gap-2">
                        @foreach ($shares as [$network, $href, $icon])
                            <a href="{{ $href }}" target="_blank" rel="noopener noreferrer nofollow" aria-label="Share on {{ $network }}" class="{{ $shareButton }}">
                                @if ($icon)<x-icon :name="$icon" class="size-4" />@else<x-whatsapp-icon class="size-4" />@endif
                            </a>
                        @endforeach
                        <button type="button" x-data="{ copied: false }" aria-label="Copy the link"
                                @click="navigator.clipboard.writeText(@js($shareUrl)).then(() => { copied = true; setTimeout(() => copied = false, 2000) }).catch(() => {})"
                                class="{{ $shareButton }} relative">
                            <x-icon name="link" class="size-4" />
                            <span x-show="copied" x-cloak class="absolute -bottom-8 whitespace-nowrap rounded-md bg-ink px-2 py-1 text-[11px] font-medium text-white">Link copied</span>
                        </button>
                    </div>
                </div>

                <div class="mt-10 rounded-2xl border border-border/70 bg-surface p-6 text-center">
                    <h2 class="font-display text-lg font-semibold text-foreground">Ready to put this to work?</h2>
                    <p class="mx-auto mt-1.5 max-w-md text-sm text-muted-foreground">Browse the newest vacancies in Zimbabwe, remote and on cruise ships.</p>
                    <a href="/jobs" class="mt-5 inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105">Browse jobs <x-icon name="arrow-right" /></a>
                </div>
            </div>

            {{-- Sidebar --}}
            <aside class="flex min-w-0 flex-col gap-6 lg:col-span-4" aria-label="More on this page" data-test="article-sidebar">
                @if (count($headings) > 1)
                    <nav class="{{ $card }}" aria-labelledby="article-contents-title" data-test="article-contents"
                         x-data="{ active: '' }"
                         x-init="(() => {
                             const seen = new IntersectionObserver((entries) => entries.forEach((entry) => { if (entry.isIntersecting) active = entry.target.id }), { rootMargin: '-96px 0px -65% 0px' });
                             $el.querySelectorAll('a[data-heading]').forEach((link) => { const heading = document.getElementById(link.dataset.heading); if (heading) seen.observe(heading) });
                         })()">
                        <h2 id="article-contents-title" class="{{ $cardTitle }}"><x-icon name="list" class="size-4 text-brand" /> In this article</h2>
                        <ol class="mt-4 space-y-0.5 border-l border-border/70">
                            @foreach ($headings as $heading)
                                <li>
                                    <a href="#{{ $heading['id'] }}" data-heading="{{ $heading['id'] }}"
                                       class="-ml-px block border-l-2 py-1.5 pl-4 text-sm leading-snug transition-colors hover:text-brand"
                                       :class="active === @js($heading['id']) ? 'border-brand font-semibold text-brand' : 'border-transparent text-muted-foreground'">{{ $heading['text'] }}</a>
                                </li>
                            @endforeach
                        </ol>
                    </nav>
                @endif

                <x-ad-slot variant="sidebar" position="article_sidebar" class="!rounded-xl" />

                @if ($jobs->isNotEmpty())
                    <section class="{{ $card }}" aria-labelledby="article-jobs-title" data-test="article-jobs">
                        <h2 id="article-jobs-title" class="{{ $cardTitle }}"><x-icon name="briefcase" class="size-4 text-brand" /> Latest {{ $jobsHub->name }} jobs</h2>
                        <ul class="mt-3 divide-y divide-border/60">
                            @foreach ($jobs as $job)
                                <li>
                                    <a href="{{ route('jobs.show', $job->slug) }}" class="group flex items-center gap-3 py-3">
                                        <x-company-logo :company="$job->company" class="size-10 rounded-lg" textClass="text-xs" />
                                        <span class="min-w-0">
                                            <span class="block truncate text-sm font-semibold text-foreground transition-colors group-hover:text-brand">{{ $job->title }}</span>
                                            <span class="block truncate text-xs text-muted-foreground">{{ collect([$job->company?->name, $job->location_label])->filter()->implode(' · ') }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ $jobsUrl }}" class="mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-surface px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">
                            View all jobs <x-icon name="arrow-right" />
                        </a>
                    </section>
                @endif

                @if ($topics->isNotEmpty())
                    <section class="{{ $card }}" aria-labelledby="article-topics-title">
                        <h2 id="article-topics-title" class="{{ $cardTitle }}"><x-icon name="tag" class="size-4 text-brand" /> Topics</h2>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach ($topics as $topic)
                                <a href="/blog?category={{ $topic->slug }}"
                                   class="inline-flex items-center rounded-full border px-3 py-1.5 text-xs font-medium transition-colors {{ $article->category?->id === $topic->id ? 'border-brand bg-brand-soft text-brand' : 'border-border/70 bg-background text-foreground hover:border-brand hover:text-brand' }}">{{ $topic->name }}</a>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- The last card stays in view while the rest of a long article scrolls by. --}}
                <div class="lg:sticky lg:top-24">
                    <x-cv-promo />
                </div>
            </aside>
        </div>

        {{-- Ad under the article. --}}
        <x-ad-slot variant="leaderboard" position="article_bottom" class="mt-12" />
    </div>

    @if ($more->isNotEmpty())
        <section class="border-t border-border/60 bg-surface py-14">
            <div class="mx-auto max-w-7xl px-6">
                <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">More career advice</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($more as $item)
                        <a href="{{ route('blog.show', $item->slug) }}" class="card-lift group flex flex-col rounded-2xl border border-border/70 bg-card p-6 shadow-card">
                            @if ($item->published_at)
                                <time datetime="{{ $item->published_at->toDateString() }}" class="text-xs text-muted-foreground">{{ $item->published_at->format('j M Y') }}</time>
                            @endif
                            <h3 class="mt-2 font-display text-lg font-semibold tracking-tight text-foreground transition-colors group-hover:text-brand">{{ $item->title }}</h3>
                            @if ($item->excerpt)
                                <p class="mt-2 line-clamp-3 text-sm leading-relaxed text-muted-foreground">{{ $item->excerpt }}</p>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</article>
@endsection
