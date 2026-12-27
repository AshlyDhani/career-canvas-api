@extends('layouts.app')

{{--
    /advertise: what a business gets, what it costs, and the form to book it.

    Ad blockers hide anything whose id, class or address says "ad", "advert",
    "banner" or "sponsor". This page must work with one switched on, so its
    ids and classes say "packages", "formats", "book" and "placement" instead,
    and its script is resources/js/pages/booking.js.
--}}
@push('scripts')
    @vite('resources/js/pages/booking.js')
@endpush

@php
    use App\Domains\Advertising\Support\AdvertiseContent;
    use App\Domains\Advertising\Support\CreativeSpec;
    use App\Domains\Web\Support\FormUi;

    $siteName = config('seo.site.name');
    $contactEmail = config('site.contact_email');
    $money = fn (int $cents) => '$'.($cents % 100 === 0 ? number_format($cents / 100) : number_format($cents / 100, 2));

    // Every length of run any package sells, shortest first; the page opens on 30 days when it is sold.
    $lengths = $packages->flatMap(fn ($package) => array_keys($package->durations()))->unique()->sort()->values();
    $openDays = $lengths->contains(30) ? 30 : (int) $lengths->first();
    $lowest = $packages->map(fn ($package) => $package->fromPrice())->filter()->min();
    $uploadMb = rtrim(rtrim(number_format(config('advertising.max_upload_kb', 1024) / 1024, 1), '0'), '.');
    $fileTypes = 'JPG, PNG, WebP or GIF';

    $heroBullets = [
        'Book and pay online in a few minutes',
        'Checked and live within one working day',
        'Daily impressions and clicks, with a PDF report',
    ];

    $reach = [
        ['briefcase', 'People looking for work', 'Job seekers come here every day to read new vacancies, from school leavers and graduates to experienced professionals.'],
        ['building-2', 'Employers and recruiters', 'HR teams and business owners use the site to post vacancies and find candidates, and they see the same pages.'],
        ['target', 'A reader with a goal', 'Visitors arrive to act: to apply, to study, to earn more. Courses, finance, phones, data and services fit naturally beside that.'],
    ];

    $steps = [
        ['layout-template', 'Choose a format', 'Pick where your advert shows and how long it runs. The price is on the page, with nothing added later.'],
        ['upload-cloud', 'Send your advert', 'Upload artwork at the size shown, or type a headline and a line of text for a card. Add the link it opens.'],
        ['credit-card', $online ? 'Pay online' : 'Pay by transfer', $online ? 'Pay in US dollars with EcoCash, OneMoney, InnBucks or a bank card, through Paynow.' : 'We email an invoice with our bank details. Your booking is held while you pay.'],
        ['rocket', 'Go live and track it', 'We check the advert within one working day. Then your days start counting and your dashboard starts filling.'],
    ];

    $reporting = [
        ['eye', 'Impressions', 'Counted only when at least half of your advert was on screen for a full second.'],
        ['trending-up', 'Clicks and click rate', 'Every visit to your link, and what share of the people who saw the advert it was.'],
        ['calendar', 'Day by day', 'Figures for every day of the run, so you can see which days worked hardest.'],
        ['download', 'PDF report', 'A clean report to download and share with your team or your client, at any time.'],
    ];

    // A plain picture of where each shape sits on a page.
    $shapeLabel = ['leaderboard' => 'Across the top of the page', 'sidebar' => 'In the sidebar', 'native' => 'Between the job cards'];
    // Written out in full so Tailwind sees each class.
    $columns = match (min(3, $packages->count())) {
        3 => ['lg' => 'lg:grid-cols-3', 'sm' => 'sm:grid-cols-3'],
        2 => ['lg' => 'lg:grid-cols-2', 'sm' => 'sm:grid-cols-2'],
        default => ['lg' => 'mx-auto max-w-xl', 'sm' => ''],
    };
    $input = FormUi::INPUT;
    $label = 'mb-1.5 block text-sm font-semibold text-foreground';
    $problem = 'mt-1.5 text-xs font-medium text-destructive';
    $grid = 'background-image: linear-gradient(to right, rgba(120,170,255,0.10) 1px, transparent 1px), linear-gradient(to bottom, rgba(120,170,255,0.10) 1px, transparent 1px); background-size: 58px 58px; mask-image: radial-gradient(ellipse 85% 70% at 50% 0%, #000 30%, transparent 100%); -webkit-mask-image: radial-gradient(ellipse 85% 70% at 50% 0%, #000 30%, transparent 100%)';
@endphp

@section('content')
{{-- Hero --}}
<section class="relative overflow-hidden bg-ink text-white">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_100%_80%_at_50%_-10%,#12305c_0%,transparent_60%)]"></div>
        <div class="absolute inset-0 opacity-40" style="{{ $grid }}"></div>
        <div class="absolute -left-32 top-1/3 size-[560px] rounded-full bg-[#1a4a8a]/40 blur-3xl"></div>
        <div class="absolute -right-24 top-1/2 size-[520px] -translate-y-1/2 rounded-full bg-lime/10 blur-[90px]"></div>
    </div>

    <div class="relative mx-auto grid max-w-7xl gap-14 px-6 pb-20 pt-16 lg:grid-cols-2 lg:items-center lg:pb-24 lg:pt-20">
        <div>
            <span class="animate-fade-up inline-flex items-center gap-2 rounded-full border border-lime/30 bg-lime/10 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-lime">
                <x-icon name="megaphone" class="size-3.5" /> Advertise with us
            </span>

            <h1 class="animate-fade-up stagger-1 mt-6 font-display text-4xl font-semibold leading-[1.05] tracking-tight sm:text-5xl md:text-6xl">
                Put your brand in front of people <span class="text-lime">building their careers.</span>
            </h1>

            <p class="animate-fade-up stagger-2 mt-5 max-w-xl text-lg text-white/60">
                {{ $siteName }} is where job seekers and employers meet. Book a space beside the vacancies they read, pay online, and see exactly what it delivered.
            </p>

            <ul class="animate-fade-up stagger-3 mt-8 space-y-3">
                @foreach ($heroBullets as $bullet)
                    <li class="flex items-start gap-3 text-[15px] text-white/85">
                        <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-lime text-lime-foreground">
                            <x-icon name="check" class="size-3.5 stroke-3" />
                        </span>
                        {{ $bullet }}
                    </li>
                @endforeach
            </ul>

            <div class="animate-fade-up stagger-4 mt-9 flex flex-wrap items-center gap-3">
                @if ($packages->isNotEmpty())
                    <a href="#packages" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-7 py-4 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                        See formats and prices <x-icon name="arrow-right" />
                    </a>
                    <a href="#book" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/5 px-6 py-4 text-sm font-semibold text-white transition-colors hover:border-white/40 hover:bg-white/10">
                        Book now
                    </a>
                @elseif ($contactEmail)
                    <a href="mailto:{{ $contactEmail }}?subject={{ rawurlencode('Advertising on '.$siteName) }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-7 py-4 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                        <x-icon name="mail" /> Ask about advertising
                    </a>
                @endif
            </div>

            <p class="animate-fade-up stagger-4 mt-6 text-sm text-white/50">
                @if ($lowest)
                    From <span class="font-semibold text-white/80">{{ $money($lowest) }}</span>.
                @endif
                Already advertising? <a href="/advertiser" class="font-semibold text-lime underline-offset-4 hover:underline">Sign in to your dashboard</a>
            </p>
        </div>

        {{-- Where the three formats sit on a page --}}
        <div class="animate-fade-up stagger-3 relative mx-auto w-full max-w-lg lg:mx-0" aria-hidden="true">
            <div class="pointer-events-none absolute -inset-6 rounded-[2rem] bg-gradient-to-br from-lime/20 via-transparent to-[#1d6fe0]/20 blur-2xl"></div>
            <div class="relative overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-black/5">
                <div class="flex items-center gap-1.5 border-b border-ink/10 bg-ink/[0.03] px-4 py-3">
                    <span class="size-2.5 rounded-full bg-ink/15"></span>
                    <span class="size-2.5 rounded-full bg-ink/15"></span>
                    <span class="size-2.5 rounded-full bg-ink/15"></span>
                    <span class="ml-3 h-4 flex-1 rounded-full bg-ink/[0.06]"></span>
                </div>
                <div class="p-5">
                    <div class="flex h-12 items-center justify-center rounded-lg bg-lime text-[11px] font-bold uppercase tracking-widest text-lime-foreground">Top placement</div>
                    <div class="mt-4 grid grid-cols-[1fr_112px] gap-4">
                        <div class="space-y-3">
                            @foreach ([1, 2] as $row)
                                <div class="rounded-lg border border-ink/10 p-3">
                                    <div class="h-2 w-2/3 rounded-full bg-ink/70"></div>
                                    <div class="mt-2 h-1.5 w-1/2 rounded-full bg-ink/15"></div>
                                    <div class="mt-2 h-1.5 w-5/6 rounded-full bg-ink/10"></div>
                                </div>
                            @endforeach
                            <div class="rounded-lg border-2 border-[#1d6fe0] bg-[#1d6fe0]/[0.06] p-3">
                                <div class="flex items-center gap-2">
                                    <span class="size-6 rounded-md bg-[#1d6fe0]"></span>
                                    <span class="text-[10px] font-bold uppercase tracking-widest text-[#1d6fe0]">Card in the feed</span>
                                </div>
                                <div class="mt-2 h-1.5 w-4/5 rounded-full bg-[#1d6fe0]/30"></div>
                            </div>
                            <div class="rounded-lg border border-ink/10 p-3">
                                <div class="h-2 w-1/2 rounded-full bg-ink/70"></div>
                                <div class="mt-2 h-1.5 w-2/3 rounded-full bg-ink/15"></div>
                            </div>
                        </div>
                        <div class="space-y-3">
                            <div class="flex aspect-[6/5] items-center justify-center rounded-lg bg-ink p-2 text-center text-[10px] font-bold uppercase leading-tight tracking-widest text-lime">Side box</div>
                            <div class="space-y-1.5 rounded-lg border border-ink/10 p-3">
                                <div class="h-1.5 rounded-full bg-ink/15"></div>
                                <div class="h-1.5 w-2/3 rounded-full bg-ink/10"></div>
                                <div class="h-1.5 w-5/6 rounded-full bg-ink/10"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Audience and traffic --}}
<section id="audience" class="mx-auto max-w-7xl scroll-mt-24 px-6 py-24" aria-labelledby="audience-title">
    @include('pages.cv._heading', [
        'eyebrow' => 'The audience',
        'title' => 'Who sees <em class="text-brand not-italic">your advert.</em>',
        'subtitle' => $audienceNote ?: 'A focused audience of people looking for work and the employers hiring them, on a site built for Zimbabwe.',
        'id' => 'audience-title',
    ])

    @if ($figures !== [])
        <dl class="mt-12 grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
            @foreach ($figures as $i => $figure)
                <div class="animate-fade-up rounded-2xl border border-border/70 bg-card p-6 shadow-card" style="animation-delay: {{ $i * 60 }}ms">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-ink text-lime"><x-icon :name="$figure['icon']" class="size-5" /></span>
                    <dd class="mt-5 font-display text-4xl font-semibold tracking-tight text-foreground">{{ $figure['value'] }}</dd>
                    <dt class="mt-1 text-sm font-semibold text-foreground">{{ $figure['label'] }}</dt>
                    <p class="mt-1 text-xs text-muted-foreground">{{ $figure['source'] }}</p>
                </div>
            @endforeach
        </dl>
        <p class="mt-4 text-xs text-muted-foreground">These figures are counted by the site itself or read from its analytics. Nothing is estimated.</p>
    @endif

    <div class="mt-10 grid gap-4 md:grid-cols-3">
        @foreach ($reach as [$icon, $title, $body])
            <div class="rounded-2xl border border-border/70 bg-card p-7">
                <div class="flex size-11 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$icon" class="size-5" /></div>
                <h3 class="mt-5 text-lg font-semibold text-foreground">{{ $title }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $body }}</p>
            </div>
        @endforeach
    </div>
</section>

@if ($packages->isEmpty())
    {{-- Nothing on sale right now: no prices, no form, only a way to ask. --}}
    <section class="mx-auto max-w-3xl px-6 pb-24 text-center">
        <div class="rounded-2xl border border-border/70 bg-card p-10 shadow-card">
            <span class="mx-auto flex size-12 items-center justify-center rounded-xl bg-ink text-lime"><x-icon name="mail" class="size-6" /></span>
            <h2 class="mt-5 font-display text-2xl font-semibold tracking-tight text-foreground">Bookings open again soon</h2>
            <p class="mt-2 text-sm text-muted-foreground">
                Our packages are being updated. Email us and we will send you the formats and prices
                @if ($contactEmail)
                    : <a href="mailto:{{ $contactEmail }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ $contactEmail }}</a>
                @endif.
            </p>
        </div>
    </section>
@else
<div x-data="partnerBooking({{ Js::from($catalogue) }}, {{ Js::from($methods) }}, {{ Js::from($limits) }})">

    {{-- Formats and prices --}}
    <section id="packages" class="scroll-mt-24 overflow-x-clip border-y border-border/60 bg-surface py-24" aria-labelledby="packages-title">
        <div class="mx-auto max-w-7xl px-6">
            <div class="flex flex-wrap items-end justify-between gap-6">
                @include('pages.cv._heading', [
                    'eyebrow' => 'Formats and prices',
                    'title' => 'One flat price. <em class="text-brand not-italic">No surprises.</em>',
                    'subtitle' => 'You book a space for a number of days. The price covers every page it shows on, on computers and phones, in US dollars.',
                    'id' => 'packages-title',
                ])

                @if ($lengths->count() > 1)
                    <div class="rounded-2xl border border-border/70 bg-card p-1.5 shadow-card" role="group" aria-label="Length of run">
                        <div class="flex flex-wrap gap-1">
                            @foreach ($lengths as $length)
                                <button type="button" @click="days = {{ $length }}" :aria-pressed="days === {{ $length }}"
                                        class="rounded-xl px-4 py-2.5 text-sm font-semibold transition-colors {{ $length === $openDays ? 'bg-ink text-white' : 'text-muted-foreground hover:text-foreground' }}"
                                        :class="{ 'bg-ink text-white': days === {{ $length }}, 'text-muted-foreground hover:text-foreground': days !== {{ $length }} }">
                                    {{ $length }} days
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="mt-12 grid items-start gap-5 {{ $columns['lg'] }}">
                @foreach ($packages as $i => $package)
                    @php
                        $featured = $package->is_popular;
                        $code = e($package->code);
                        $full = $package->isFull();
                        $opening = $full ? $package->nextOpening() : null;
                        $shown = $package->priceFor($openDays) ?? $package->fromPrice();
                        $spec = $package->spec();
                        $pages = $package->pages();
                    @endphp
                    <div class="animate-fade-up relative flex flex-col rounded-2xl p-7 {{ $featured ? 'bg-ink text-white shadow-2xl lg:-mt-4 lg:pb-10 lg:pt-10' : 'border border-border/70 bg-card shadow-card' }}" style="animation-delay: {{ $i * 80 }}ms">
                        @if ($featured)
                            <div class="pointer-events-none absolute -right-10 -top-10 size-40 rounded-full bg-[#1d6fe0]/30 blur-2xl"></div>
                            <span class="absolute -top-3 left-7 rounded-full bg-lime px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-lime-foreground">Most popular</span>
                        @endif

                        <div class="relative flex flex-1 flex-col">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h3 class="text-sm font-semibold uppercase tracking-widest {{ $featured ? 'text-lime' : 'text-muted-foreground' }}">{{ $package->name }}</h3>
                                    @if ($package->tagline)
                                        <p class="mt-1 text-sm {{ $featured ? 'text-white/60' : 'text-muted-foreground' }}">{{ $package->tagline }}</p>
                                    @endif
                                </div>
                                {{-- Where it sits --}}
                                <div class="w-20 shrink-0 rounded-lg p-1.5 {{ $featured ? 'bg-white/10' : 'bg-surface' }}" aria-hidden="true">
                                    @if ($package->shape === 'leaderboard')
                                        <div class="h-2.5 rounded-sm bg-lime"></div>
                                        <div class="mt-1 space-y-1">
                                            <div class="h-1.5 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                            <div class="h-1.5 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                            <div class="h-1.5 w-2/3 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                        </div>
                                    @elseif ($package->shape === 'sidebar')
                                        <div class="grid grid-cols-[1fr_22px] gap-1">
                                            <div class="space-y-1">
                                                <div class="h-1.5 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                                <div class="h-1.5 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                                <div class="h-1.5 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                                <div class="h-1.5 w-2/3 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                            </div>
                                            <div class="h-5 rounded-sm bg-lime"></div>
                                        </div>
                                    @else
                                        <div class="space-y-1">
                                            <div class="h-1.5 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                            <div class="h-2.5 rounded-sm bg-lime"></div>
                                            <div class="h-1.5 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                            <div class="h-1.5 w-2/3 rounded-sm {{ $featured ? 'bg-white/20' : 'bg-foreground/10' }}"></div>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="mt-6 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                <span class="font-display text-5xl font-semibold tracking-tight {{ $featured ? 'text-white' : 'text-foreground' }}"
                                      x-text="priceLabel('{{ $code }}') || '{{ $money((int) $package->fromPrice()) }}'">{{ $money((int) $shown) }}</span>
                                <span class="text-sm {{ $featured ? 'text-white/50' : 'text-muted-foreground' }}"
                                      x-text="price('{{ $code }}') === null ? 'lowest price (not sold for ' + days + ' days)' : 'for ' + days + ' days'">for {{ $openDays }} days</span>
                            </div>
                            <div class="mt-2 flex min-h-6 flex-wrap items-center gap-2 text-sm {{ $featured ? 'text-white/60' : 'text-muted-foreground' }}">
                                <span x-text="perDay('{{ $code }}')">{{ $package->priceFor($openDays) ? $money((int) round($package->priceFor($openDays) / $openDays)).' a day' : '' }}</span>
                                <span x-show="saving('{{ $code }}') > 0" x-cloak
                                      class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $featured ? 'bg-lime text-lime-foreground' : 'bg-brand-soft text-brand' }}"
                                      x-text="'Save ' + saving('{{ $code }}') + '%'"></span>
                            </div>

                            @if ($package->description)
                                <p class="mt-5 text-sm leading-relaxed {{ $featured ? 'text-white/70' : 'text-muted-foreground' }}">{{ $package->description }}</p>
                            @endif

                            <ul class="mt-6 flex-1 space-y-3">
                                @foreach ((array) $package->features as $feature)
                                    <li class="flex items-start gap-2.5 text-sm {{ $featured ? 'text-white/85' : 'text-foreground' }}">
                                        <span class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full {{ $featured ? 'bg-lime text-lime-foreground' : 'bg-brand-soft text-brand' }}"><x-icon name="check" class="size-3 stroke-3" /></span>
                                        {{ $feature }}
                                    </li>
                                @endforeach
                            </ul>

                            <dl class="mt-6 space-y-2 border-t pt-5 text-xs {{ $featured ? 'border-white/10 text-white/60' : 'border-border/60 text-muted-foreground' }}">
                                @if ($pages !== [])
                                    <div class="flex gap-2">
                                        <dt class="w-20 shrink-0 font-semibold {{ $featured ? 'text-white/85' : 'text-foreground' }}">Shows on</dt>
                                        <dd>{{ implode(', ', $pages) }}</dd>
                                    </div>
                                @endif
                                <div class="flex gap-2">
                                    <dt class="w-20 shrink-0 font-semibold {{ $featured ? 'text-white/85' : 'text-foreground' }}">You send</dt>
                                    <dd>
                                        @if ($spec['text'])
                                            A headline and a line of text. Logo optional.
                                        @else
                                            {{ collect($spec['images'])->map(fn ($rule) => $rule['label'].' '.$rule['hint'])->implode(', ') }}
                                        @endif
                                    </dd>
                                </div>
                                @if ($package->slots)
                                    <div class="flex gap-2">
                                        <dt class="w-20 shrink-0 font-semibold {{ $featured ? 'text-white/85' : 'text-foreground' }}">Places</dt>
                                        <dd>{{ $package->slots }} {{ Str::plural('advertiser', $package->slots) }} at a time</dd>
                                    </div>
                                @endif
                            </dl>

                            @if ($full)
                                <div class="mt-7 rounded-xl border px-5 py-3.5 text-center text-sm font-semibold {{ $featured ? 'border-white/15 text-white/70' : 'border-border text-muted-foreground' }}">
                                    Fully booked{{ $opening ? ' until '.$opening->timezone(config('advertising.timezone', 'Africa/Harare'))->format('j F') : '' }}
                                </div>
                            @else
                                <button type="button" @click="choose('{{ $code }}')"
                                        class="mt-7 inline-flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-sm font-bold transition-all active:scale-[0.98] {{ $featured ? 'bg-lime text-lime-foreground shadow-lg hover:brightness-105' : 'border border-border bg-background text-foreground hover:border-brand hover:text-brand' }}">
                                    Book {{ $package->name }} <x-icon name="arrow-right" />
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Every price in one table: also what a visitor without scripts reads. --}}
            <div class="mt-12 overflow-hidden rounded-2xl border border-border/70 bg-card shadow-card">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[520px] text-left text-sm">
                        <caption class="border-b border-border/60 px-6 py-4 text-left text-sm font-semibold text-foreground">All prices, in US dollars</caption>
                        <thead>
                            <tr class="border-b border-border/60 text-xs uppercase tracking-widest text-muted-foreground">
                                <th scope="col" class="px-6 py-3 font-semibold">Format</th>
                                @foreach ($lengths as $length)
                                    <th scope="col" class="px-4 py-3 text-right font-semibold">{{ $length }} days</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/50">
                            @foreach ($packages as $package)
                                <tr>
                                    <th scope="row" class="px-6 py-3.5 font-semibold text-foreground">{{ $package->name }}</th>
                                    @foreach ($lengths as $length)
                                        <td class="px-4 py-3.5 text-right tabular-nums text-foreground">
                                            @if ($package->priceFor($length) !== null)
                                                {{ $money($package->priceFor($length)) }}
                                            @else
                                                <span class="text-muted-foreground/60">Not sold</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-muted-foreground">
                <span class="flex items-center gap-2"><x-icon name="shield-check" class="size-4 text-emerald-600" /> Your days start when the advert goes live, not when you book.</span>
                @if ($contactEmail)
                    <span>Need a longer run or an agency rate? <a href="mailto:{{ $contactEmail }}?subject={{ rawurlencode('Advertising on '.$siteName) }}" class="font-semibold text-brand underline-offset-4 hover:underline">Email us</a></span>
                @endif
            </div>
        </div>
    </section>

    {{-- How it works --}}
    <section id="process" class="mx-auto max-w-7xl scroll-mt-24 px-6 py-24" aria-labelledby="process-title">
        @include('pages.cv._heading', [
            'eyebrow' => 'How it works',
            'title' => 'Booked today, <em class="text-brand not-italic">live tomorrow.</em>',
            'subtitle' => 'Four steps, all of them on this page. No sales calls and no paperwork unless you want them.',
            'id' => 'process-title',
        ])
        <ol class="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            @foreach ($steps as $i => [$icon, $title, $body])
                <li class="animate-fade-up relative rounded-2xl border border-border/70 bg-card p-6" style="animation-delay: {{ $i * 80 }}ms">
                    <div class="flex items-center justify-between">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-ink text-lime"><x-icon :name="$icon" class="size-5" /></span>
                        <span class="font-mono text-xs font-semibold text-brand">0{{ $i + 1 }}</span>
                    </div>
                    <h3 class="mt-5 text-lg font-semibold text-foreground">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $body }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Requirements --}}
    <section id="requirements" class="scroll-mt-24 border-y border-border/60 bg-surface py-24" aria-labelledby="requirements-title">
        <div class="mx-auto max-w-7xl px-6">
            @include('pages.cv._heading', [
                'eyebrow' => 'Requirements',
                'title' => 'What we need <em class="text-brand not-italic">from you.</em>',
                'subtitle' => 'Send the artwork at these sizes and it goes live without a redesign. The booking form checks each file as you choose it.',
                'id' => 'requirements-title',
            ])

            <div class="mt-12 grid gap-5 lg:grid-cols-[1.35fr_1fr]">
                <div class="overflow-hidden rounded-2xl border border-border/70 bg-card shadow-card">
                    <div class="flex items-center gap-3 border-b border-border/60 px-6 py-5">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-ink text-lime"><x-icon name="image-plus" class="size-5" /></span>
                        <div>
                            <h3 class="font-display text-lg font-semibold tracking-tight text-foreground">Artwork sizes</h3>
                            <p class="text-xs text-muted-foreground">{{ $fileTypes }}, up to {{ $uploadMb }} MB each</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[480px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-border/60 text-xs uppercase tracking-widest text-muted-foreground">
                                    <th scope="col" class="px-6 py-3 font-semibold">Format</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">What to send</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Size</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/50">
                                @foreach ($packages as $package)
                                    @php $spec = $package->spec(); @endphp
                                    @if ($spec['text'])
                                        <tr>
                                            <th scope="row" class="px-6 py-3.5 align-top font-semibold text-foreground">{{ $package->name }}</th>
                                            <td class="px-4 py-3.5 align-top text-foreground">Headline, text and button label</td>
                                            <td class="px-4 py-3.5 align-top text-muted-foreground">Up to {{ CreativeSpec::HEADLINE_MAX }}, {{ CreativeSpec::BODY_MAX }} and {{ CreativeSpec::CTA_MAX }} characters</td>
                                        </tr>
                                    @endif
                                    @foreach ($spec['images'] as $rule)
                                        <tr>
                                            <th scope="row" class="px-6 py-3.5 align-top font-semibold text-foreground">{{ ! $spec['text'] && $loop->first ? $package->name : '' }}<span class="sr-only">{{ $spec['text'] || ! $loop->first ? $package->name : '' }}</span></th>
                                            <td class="px-4 py-3.5 align-top text-foreground">{{ $rule['label'] }}{{ $rule['required'] ? '' : ' (optional)' }}</td>
                                            <td class="px-4 py-3.5 align-top tabular-nums text-muted-foreground">{{ $rule['hint'] }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <ul class="space-y-2 border-t border-border/60 px-6 py-5 text-sm text-muted-foreground">
                        <li class="flex items-start gap-2.5"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-brand" /> A sharper copy of the same shape is welcome, up to three times the size shown (for example 1456 x 180 px for the wide one).</li>
                        <li class="flex items-start gap-2.5"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-brand" /> Every advert needs the web address it opens: your website, a landing page or a WhatsApp link.</li>
                        <li class="flex items-start gap-2.5"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-brand" /> No designer? Choose a format that needs no artwork, or tell us in the booking notes and we will help.</li>
                    </ul>
                </div>

                <div class="rounded-2xl border border-border/70 bg-card p-7 shadow-card">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-ink text-lime"><x-icon name="shield-check" class="size-5" /></span>
                        <div>
                            <h3 class="font-display text-lg font-semibold tracking-tight text-foreground">Advertising rules</h3>
                            <p class="text-xs text-muted-foreground">Every advert is checked against these before it shows</p>
                        </div>
                    </div>
                    <ul class="mt-6 space-y-4">
                        @foreach (AdvertiseContent::rules() as [$icon, $rule])
                            <li class="flex items-start gap-3 text-sm leading-relaxed text-foreground">
                                <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand"><x-icon :name="$icon" class="size-4" /></span>
                                {{ $rule }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>

    {{-- Reporting --}}
    <section id="reporting" class="mx-auto max-w-7xl scroll-mt-24 px-6 py-24" aria-labelledby="reporting-title">
        <div class="grid gap-12 lg:grid-cols-2 lg:items-center">
            <div>
                @include('pages.cv._heading', [
                    'eyebrow' => 'Your dashboard',
                    'title' => 'See exactly what <em class="text-brand not-italic">you paid for.</em>',
                    'subtitle' => 'Every booking comes with a sign-in. Watch the figures during the run and download a report whenever you need one.',
                    'id' => 'reporting-title',
                ])
                <ul class="mt-8 grid gap-5 sm:grid-cols-2">
                    @foreach ($reporting as [$icon, $title, $body])
                        <li class="flex items-start gap-3">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$icon" class="size-5" /></span>
                            <div>
                                <h3 class="text-sm font-semibold text-foreground">{{ $title }}</h3>
                                <p class="mt-1 text-sm leading-relaxed text-muted-foreground">{{ $body }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <a href="/advertiser" class="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-brand underline-offset-4 hover:underline">
                    Already advertising? Open your dashboard <x-icon name="arrow-right" />
                </a>
            </div>

            {{-- A picture of the report's layout. The figures are examples and say so. --}}
            <figure class="relative mx-auto w-full max-w-lg">
                <div class="pointer-events-none absolute -inset-4 rounded-[2rem] bg-gradient-to-br from-brand-soft via-transparent to-lime/20 blur-2xl" aria-hidden="true"></div>
                <div class="relative rounded-2xl border border-border/70 bg-card p-6 shadow-[var(--shadow-lift)]" aria-hidden="true">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <div class="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">Performance report</div>
                            <div class="mt-1 font-display text-lg font-semibold tracking-tight text-foreground">Your business, 30 days</div>
                        </div>
                        <span class="rounded-full border border-border bg-surface px-2.5 py-1 text-[10px] font-bold uppercase tracking-widest text-muted-foreground">Example</span>
                    </div>
                    <div class="mt-5 grid grid-cols-3 gap-3">
                        @foreach ([['Impressions', '18,420'], ['Clicks', '312'], ['Click rate', '1.69%']] as [$name, $value])
                            <div class="rounded-xl bg-surface p-3">
                                <div class="text-[11px] text-muted-foreground">{{ $name }}</div>
                                <div class="mt-1 font-display text-xl font-semibold tracking-tight text-foreground">{{ $value }}</div>
                            </div>
                        @endforeach
                    </div>
                    @foreach ([['Impressions a day', '#257de0', [52, 61, 58, 70, 66, 40, 36, 63, 72, 78, 74, 81, 48, 44, 69, 77, 85, 80, 88, 52, 47, 76, 83, 90, 86, 94, 58, 51, 82, 100]], ['Clicks a day', '#f47230', [40, 55, 48, 62, 70, 30, 25, 58, 66, 80, 72, 76, 38, 35, 60, 74, 82, 70, 90, 44, 36, 68, 78, 92, 84, 100, 50, 42, 75, 88]]] as [$name, $colour, $bars])
                        <div class="mt-5">
                            <div class="flex items-center gap-2 text-[11px] font-semibold text-muted-foreground">
                                <span class="size-2 rounded-sm" style="background: {{ $colour }}"></span> {{ $name }}
                            </div>
                            <div class="mt-2 flex h-16 items-end gap-[3px] border-b border-border">
                                @foreach ($bars as $height)
                                    <span class="flex-1 rounded-t-[3px]" style="height: {{ $height }}%; background: {{ $colour }}"></span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <figcaption class="relative mt-3 text-center text-xs text-muted-foreground">An example of the report layout. The figures are for illustration, not a forecast.</figcaption>
            </figure>
        </div>
    </section>

    {{-- Booking form --}}
    <section id="book" class="scroll-mt-20 border-y border-border/60 bg-surface py-24" aria-labelledby="book-title">
        <div class="mx-auto max-w-7xl px-6">
            @include('pages.cv._heading', [
                'eyebrow' => 'Book your space',
                'title' => 'Book it <em class="text-brand not-italic">in four steps.</em>',
                'subtitle' => 'Nothing shows on the site until we have checked it, and your days only start counting when it does.',
                'id' => 'book-title',
            ])

            <div class="mt-12 grid gap-6 lg:grid-cols-[1fr_340px] lg:items-start">
                <form x-ref="form" @submit.prevent="step < 4 ? next() : submit()" novalidate class="scroll-mt-24 rounded-2xl border border-border/70 bg-card shadow-card" aria-label="Book an advertising space">
                    {{-- Progress --}}
                    <ol class="grid grid-cols-4 border-b border-border/60">
                        @foreach (['Format', 'Your advert', 'Your details', 'Payment'] as $i => $name)
                            <li>
                                <button type="button" @click="jump({{ $i + 1 }})" :aria-current="step === {{ $i + 1 }} ? 'step' : null" :disabled="step <= {{ $i + 1 }}"
                                        class="flex w-full flex-col items-center gap-2 px-2 py-4 text-center sm:flex-row sm:justify-center sm:gap-3 sm:px-4 sm:py-5">
                                    <span class="flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold transition-colors {{ $i === 0 ? 'bg-ink text-white' : 'bg-surface text-muted-foreground' }}"
                                          :class="{ 'bg-ink text-white': step === {{ $i + 1 }}, 'bg-lime text-lime-foreground': step > {{ $i + 1 }}, 'bg-surface text-muted-foreground': step < {{ $i + 1 }} }">
                                        <span x-show="step <= {{ $i + 1 }}">{{ $i + 1 }}</span>
                                        <span x-show="step > {{ $i + 1 }}" x-cloak><x-icon name="check" class="size-3.5 stroke-3" /></span>
                                    </span>
                                    <span class="text-xs font-semibold sm:text-sm {{ $i === 0 ? 'text-foreground' : 'text-muted-foreground' }}"
                                          :class="{ 'text-foreground': step >= {{ $i + 1 }}, 'text-muted-foreground': step < {{ $i + 1 }} }">{{ $name }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ol>

                    <div class="p-6 sm:p-8">
                        {{-- Step 1: format, length, start --}}
                        <div x-show="step === 1" class="space-y-8">
                            <fieldset>
                                <legend class="{{ $label }}">Format</legend>
                                <div class="grid gap-3 {{ $columns['sm'] }}">
                                    @foreach ($catalogue as $item)
                                        @php $code = e($item['code']); @endphp
                                        <button type="button" @click="pick('{{ $code }}')" :aria-pressed="pkg === '{{ $code }}'" @disabled($item['full'])
                                                class="rounded-xl border bg-background p-4 text-left transition disabled:cursor-not-allowed disabled:opacity-50"
                                                :class="pkg === '{{ $code }}' ? 'border-brand ring-4 ring-brand/10' : 'border-border hover:border-foreground/25'">
                                            <span class="block text-sm font-semibold text-foreground">{{ $item['name'] }}</span>
                                            <span class="mt-1 block text-xs text-muted-foreground">
                                                @if ($item['full'])
                                                    Fully booked
                                                @else
                                                    {{ $shapeLabel[$packages->firstWhere('code', $item['code'])->shape] ?? '' }}
                                                @endif
                                            </span>
                                            @unless ($item['full'])
                                                <span class="mt-2 block text-xs font-semibold text-brand">From {{ $money(min($item['prices'])) }}</span>
                                            @endunless
                                        </button>
                                    @endforeach
                                </div>
                                <p x-show="errors.package" x-cloak x-text="errors.package" role="alert" class="{{ $problem }}"></p>
                            </fieldset>

                            <fieldset>
                                <legend class="{{ $label }}">Length of run</legend>
                                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                    <template x-for="length in currentLengths" :key="pkg + length">
                                        <button type="button" @click="days = length" :aria-pressed="days === length"
                                                class="rounded-xl border bg-background p-4 text-left transition"
                                                :class="days === length ? 'border-brand ring-4 ring-brand/10' : 'border-border hover:border-foreground/25'">
                                            <span class="block text-sm font-semibold text-foreground" x-text="length + ' days'"></span>
                                            <span class="mt-1 block font-display text-xl font-semibold tracking-tight text-foreground" x-text="priceLabel(pkg, length)"></span>
                                            <span class="mt-1 block text-xs text-muted-foreground" x-text="perDay(pkg, length)"></span>
                                            <span x-show="saving(pkg, length) > 0" class="mt-2 inline-block rounded-full bg-brand-soft px-2 py-0.5 text-[11px] font-bold text-brand" x-text="'Save ' + saving(pkg, length) + '%'"></span>
                                        </button>
                                    </template>
                                </div>
                            </fieldset>

                            <fieldset>
                                <legend class="{{ $label }}">When should it start?</legend>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-background p-4 transition" :class="startMode === 'asap' ? 'border-brand ring-4 ring-brand/10' : 'border-border hover:border-foreground/25'">
                                        <input type="radio" name="start-mode" value="asap" x-model="startMode" class="mt-0.5 size-4 accent-[var(--color-brand)]">
                                        <span>
                                            <span class="block text-sm font-semibold text-foreground">As soon as it is approved</span>
                                            <span class="mt-0.5 block text-xs text-muted-foreground">Usually within one working day of payment</span>
                                        </span>
                                    </label>
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-background p-4 transition" :class="startMode === 'date' ? 'border-brand ring-4 ring-brand/10' : 'border-border hover:border-foreground/25'">
                                        <input type="radio" name="start-mode" value="date" x-model="startMode" class="mt-0.5 size-4 accent-[var(--color-brand)]">
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-semibold text-foreground">On a date I choose</span>
                                            <span class="mt-0.5 block text-xs text-muted-foreground">For a launch, an intake or an event</span>
                                            <input type="date" x-show="startMode === 'date'" x-cloak x-model="start" :min="limits.today" :max="limits.latest" aria-label="Start date"
                                                   :aria-invalid="errors.start_date ? 'true' : null" class="{{ $input }} mt-3">
                                        </span>
                                    </label>
                                </div>
                                <p x-show="errors.start_date" x-cloak x-text="errors.start_date" role="alert" class="{{ $problem }}"></p>
                            </fieldset>
                        </div>

                        {{-- Step 2: the advert itself --}}
                        <div x-show="step === 2" x-cloak class="space-y-7">
                            <div x-show="imageFields.length" class="grid gap-5" :class="imageFields.length > 1 && 'sm:grid-cols-2'">
                                <template x-for="item in imageFields" :key="pkg + ':' + item.field">
                                    <div>
                                        <div class="mb-1.5 flex items-baseline justify-between gap-3">
                                            <span class="text-sm font-semibold text-foreground" x-text="item.rule.label + (item.rule.required ? '' : ' (optional)')"></span>
                                            <span class="text-xs tabular-nums text-muted-foreground" x-text="item.rule.hint"></span>
                                        </div>
                                        <label class="flex min-h-40 cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed bg-background p-4 text-center transition hover:border-brand/60"
                                               :class="(files[item.field]?.error || errors[item.field]) ? 'border-destructive/60' : (files[item.field]?.file ? 'border-brand/50' : 'border-border')">
                                            <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif" @change="pickFile(item.field, item.rule, $event)"
                                                   :aria-label="'Upload ' + item.rule.label">
                                            <template x-if="files[item.field]?.url">
                                                <img :src="files[item.field].url" alt="" class="max-h-44 max-w-full rounded-md object-contain">
                                            </template>
                                            <template x-if="!files[item.field]?.url">
                                                <span class="flex flex-col items-center gap-2">
                                                    <span class="flex size-10 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon name="upload-cloud" class="size-5" /></span>
                                                    <span class="text-sm font-semibold text-foreground">Choose a file</span>
                                                    <span class="text-xs text-muted-foreground">{{ $fileTypes }}, up to {{ $uploadMb }} MB</span>
                                                </span>
                                            </template>
                                        </label>
                                        <div x-show="files[item.field]?.file" class="mt-2 flex items-center justify-between gap-3 text-xs text-muted-foreground">
                                            <span class="truncate"><span x-text="files[item.field]?.name"></span> (<span x-text="files[item.field]?.width + ' x ' + files[item.field]?.height + ' px'"></span>)</span>
                                            <button type="button" @click="clearFile(item.field)" class="shrink-0 font-semibold text-foreground underline-offset-4 hover:text-brand hover:underline">Remove</button>
                                        </div>
                                        <p x-show="files[item.field]?.error || errors[item.field]" x-text="files[item.field]?.error || errors[item.field]" role="alert" class="{{ $problem }}"></p>
                                    </div>
                                </template>
                            </div>

                            <div x-show="current?.text" class="grid gap-6 lg:grid-cols-2">
                                <div class="space-y-5">
                                    <div>
                                        <div class="mb-1.5 flex items-baseline justify-between gap-3">
                                            <label for="book-headline" class="text-sm font-semibold text-foreground">Headline</label>
                                            <span class="text-xs tabular-nums text-muted-foreground" x-text="headline.length + ' / ' + limits.headline"></span>
                                        </div>
                                        <input id="book-headline" x-model="headline" maxlength="{{ $limits['headline'] }}" placeholder="Study accounting part time, from $40 a month"
                                               :aria-invalid="errors.headline ? 'true' : null" class="{{ $input }}">
                                        <p x-show="errors.headline" x-cloak x-text="errors.headline" role="alert" class="{{ $problem }}"></p>
                                    </div>
                                    <div>
                                        <div class="mb-1.5 flex items-baseline justify-between gap-3">
                                            <label for="book-body" class="text-sm font-semibold text-foreground">Text <span class="font-normal text-muted-foreground">(optional)</span></label>
                                            <span class="text-xs tabular-nums text-muted-foreground" x-text="body.length + ' / ' + limits.body"></span>
                                        </div>
                                        <textarea id="book-body" x-model="body" maxlength="{{ $limits['body'] }}" rows="3" placeholder="One or two sentences on what you offer and why it matters to someone looking for work."
                                                  :aria-invalid="errors.body ? 'true' : null" class="{{ $input }}"></textarea>
                                        <p x-show="errors.body" x-cloak x-text="errors.body" role="alert" class="{{ $problem }}"></p>
                                    </div>
                                    <div>
                                        <div class="mb-1.5 flex items-baseline justify-between gap-3">
                                            <label for="book-cta" class="text-sm font-semibold text-foreground">Button label <span class="font-normal text-muted-foreground">(optional)</span></label>
                                            <span class="text-xs tabular-nums text-muted-foreground" x-text="cta.length + ' / ' + limits.cta"></span>
                                        </div>
                                        <input id="book-cta" x-model="cta" maxlength="{{ $limits['cta'] }}" placeholder="Learn more"
                                               :aria-invalid="errors.cta ? 'true' : null" class="{{ $input }}">
                                        <p x-show="errors.cta" x-cloak x-text="errors.cta" role="alert" class="{{ $problem }}"></p>
                                    </div>
                                </div>

                                <div>
                                    <span class="{{ $label }}">How it will look</span>
                                    <div class="rounded-xl border border-border bg-background p-4">
                                        <div class="flex items-start gap-3">
                                            <template x-if="files.image?.url">
                                                <img :src="files.image.url" alt="" class="size-12 shrink-0 rounded-lg border border-border object-contain">
                                            </template>
                                            <template x-if="!files.image?.url">
                                                <span class="flex size-12 shrink-0 items-center justify-center rounded-lg bg-ink font-display text-sm font-bold text-lime" x-text="(company || 'A').trim().charAt(0).toUpperCase()"></span>
                                            </template>
                                            <div class="min-w-0 flex-1">
                                                <div class="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground">Promoted</div>
                                                <div class="mt-1 break-words text-sm font-semibold text-foreground" x-text="headline || 'Your headline shows here'"></div>
                                                <div class="mt-1 break-words text-xs leading-relaxed text-muted-foreground" x-show="body" x-text="body"></div>
                                                <span class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-ink px-3 py-1.5 text-xs font-semibold text-white">
                                                    <span x-text="cta || 'Learn more'"></span> <x-icon name="arrow-right" class="size-3.5" />
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="mt-2 text-xs text-muted-foreground">A preview of the wording. The live card follows the page it sits in.</p>
                                </div>
                            </div>

                            <div>
                                <label for="book-url" class="{{ $label }}">Where should it link to?</label>
                                <input id="book-url" type="url" inputmode="url" x-model="targetUrl" placeholder="https://www.yourbusiness.co.zw/offer" autocomplete="url"
                                       :aria-invalid="errors.target_url ? 'true' : null" class="{{ $input }}">
                                <p x-show="errors.target_url" x-cloak x-text="errors.target_url" role="alert" class="{{ $problem }}"></p>
                                <p class="mt-1.5 text-xs text-muted-foreground">Your website, a landing page, or a WhatsApp link such as https://wa.me/263771234567</p>
                            </div>
                        </div>

                        {{-- Step 3: who is booking --}}
                        <div x-show="step === 3" x-cloak class="space-y-5">
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div>
                                    <label for="book-company" class="{{ $label }}">Business name</label>
                                    <input id="book-company" x-model="company" maxlength="120" autocomplete="organization" :aria-invalid="errors.company ? 'true' : null" class="{{ $input }}">
                                    <p x-show="errors.company" x-cloak x-text="errors.company" role="alert" class="{{ $problem }}"></p>
                                </div>
                                <div>
                                    <label for="book-contact" class="{{ $label }}">Your name</label>
                                    <input id="book-contact" x-model="contactName" maxlength="120" autocomplete="name" :aria-invalid="errors.contact_name ? 'true' : null" class="{{ $input }}">
                                    <p x-show="errors.contact_name" x-cloak x-text="errors.contact_name" role="alert" class="{{ $problem }}"></p>
                                </div>
                            </div>
                            <div>
                                <label for="book-phone" class="{{ $label }}">Phone or WhatsApp <span class="font-normal text-muted-foreground">(optional)</span></label>
                                <input id="book-phone" type="tel" x-model="phone" maxlength="32" autocomplete="tel" placeholder="0771234567" :aria-invalid="errors.phone ? 'true' : null" class="{{ $input }}">
                                <p x-show="errors.phone" x-cloak x-text="errors.phone" role="alert" class="{{ $problem }}"></p>
                            </div>

                            <div x-show="signedIn" x-cloak class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-surface px-4 py-3 text-sm">
                                <span class="text-muted-foreground">Booking as <span class="font-semibold text-foreground" x-text="$store.account.user?.email"></span></span>
                                <button type="button" @click="$store.account.signOut()" class="font-semibold text-brand underline-offset-4 hover:underline">Use another account</button>
                            </div>

                            <div x-show="!signedIn" class="rounded-xl border border-border bg-surface p-5">
                                <h3 class="flex items-center gap-2 text-sm font-semibold text-foreground"><x-icon name="lock" class="size-4 text-brand" /> Your dashboard sign-in</h3>
                                <p class="mt-1 text-xs text-muted-foreground">You use this to see your figures and download reports. Already have an account with us? Enter its email and password.</p>
                                <div class="mt-4 grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <label for="book-email" class="{{ $label }}">Email address</label>
                                        <input id="book-email" type="email" x-model="email" maxlength="255" autocomplete="email" :aria-invalid="errors.email ? 'true' : null" class="{{ $input }}">
                                        <p x-show="errors.email" x-cloak x-text="errors.email" role="alert" class="{{ $problem }}"></p>
                                    </div>
                                    <div>
                                        <label for="book-password" class="{{ $label }}">Password</label>
                                        <input id="book-password" type="password" x-model="password" maxlength="255" autocomplete="new-password" :aria-invalid="errors.password ? 'true' : null" class="{{ $input }}">
                                        <p x-show="errors.password" x-cloak x-text="errors.password" role="alert" class="{{ $problem }}"></p>
                                        <p x-show="!errors.password" class="mt-1.5 text-xs text-muted-foreground">At least 8 characters</p>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label for="book-notes" class="{{ $label }}">Anything we should know? <span class="font-normal text-muted-foreground">(optional)</span></label>
                                <textarea id="book-notes" x-model="notes" maxlength="2000" rows="3" placeholder="For example: we need an invoice in the company name, or we would like help with the artwork." class="{{ $input }}"></textarea>
                            </div>
                        </div>

                        {{-- Step 4: payment --}}
                        <div x-show="step === 4" x-cloak class="space-y-7">
                            <fieldset>
                                <legend class="{{ $label }}">How would you like to pay?</legend>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach ($methods as $option)
                                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border bg-background p-4 transition"
                                               :class="method === '{{ $option['value'] }}' ? 'border-brand ring-4 ring-brand/10' : 'border-border hover:border-foreground/25'">
                                            <input type="radio" name="pay-method" value="{{ $option['value'] }}" x-model="method" class="size-4 accent-[var(--color-brand)]">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-surface text-foreground">
                                                <x-icon :name="$option['value'] === 'transfer' ? 'landmark' : ($option['mobile'] ? 'smartphone' : 'credit-card')" class="size-4" />
                                            </span>
                                            <span class="text-sm font-semibold text-foreground">{{ $option['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <p x-show="errors.method" x-cloak x-text="errors.method" role="alert" class="{{ $problem }}"></p>
                            </fieldset>

                            <div x-show="mobile" x-cloak>
                                <label for="book-pay-phone" class="{{ $label }}">Mobile money number to charge</label>
                                <input id="book-pay-phone" type="tel" x-model="payPhone" maxlength="32" placeholder="0771234567" autocomplete="tel" :aria-invalid="errors.pay_phone ? 'true' : null" class="{{ $input }} sm:max-w-xs">
                                <p x-show="errors.pay_phone" x-cloak x-text="errors.pay_phone" role="alert" class="{{ $problem }}"></p>
                                <p class="mt-1.5 text-xs text-muted-foreground">A prompt is sent to this phone. Approve it with your PIN.</p>
                            </div>

                            <p x-show="transfer" x-cloak class="flex items-start gap-2.5 rounded-xl border border-border bg-surface px-4 py-3 text-sm text-muted-foreground">
                                <x-icon name="info" class="mt-0.5 size-4 shrink-0 text-brand" />
                                We email you an invoice with our bank details. Your booking is held, and the advert goes live once the payment arrives and the artwork is approved.
                            </p>

                            <div>
                                <label class="flex cursor-pointer items-start gap-3 text-sm text-foreground">
                                    <input type="checkbox" x-model="terms" class="mt-0.5 size-4 rounded accent-[var(--color-brand)]" :aria-invalid="errors.terms ? 'true' : null">
                                    <span>I confirm this advert follows the <a href="#requirements" class="font-semibold text-brand underline-offset-4 hover:underline">advertising rules</a>, and that I may use the artwork and the names in it.</span>
                                </label>
                                <p x-show="errors.terms" x-cloak x-text="errors.terms" role="alert" class="{{ $problem }}"></p>
                            </div>
                        </div>

                        <p x-show="error" x-cloak x-text="error" role="alert" class="mt-6 rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm font-medium text-destructive"></p>

                        <div class="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-6">
                            <button type="button" @click="back()" x-show="step > 1" x-cloak :disabled="busy" class="{{ FormUi::SECONDARY }}">
                                <x-icon name="chevron-left" /> Back
                            </button>
                            <span x-show="step === 1" class="text-xs text-muted-foreground">Step 1 of 4</span>

                            <button type="submit" x-show="step < 4" class="{{ FormUi::PRIMARY }} px-6 py-3">
                                Continue <x-icon name="arrow-right" />
                            </button>
                            <button type="submit" x-show="step === 4" x-cloak :disabled="busy" class="{{ FormUi::PRIMARY }} px-6 py-3">
                                <span x-show="busy"><x-icon name="loader-2" class="animate-spin" /></span>
                                <span x-text="busy ? 'Sending your booking...' : (transfer ? 'Book and get payment details' : 'Pay ' + total + ' and book')">Book</span>
                            </button>
                        </div>
                    </div>
                </form>

                {{-- Summary --}}
                <aside class="rounded-2xl bg-ink p-7 text-white shadow-2xl lg:sticky lg:top-24" aria-label="Your booking">
                    <h3 class="text-xs font-semibold uppercase tracking-widest text-lime">Your booking</h3>
                    <dl class="mt-5 space-y-4 text-sm">
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="text-white/50">Format</dt>
                            <dd class="text-right font-semibold" x-text="current?.name">{{ $catalogue[0]['name'] ?? '' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="text-white/50">Runs for</dt>
                            <dd class="text-right font-semibold" x-text="days + ' days'">{{ $openDays }} days</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="text-white/50">Starts</dt>
                            <dd class="text-right font-semibold" x-text="startLabel">As soon as it is approved</dd>
                        </div>
                    </dl>
                    <div class="mt-6 flex items-baseline justify-between gap-4 border-t border-white/10 pt-5">
                        <span class="text-sm text-white/50">Total</span>
                        <span class="font-display text-4xl font-semibold tracking-tight" x-text="total"></span>
                    </div>
                    <p class="mt-1 text-right text-xs text-white/40" x-text="perDay(pkg)"></p>

                    <ul class="mt-6 space-y-3 border-t border-white/10 pt-5 text-sm text-white/70">
                        <li class="flex items-start gap-2.5"><x-icon name="shield-check" class="mt-0.5 size-4 shrink-0 text-lime" /> Checked by a person before it shows</li>
                        <li class="flex items-start gap-2.5"><x-icon name="clock" class="mt-0.5 size-4 shrink-0 text-lime" /> Days count from the moment it goes live</li>
                        <li class="flex items-start gap-2.5"><x-icon name="bar-chart-3" class="mt-0.5 size-4 shrink-0 text-lime" /> Dashboard and PDF report included</li>
                        @if ($online)
                            <li class="flex items-start gap-2.5"><x-icon name="lock" class="mt-0.5 size-4 shrink-0 text-lime" /> Secure payment by Paynow</li>
                        @endif
                    </ul>
                </aside>
            </div>
        </div>
    </section>
</div>
@endif

{{-- FAQ: every answer is in the HTML; the script only collapses them. --}}
<section id="questions" class="mx-auto max-w-3xl scroll-mt-24 px-6 py-24" aria-labelledby="questions-title">
    @include('pages.cv._heading', [
        'eyebrow' => 'Questions',
        'title' => 'Before you <em class="text-brand not-italic">book.</em>',
        'subtitle' => 'The things businesses ask us most often.',
        'id' => 'questions-title',
    ])
    <div class="mt-10 divide-y divide-border/60 rounded-2xl border border-border/70 bg-card" x-data="{ open: 0 }">
        @foreach ($faqs as $i => [$question, $answer])
            <div>
                <h3>
                    <button type="button" @click="open = open === {{ $i }} ? null : {{ $i }}" :aria-expanded="open === {{ $i }}" aria-controls="question-{{ $i }}"
                            class="flex w-full items-center justify-between gap-4 px-6 py-5 text-left">
                        <span class="text-[15px] font-semibold text-foreground">{{ $question }}</span>
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-surface text-foreground">
                            <span x-show="open !== {{ $i }}" @if ($i === 0) x-cloak @endif><x-icon name="plus" /></span>
                            <span x-show="open === {{ $i }}" @if ($i !== 0) x-cloak @endif><x-icon name="minus" /></span>
                        </span>
                    </button>
                </h3>
                <p id="question-{{ $i }}" x-show="open === {{ $i }}" @if ($i !== 0) x-cloak @endif class="px-6 pb-5 text-sm leading-relaxed text-muted-foreground">{{ $answer }}</p>
            </div>
        @endforeach
    </div>
</section>

{{-- Talk to a person --}}
@if ($contactEmail)
    <section class="mx-auto max-w-7xl px-6 pb-24">
        <div class="relative overflow-hidden rounded-3xl bg-ink px-8 py-14 text-white md:px-14">
            <div class="pointer-events-none absolute -right-24 -top-24 size-96 rounded-full bg-[#1d6fe0]/30 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -left-24 bottom-0 size-80 rounded-full bg-lime/15 blur-3xl" aria-hidden="true"></div>
            <div class="relative flex flex-wrap items-center justify-between gap-8">
                <div class="max-w-xl">
                    <h2 class="font-display text-3xl font-semibold tracking-tight md:text-4xl">Planning something bigger?</h2>
                    <p class="mt-3 text-white/60">Longer runs, several formats at once, agency bookings or a campaign across the whole site: tell us what you have in mind and we will put a plan together.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <a href="mailto:{{ $contactEmail }}?subject={{ rawurlencode('Advertising on '.$siteName) }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3.5 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                        <x-icon name="mail" /> {{ $contactEmail }}
                    </a>
                    @if (config('site.contact_phone'))
                        <a href="tel:{{ preg_replace('/[^\d+]/', '', (string) config('site.contact_phone')) }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/5 px-6 py-3.5 text-sm font-semibold text-white transition-colors hover:border-white/40 hover:bg-white/10">
                            <x-icon name="phone" /> {{ config('site.contact_phone') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endif
@endsection
