@php
    // What an admin set for this page under SEO, Page overrides, laid over the page's own head.
    $seo = app(\App\Domains\Seo\Services\PageOverrides::class)->apply($seo ?? []);
    $meta = $seo['meta'] ?? [];
    $siteName = config('seo.site.name');
    $title = $meta['title'] ?? $siteName;
    $gtm = config('site.gtm_id');
    $ga = config('site.ga.measurement_id');
    $publisher = config('site.adsense.publisher_id');
    $adsOn = \App\Domains\Admin\Services\AdPositions::enabled();
    // Our scholarship site (Site settings). It is ours, so these are normal links, not sponsored ones.
    $scholarships = filter_var(config('site.scholarships_url'), FILTER_VALIDATE_URL) ?: null;
    // A link that leaves the site opens in a new tab.
    $external = fn (string $href): string => preg_match('#^https?://#i', $href) === 1 ? ' target="_blank" rel="noopener"' : '';
    $footerLinks = [
        'Jobs' => [['Browse jobs', '/jobs'], ['Jobs in Zimbabwe', '/zimbabwe'], ['Remote jobs', '/remote'], ['Cruise ship jobs', '/cruise-ship']],
        'Job seekers' => [['Free CV builder', '/cv/builder'], ['CV writing', '/cv'], ['Register my CV', '/talent/register'], ['Career blog', '/blog']],
        'Employers' => [['Post a job', '/employer'], ['Companies', '/companies'], ['Jobs widget', '/employer/embed'], ['Advertise with us', '/advertise']],
    ];
    if ($scholarships) {
        $footerLinks['Job seekers'][] = ['Scholarships', $scholarships];
    }
    // The busiest towns and categories, as one slim line of links.
    $footerPopular = $site->locations()
        ->reject(fn ($place) => preg_match('/zimbabwe|national|remote|multiple|various|nationwide/i', $place->name))
        ->take(5)->map(fn ($place) => ['Jobs in '.$place->name, $site->locationUrl($place)])
        ->concat($site->activeCategories()->sortByDesc('jobs_count')->take(5)->map(fn ($category) => [$category->name.' jobs', $site->categoryUrl($category)]))
        ->values();
    // Dropdown entries: [label, href, icon, what it is for]
    $cvMenu = [
        ['Free CV Builder', '/cv/builder', 'file-text', 'Build a clean CV in minutes'],
        ['Professional CV writing', '/cv', 'pen-line', 'Have a specialist write yours'],
    ];
    $talentMenu = [
        ['All CVs', '/talent', 'users', 'The candidate CV database'],
        ['Register my CV', '/talent/register', 'user-plus', 'Let employers find you'],
    ];
    $resources = [
        ['Browse categories', '/categories', 'layout-grid', 'Every field, with live roles'],
        ['Career blog', '/blog', 'book-open', 'CV, interview and career advice'],
        ['FAQs', '/faq', 'circle-help', 'Answers on jobs, CVs and applying'],
        ['Advertise with us', '/advertise', 'megaphone', 'Reach job seekers and employers'],
    ];
    if ($scholarships) {
        $resources[] = ['Scholarships abroad', $scholarships, 'graduation-cap', 'Study in China, India, Cyprus or the UK'];
    }
    // [label, href, active, icon, dropdown entries]. An item with entries opens a menu and has no page of its own.
    // "Jobs" is the Zimbabwe listing, so it is lit on both addresses.
    $nav = [
        ['Jobs', '/jobs', request()->is('jobs*', 'zimbabwe*'), 'briefcase', []],
        ['Remote', '/remote', request()->is('remote*'), 'globe', []],
        ['Cruise Ship', '/cruise-ship', request()->is('cruise-ship*'), 'ship', []],
        ['CV Builder', null, request()->is('cv', 'cv/*'), 'file-text', $cvMenu],
        ['CVs', null, request()->is('talent*'), 'users', $talentMenu],
        ['Career Resources', null, request()->is('categories', 'blog*', 'faq', 'advertise*'), 'book-open', $resources],
    ];
    $navLinks = array_values(array_filter($nav, fn ($item) => $item[4] === []));
    $navMenus = array_values(array_filter($nav, fn ($item) => $item[4] !== []));
    $navLink = 'whitespace-nowrap rounded-full px-3.5 py-2 text-sm font-medium transition-colors';
    $navOn = 'bg-white/10 text-white';
    $navOff = 'text-white/70 hover:bg-white/[0.06] hover:text-white';
    $socialIcons = ['facebook' => 'facebook', 'twitter' => 'twitter', 'linkedin' => 'linkedin', 'instagram' => 'instagram'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @if (! empty($meta['description']))
        <meta name="description" content="{{ $meta['description'] }}">
    @endif
    <meta name="robots" content="{{ $meta['robots'] ?? 'index, follow' }}">
    @if (! empty($meta['keywords']))
        <meta name="keywords" content="{{ implode(', ', $meta['keywords']) }}">
    @endif
    @if (! empty($meta['canonical']))
        <link rel="canonical" href="{{ $meta['canonical'] }}">
    @endif
    {{-- Ownership codes for Google, Bing and the rest (admin, SEO settings). --}}
    @foreach (\App\Domains\Seo\Support\Verification::tags() as $name => $content)
        <meta name="{{ $name }}" content="{{ $content }}">
    @endforeach
    @foreach ($meta['open_graph'] ?? [] as $property => $content)
        <meta property="{{ $property }}" content="{{ $content }}">
    @endforeach
    @foreach ($meta['twitter'] ?? [] as $name => $content)
        <meta name="{{ $name }}" content="{{ $content }}">
    @endforeach
    <link rel="alternate" type="application/rss+xml" title="{{ $siteName }}: latest jobs" href="{{ url('/feed.rss') }}">

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/logo-icon.png" type="image/png">
    <link rel="apple-touch-icon" href="/logo-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('scripts')

    @foreach ($seo['json_ld'] ?? [] as $graph)
        <script type="application/ld+json">{!! json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endforeach

    @if ($gtm)
        <script async src="https://www.googletagmanager.com/gtm.js?id={{ $gtm }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});</script>
    @endif
    @if ($ga)
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config',@json($ga));</script>
    @endif
    @if ($publisher)
        {{-- Tells AdSense whose site this is (its "meta tag" way of connecting a site). --}}
        <meta name="google-adsense-account" content="ca-{{ $publisher }}">
    @endif
    @if ($publisher && $adsOn)
        <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-{{ $publisher }}" crossorigin="anonymous"></script>
    @endif
    {{-- Code an admin pasted under Advertising, "Other code from Google": printed as it is. --}}
    {!! config('site.head_code') !!}
</head>
<body>
<div class="flex min-h-screen flex-col bg-background">
    <header class="sticky top-0 z-50 border-b border-white/[0.07] bg-ink/95 backdrop-blur-xl transition-shadow duration-300"
            x-data="{ open: false, scrolled: false }" @scroll.window.passive="scrolled = window.scrollY > 8" @keydown.escape.window="open = false"
            :class="scrolled && 'shadow-[0_12px_32px_-14px_rgba(2,8,20,0.75)]'">
        <div class="mx-auto flex h-[72px] max-w-7xl items-center justify-between gap-3 px-4 sm:gap-4 sm:px-6">
            <a href="/" class="flex shrink-0 items-center transition-opacity hover:opacity-90" aria-label="{{ $siteName }} home">
                <img src="/logo-light.png" alt="{{ $siteName }}" width="1595" height="277" class="h-8 w-auto sm:h-9">
            </a>

            {{-- The full navigation needs about 1,100px; below xl the menu button takes over. --}}
            <nav class="hidden items-center gap-0.5 xl:flex" aria-label="Primary">
                @foreach ($nav as [$label, $href, $active, $navIcon, $entries])
                    @if ($entries === [])
                        <a href="{{ $href }}" @if ($active) aria-current="page" @endif class="{{ $navLink }} {{ $active ? $navOn : $navOff }}">{{ $label }}</a>
                    @else
                        <div class="group relative">
                            <button type="button" aria-haspopup="true" class="inline-flex items-center gap-1 {{ $navLink }} {{ $active ? $navOn : $navOff }}">
                                {{ $label }}
                                <x-icon name="chevron-down" class="size-4 opacity-70 transition-transform duration-300 group-hover:rotate-180 group-focus-within:rotate-180" />
                            </button>
                            <div class="invisible absolute left-1/2 top-full z-50 w-[21rem] -translate-x-1/2 translate-y-1 pt-3 opacity-0 transition-all duration-200 group-hover:visible group-hover:translate-y-0 group-hover:opacity-100 group-focus-within:visible group-focus-within:translate-y-0 group-focus-within:opacity-100">
                                <div class="overflow-hidden rounded-2xl border border-border/70 bg-card p-2 shadow-[0_24px_60px_-18px_rgba(10,25,48,0.4)]">
                                    @foreach ($entries as [$entryLabel, $entryHref, $entryIcon, $about])
                                        <a href="{{ $entryHref }}"{!! $external($entryHref) !!} @if (request()->is(ltrim($entryHref, '/'))) aria-current="page" @endif class="group/item flex items-center gap-3 rounded-xl px-3 py-2.5 transition-colors hover:bg-surface">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand transition-colors group-hover/item:bg-brand group-hover/item:text-white">
                                                <x-icon :name="$entryIcon" class="size-[18px]" />
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block text-sm font-semibold text-foreground">{{ $entryLabel }}</span>
                                                <span class="block truncate text-xs text-muted-foreground">{{ $about }}</span>
                                            </span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </nav>

            <div class="flex shrink-0 items-center gap-2">
                {{-- Account: the page is the same for everyone, so this fills in on the client. --}}
                <div x-data class="flex items-center">
                    <template x-if="$store.account.user">
                        <div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
                            <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-haspopup="true" aria-label="Your account"
                                    class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.05] py-1 pl-1 pr-2 text-sm font-medium text-white/90 transition-colors hover:border-white/25 hover:bg-white/[0.08]">
                                <span class="flex size-8 items-center justify-center rounded-full bg-lime text-xs font-bold text-lime-foreground"
                                      x-text="($store.account.user.name || '?').trim().charAt(0).toUpperCase()"></span>
                                <span class="hidden max-w-[7rem] truncate sm:inline" x-text="($store.account.user.name || '').trim().split(' ')[0]"></span>
                                <x-icon name="chevron-down" class="size-4 opacity-60 transition-transform" ::class="menu && 'rotate-180'" />
                            </button>
                            <div x-show="menu" x-cloak x-transition.origin.top.right
                                 class="absolute right-0 top-full z-50 mt-3 w-64 overflow-hidden rounded-2xl border border-border/70 bg-card p-2 shadow-[0_24px_60px_-18px_rgba(10,25,48,0.4)]">
                                <div class="border-b border-border/60 px-3 pb-3 pt-2">
                                    <p class="truncate text-sm font-semibold text-foreground" x-text="$store.account.user.name"></p>
                                    <p class="truncate text-xs text-muted-foreground" x-text="$store.account.user.email || ''"></p>
                                </div>
                                <a :href="$store.account.role === 'employer' ? '/employer/dashboard' : ($store.account.role === 'admin' ? '/admin' : ($store.account.role === 'advertiser' ? '/advertiser' : '/talent/register'))"
                                   class="mt-2 flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-medium text-foreground transition-colors hover:bg-surface hover:text-brand">
                                    <x-icon name="layout-dashboard" class="size-4 text-muted-foreground" />
                                    <span x-text="$store.account.role === 'employer' ? 'Employer dashboard' : ($store.account.role === 'admin' ? 'Admin' : ($store.account.role === 'advertiser' ? 'Advertising dashboard' : 'My CV profile'))"></span>
                                </a>
                                <button type="button" @click="$store.account.signOut().then(() => window.location.assign('/'))"
                                        class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2.5 text-left text-sm font-medium text-foreground transition-colors hover:bg-surface hover:text-brand">
                                    <x-icon name="log-out" class="size-4 text-muted-foreground" /> Sign out
                                </button>
                            </div>
                        </div>
                    </template>
                    <template x-if="!$store.account.user">
                        <button type="button" @click="$dispatch('open-account')"
                                class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border border-white/15 px-3 py-2 text-sm font-medium text-white/90 transition-colors hover:border-white/30 hover:bg-white/[0.06] hover:text-white sm:px-4">
                            <x-icon name="user" class="size-4" /> Sign In
                        </button>
                    </template>
                </div>
                <a href="/employer" class="hidden items-center gap-1.5 whitespace-nowrap rounded-full bg-lime px-4 py-2 text-sm font-bold text-lime-foreground shadow-[0_6px_20px_-8px_rgba(190,242,100,0.7)] transition-all hover:brightness-105 active:scale-[0.98] sm:inline-flex">
                    <x-icon name="plus" class="size-4" /> Post a Job
                </a>
                <button type="button" class="inline-flex size-10 items-center justify-center rounded-full border border-white/15 text-white transition-colors hover:bg-white/[0.06] xl:hidden"
                        @click="open = !open" :aria-expanded="open" aria-controls="mobile-nav" aria-label="Menu">
                    <span x-show="!open"><x-icon name="menu" class="size-5" /></span>
                    <span x-show="open" x-cloak><x-icon name="x" class="size-5" /></span>
                </button>
            </div>
        </div>

        {{-- A hairline of the brand colour under the bar. --}}
        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-lime/35 to-transparent" aria-hidden="true"></div>

        <div id="mobile-nav" x-show="open" x-cloak x-transition.opacity class="max-h-[calc(100dvh-72px)] overflow-y-auto border-t border-white/10 bg-ink xl:hidden">
            <nav class="mx-auto max-w-3xl px-4 pb-5 pt-4 sm:px-6" aria-label="Mobile">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($navLinks as [$label, $href, $active, $icon])
                        <a href="{{ $href }}" @if ($active) aria-current="page" @endif
                           class="flex items-center gap-2.5 rounded-xl border px-3 py-3 text-sm font-semibold transition-colors {{ $active ? 'border-lime/40 bg-lime/10 text-white' : 'border-white/10 bg-white/[0.03] text-white/85 hover:bg-white/[0.07]' }} {{ $loop->last && $loop->odd ? 'col-span-2 sm:col-span-1' : '' }}">
                            <x-icon :name="$icon" class="size-4 shrink-0 {{ $active ? 'text-lime' : 'text-white/50' }}" /> {{ $label }}
                        </a>
                    @endforeach
                </div>

                {{-- Each dropdown of the wide menu is an open list here: nothing to tap twice on a phone. --}}
                @foreach ($navMenus as [$label, , , , $entries])
                    <p class="mt-5 px-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-white/40">{{ $label }}</p>
                    <div class="mt-2 divide-y divide-white/[0.06] overflow-hidden rounded-xl border border-white/10 bg-white/[0.03]">
                        @foreach ($entries as [$entryLabel, $entryHref, $entryIcon, $about])
                            <a href="{{ $entryHref }}"{!! $external($entryHref) !!} class="flex items-center gap-3 px-3 py-3 transition-colors hover:bg-white/[0.06]">
                                <x-icon :name="$entryIcon" class="size-4 shrink-0 text-lime" />
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-white/90">{{ $entryLabel }}</span>
                                    <span class="block truncate text-xs text-white/45">{{ $about }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endforeach

                <a href="/employer" class="mt-5 flex items-center justify-center gap-1.5 rounded-xl bg-lime px-4 py-3 text-sm font-bold text-lime-foreground">
                    <x-icon name="plus" class="size-4" /> Post a Job
                </a>
            </nav>
        </div>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    @include('partials.account-dialog')
    @include('partials.alert-dialog')
    {{-- The job alerts popup: on the pages people read, and only while it is switched on (admin, Newsletter). --}}
    @if (request()->routeIs('home', 'jobs.index', 'jobs.show', 'hub', 'hub.*', 'categories', 'companies.*', 'blog.*', 'faq') && app(\App\Domains\Shared\Services\AlertSettings::class)->popup())
        @include('partials.alert-prompt')
    @endif

    <footer class="relative overflow-hidden bg-ink text-white">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="absolute -top-48 left-1/2 size-[520px] -translate-x-1/2 rounded-full bg-[#1a4a8a]/25 blur-[120px]"></div>
        </div>

        <div class="relative mx-auto max-w-7xl px-6 pb-6 pt-10">
            {{-- Job alerts by email or WhatsApp. The preferences are chosen in the alerts dialog. --}}
            <section aria-labelledby="footer-alerts-title" x-data="alertSignup"
                     class="flex flex-col gap-4 rounded-2xl border border-white/10 bg-white/[0.04] p-4 lg:flex-row lg:items-center lg:justify-between lg:gap-10 lg:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-lime/10 text-lime ring-1 ring-lime/30"><x-icon name="bell" class="size-4" /></span>
                    <h2 id="footer-alerts-title" class="min-w-0 font-display text-lg font-semibold leading-tight tracking-tight text-white">Get job alerts</h2>
                </div>

                <div class="min-w-0 lg:w-[34rem] lg:shrink-0">
                    <p x-show="done" x-cloak class="flex items-center gap-2.5 rounded-xl border border-lime/30 bg-lime/10 px-4 py-3 text-sm text-white/85">
                        <x-icon name="check-circle-2" class="size-5 shrink-0 text-lime" />
                        <span>You are on the list. Matching jobs will go to <span class="break-all font-semibold text-white" x-text="value"></span>.</span>
                    </p>

                    <form x-show="!done" @submit.prevent="submit" novalidate aria-label="Get job alerts">
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <div class="inline-flex shrink-0 self-start rounded-xl border border-white/10 bg-white/[0.04] p-1 sm:self-auto" role="group" aria-label="How should we reach you?">
                                <button type="button" @click="setChannel('email')" :aria-pressed="channel === 'email'" aria-pressed="true" aria-label="Email" title="Email"
                                        :class="channel === 'email' ? 'bg-white text-ink shadow' : 'text-white/65 hover:text-white'"
                                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold transition-all">
                                    <x-icon name="mail" /> <span class="sm:hidden xl:inline">Email</span>
                                </button>
                                <button type="button" @click="setChannel('whatsapp')" :aria-pressed="channel === 'whatsapp'" aria-pressed="false" aria-label="WhatsApp" title="WhatsApp"
                                        :class="channel === 'whatsapp' ? 'bg-white text-ink shadow' : 'text-white/65 hover:text-white'"
                                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold transition-all">
                                    <x-whatsapp-icon class="size-4 text-[#25d366]" /> <span class="sm:hidden xl:inline">WhatsApp</span>
                                </button>
                            </div>
                            <label for="footer-alert-contact" class="sr-only" x-text="channel === 'email' ? 'Email address' : 'WhatsApp number'">Email address</label>
                            <input id="footer-alert-contact" x-model="value" type="email" :type="channel === 'email' ? 'email' : 'tel'"
                                   :autocomplete="channel === 'email' ? 'email' : 'tel'" autocomplete="email"
                                   placeholder="you@example.com" :placeholder="channel === 'email' ? 'you@example.com' : '+263 77 123 4567'"
                                   class="w-full min-w-0 flex-1 rounded-xl border border-white/10 bg-white/[0.06] px-4 py-2.5 text-sm text-white outline-none transition-colors placeholder:text-white/35 focus:border-lime/60 focus:bg-white/[0.09]">
                            <button type="submit" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-lime px-5 py-2.5 text-sm font-bold text-lime-foreground transition-all hover:brightness-105 active:scale-[0.98]">
                                Get alerts <x-icon name="arrow-right" />
                            </button>
                        </div>
                        <p x-show="error" x-cloak x-text="error" role="alert" class="mt-2 text-xs text-red-300"></p>
                    </form>
                </div>
            </section>

            <div class="mt-8 grid grid-cols-2 gap-x-8 gap-y-8 md:grid-cols-12">
                <div class="col-span-2 md:col-span-5">
                    <img src="/logo-light.png" alt="{{ $siteName }}" width="1595" height="277" class="h-8 w-auto" loading="lazy">
                    <p class="mt-3 max-w-xs text-sm leading-relaxed text-white/50">Jobs in Zimbabwe, remote roles and cruise ship contracts.</p>
                    @if (config('site.contact_email') || config('site.contact_phone'))
                        <div class="mt-4 flex flex-col items-start gap-2.5">
                            @if (config('site.contact_email'))
                                <a href="mailto:{{ config('site.contact_email') }}" class="inline-flex items-center gap-2 text-sm text-white/60 transition-colors hover:text-white">
                                    <x-icon name="mail" class="size-4 text-lime" /> {{ config('site.contact_email') }}
                                </a>
                            @endif
                            @if (config('site.contact_phone'))
                                <a href="tel:{{ preg_replace('/[^\d+]/', '', config('site.contact_phone')) }}" class="inline-flex items-center gap-2 text-sm text-white/60 transition-colors hover:text-white">
                                    <x-icon name="phone" class="size-4 text-lime" /> {{ config('site.contact_phone') }}
                                </a>
                            @endif
                        </div>
                    @endif
                </div>

                @foreach ($footerLinks as $heading => $links)
                    <nav class="{{ $loop->last ? 'md:col-span-3' : 'md:col-span-2' }}" aria-label="{{ $heading }}">
                        <h3 class="text-[11px] font-semibold uppercase tracking-[0.18em] text-white/40">{{ $heading }}</h3>
                        <ul class="mt-4 space-y-2.5 text-sm text-white/60">
                            @foreach ($links as [$label, $href])
                                <li><a href="{{ $href }}"{!! $external($href) !!} class="transition-colors hover:text-white">{{ $label }}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                @endforeach
            </div>

            {{-- One quiet line of the busiest searches keeps every category and city page a click from any page. --}}
            @if ($footerPopular->isNotEmpty())
                <p class="mt-8 flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-white/10 pt-5 text-xs text-white/40">
                    <span class="font-semibold uppercase tracking-[0.18em]">Popular</span>
                    @foreach ($footerPopular as [$label, $href])
                        <a href="{{ $href }}" class="transition-colors hover:text-white">{{ $label }}</a>
                    @endforeach
                    <a href="/categories" class="font-semibold text-white/60 transition-colors hover:text-white">All categories</a>
                </p>
            @endif

            <div class="mt-5 flex flex-col items-start justify-between gap-4 border-t border-white/10 pt-5 sm:flex-row sm:items-center">
                <span class="text-xs text-white/40">© {{ date('Y') }} {{ $siteName }}. All rights reserved.</span>

                <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                    <nav class="flex flex-wrap items-center gap-x-5 gap-y-2" aria-label="Legal">
                        <a href="/about" class="text-xs text-white/45 transition-colors hover:text-white">About</a>
                        <a href="/contact" class="text-xs text-white/45 transition-colors hover:text-white">Contact</a>
                        <a href="/faq" class="text-xs text-white/45 transition-colors hover:text-white">FAQs</a>
                        <a href="/privacy" class="text-xs text-white/45 transition-colors hover:text-white">Privacy</a>
                        <a href="/terms" class="text-xs text-white/45 transition-colors hover:text-white">Terms</a>
                        <a href="/cookies" class="text-xs text-white/45 transition-colors hover:text-white">Cookies</a>
                    </nav>
                    @if (config('site.socials'))
                        <div class="flex items-center gap-2">
                            @foreach (config('site.socials') as $network => $href)
                                <a href="{{ $href }}" target="_blank" rel="noreferrer" aria-label="{{ ucfirst($network) }}"
                                   class="flex size-8 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-white/60 transition-colors hover:border-lime/40 hover:text-lime">
                                    <x-icon :name="$socialIcons[$network] ?? 'link'" class="size-3.5" />
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </footer>
</div>
{!! config('site.body_code') !!}
</body>
</html>
