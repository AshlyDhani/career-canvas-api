@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/cv.js')
@endpush

@php
    // Prices come from the same config the API charges from, so the page can
    // never advertise a figure the checkout does not honour.
    $money = fn (int $cents) => '$'.($cents % 100 === 0 ? number_format($cents / 100) : number_format($cents / 100, 2));
    $prices = collect((array) config('monetization.cv_packages'))->map(fn ($cents) => $money((int) $cents));
    $fromPrice = $prices->isNotEmpty() ? $money((int) min((array) config('monetization.cv_packages'))) : '$10';

    $heroBullets = [
        'ATS-optimised so recruiters actually see you',
        'Build it free yourself, or hand it to an expert',
        'Ready to apply the same day you start',
    ];

    $builderPoints = [
        'Guided step-by-step editor',
        'Live preview as you type',
        'ATS-safe layouts that pass the screen',
        'Free templates and PDF download',
    ];
    $writingPoints = [
        'Written from scratch by a human expert',
        'Achievements rewritten to sell you',
        'Matching cover letter and LinkedIn',
        'First draft back in 48 hours',
    ];

    // false = not included, true = included, string = included with a qualifier.
    $builderFeatures = [
        ['Guided section-by-section editor', true, true],
        ['Live preview while you type', true, true],
        ['ATS-safe formatting check', true, true],
        ['Saved CVs', '1 CV', 'Unlimited'],
        ['Templates', '3 basic', 'All 12 premium'],
        ['PDF download', 'With watermark', 'Clean, unlimited'],
        ['Word (.docx) export', false, true],
        ['AI wording suggestions', false, true],
        ['Cover letter builder', false, true],
        ['Tailor a CV per job application', false, true],
        ['Expert review before you send', false, true],
    ];

    $included = [
        ['target', 'ATS-beating structure', "Formatted and keyword-mapped to the exact role you're chasing, so screening software ranks you at the top of the pile."],
        ['pen-line', 'Achievement-led writing', "We replace vague duties with quantified wins: the difference between 'managed a team' and 'grew a team of 8, cutting churn 22%'."],
        ['sparkles', 'Recruiter-grade design', "Clean, modern, one- or two-page layouts that read beautifully on screen and print, never a template you've seen before."],
        ['send', 'Cover letter + LinkedIn', 'A matching cover letter and an optimised LinkedIn profile so your whole application tells one convincing story.'],
        ['clock', '48-hour turnaround', 'Applications close fast. Your first draft lands within two working days. Express same-day available.'],
        ['shield-check', 'Interview guarantee', 'No interview calls in 60 days? We rewrite your CV free, or refund you in full. Simple as that.'],
    ];

    $packages = [
        [
            'key' => 'starter', 'name' => 'Starter', 'tagline' => 'For first jobs and graduates', 'featured' => false,
            'features' => ['Professionally written 1-page CV', 'ATS keyword optimisation', 'Editable Word + PDF files', '2 rounds of revisions'],
        ],
        [
            'key' => 'professional', 'name' => 'Professional', 'tagline' => 'Our most popular package', 'featured' => true,
            'features' => ['Everything in Starter', 'Up to 2 pages, role-targeted', 'Matching cover letter', 'LinkedIn profile rewrite', 'Unlimited revisions for 14 days', '48-hour first draft'],
        ],
        [
            'key' => 'executive', 'name' => 'Executive', 'tagline' => 'For senior and leadership roles', 'featured' => false,
            'features' => ['Everything in Professional', 'Senior-level writer + 1:1 call', 'Executive bio & achievements dossier', 'Interview preparation guide', 'Priority 24-hour turnaround'],
        ],
    ];
    // Only sell what the checkout knows how to charge for.
    $packages = array_values(array_filter($packages, fn ($p) => $prices->has($p['key'])));

    $process = [
        ['Tell us about you', "Fill a 5-minute brief or upload your current CV. Share the roles you're targeting."],
        ['We write it', 'A matched professional writer builds your CV from scratch, keyword-mapped to your target roles.'],
        ['Review together', 'Your draft lands in 48 hours. Request changes until every line sounds like your best self.'],
        ['Apply and win', 'Download Word and PDF versions, then apply to live roles right here on '.config('seo.site.name').'.'],
    ];

    $faqs = [
        ['Is the CV builder really free?', 'Yes. You can build a complete, ATS-safe CV and download it without paying anything. Pro ($5/month) unlocks premium templates, watermark-free and Word downloads, the cover letter builder, AI wording help and unlimited saved CVs.'],
        ['Should I build it myself or have it written?', "If you're early in your career or already know how to describe your work, the builder gets you a strong CV in about ten minutes. If you're changing industries, going for senior roles, or your applications aren't getting replies, the writing service is worth it."],
        ['How long does the writing service take?', 'Your first draft arrives within 48 hours of the brief. Executive packages are prioritised at 24 hours, and same-day express is available on request.'],
        ["What if I don't like the draft?", 'You get revisions included with every package, unlimited for 14 days on Professional and Executive. We keep refining until it sounds like you.'],
        ['What is an ATS and why does it matter?', 'Applicant Tracking Systems scan and rank CVs before a person sees them. Poor formatting or missing keywords gets you filtered out silently. Both the builder and our writers format your CV so it passes.'],
        ['How do I pay?', "EcoCash, bank transfer, or card. Writing packages take a deposit to start, with the balance due once you've approved the direction of the first draft. Pro is billed monthly and you can cancel any time."],
    ];

    $payMethods = [
        ['ecocash', 'EcoCash', true],
        ['onemoney', 'OneMoney', true],
        ['innbucks', 'InnBucks', true],
        ['web', 'Card / other (Paynow page)', false],
    ];

    $orderInput = 'w-full rounded-xl border border-white/15 bg-white/5 px-4 py-3.5 text-sm text-white outline-none transition-colors placeholder:text-white/40 focus:border-lime/60';
    $grid = 'background-image: linear-gradient(to right, rgba(120,170,255,0.10) 1px, transparent 1px), linear-gradient(to bottom, rgba(120,170,255,0.10) 1px, transparent 1px); background-size: 58px 58px; mask-image: radial-gradient(ellipse 85% 70% at 50% 0%, #000 30%, transparent 100%); -webkit-mask-image: radial-gradient(ellipse 85% 70% at 50% 0%, #000 30%, transparent 100%)';
@endphp

@section('content')
{{-- Hero --}}
<section class="relative overflow-hidden bg-ink text-white">
    <div class="pointer-events-none absolute inset-0">
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_100%_80%_at_50%_-10%,#12305c_0%,transparent_60%)]"></div>
        <div class="absolute inset-0 opacity-40" style="{{ $grid }}"></div>
        <div class="absolute -left-32 top-1/3 size-[560px] rounded-full bg-[#1a4a8a]/40 blur-3xl"></div>
        <div class="absolute -right-24 top-1/2 size-[520px] -translate-y-1/2 rounded-full bg-lime/10 blur-[90px]"></div>
    </div>

    <div class="relative mx-auto grid max-w-7xl gap-14 px-6 pb-20 pt-16 lg:grid-cols-2 lg:items-center lg:pb-28 lg:pt-24">
        <div>
            <span class="animate-fade-up inline-flex items-center gap-2 rounded-full border border-lime/30 bg-lime/10 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-lime">
                <x-icon name="file-text" class="size-3.5" /> CV Builder &amp; Writing Service
            </span>

            <h1 class="animate-fade-up stagger-1 mt-6 font-display text-4xl font-semibold leading-[1.05] tracking-tight sm:text-5xl md:text-6xl">
                Get a CV that gets you <span class="text-lime">interviewed.</span>
            </h1>

            <p class="animate-fade-up stagger-2 mt-5 max-w-xl text-lg text-white/60">
                Build it yourself in minutes with our free online CV builder, or let a professional writer do the whole thing for you.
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
                <a href="/cv/builder" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-7 py-4 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                    Build My CV Free <x-icon name="arrow-right" />
                </a>
                <a href="#packages" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/5 px-6 py-4 text-sm font-semibold text-white transition-colors hover:border-white/40 hover:bg-white/10">
                    Have it written for me
                </a>
            </div>
        </div>

        {{-- CV mockup --}}
        <div class="animate-fade-up stagger-3 relative mx-auto w-full max-w-md lg:mx-0" aria-hidden="true">
            <div class="pointer-events-none absolute -inset-6 rounded-[2rem] bg-gradient-to-br from-lime/20 via-transparent to-[#1d6fe0]/20 blur-2xl"></div>
            <div class="absolute -left-6 top-10 hidden w-40 rotate-[-8deg] rounded-xl bg-white/90 p-3 shadow-2xl ring-1 ring-black/5 sm:block">
                <div class="h-1.5 w-2/3 rounded-full bg-ink/70"></div>
                <div class="mt-2 space-y-1">
                    <div class="h-1 w-full rounded-full bg-ink/15"></div>
                    <div class="h-1 w-5/6 rounded-full bg-ink/15"></div>
                    <div class="h-1 w-4/6 rounded-full bg-ink/15"></div>
                </div>
            </div>

            <div class="relative rounded-2xl bg-white p-7 shadow-2xl ring-1 ring-black/5">
                <div class="flex items-center gap-3">
                    <span class="flex size-12 items-center justify-center rounded-full bg-gradient-to-br from-ink to-[#1d6fe0] font-display text-sm font-bold text-white">TM</span>
                    <div class="flex-1">
                        <div class="h-2.5 w-2/3 rounded-full bg-ink/80"></div>
                        <div class="mt-2 h-1.5 w-1/2 rounded-full bg-ink/25"></div>
                    </div>
                    <span class="rounded-md bg-lime px-2 py-1 text-[9px] font-bold uppercase tracking-wide text-lime-foreground">ATS 98%</span>
                </div>

                <div class="mt-6 space-y-5">
                    @foreach ([['Professional Summary', [100, 92, 78]], ['Experience', [100, 88, 95, 70]], ['Skills', [85, 60]]] as [$label, $lines])
                        <div>
                            <div class="text-[9px] font-bold uppercase tracking-[0.18em] text-[#1d6fe0]">{{ $label }}</div>
                            <div class="mt-2 space-y-1.5">
                                @foreach ($lines as $width)
                                    <div class="h-1.5 rounded-full bg-ink/10" style="width: {{ $width }}%"></div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Choose your path --}}
<section class="mx-auto max-w-7xl px-6 py-24" aria-labelledby="cv-path-title">
    @include('pages.cv._heading', [
        'eyebrow' => 'Two ways to do this',
        'title' => 'Build it yourself, or <em class="text-brand not-italic">let us write it.</em>',
        'subtitle' => 'Same standard either way: an ATS-ready CV that puts you in front of a hiring manager.',
        'id' => 'cv-path-title',
    ])

    <div class="mt-12 grid gap-5 lg:grid-cols-2">
        {{-- Build it yourself --}}
        <div class="card-lift group relative flex flex-col overflow-hidden rounded-2xl border border-border/70 bg-card p-8 shadow-card">
            <div class="pointer-events-none absolute -right-12 -top-12 size-48 rounded-full bg-brand-soft opacity-60 blur-2xl transition-opacity group-hover:opacity-100"></div>
            <div class="relative flex flex-1 flex-col">
                <div class="flex items-center justify-between gap-3">
                    <span class="flex size-12 items-center justify-center rounded-xl bg-ink text-lime"><x-icon name="wand-2" class="size-6" /></span>
                    <span class="rounded-full bg-lime px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-lime-foreground">Free to start</span>
                </div>

                <h3 class="mt-6 font-display text-2xl font-semibold tracking-tight text-foreground">Build it yourself</h3>
                <p class="mt-2 text-[15px] leading-relaxed text-muted-foreground">
                    Our online CV builder walks you through it section by section, with wording suggestions and a live preview. No design skills, no Word formatting battles.
                </p>

                <ul class="mt-6 space-y-2.5">
                    @foreach ($builderPoints as $point)
                        <li class="flex items-start gap-2.5 text-sm text-foreground">
                            <span class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full bg-brand-soft text-brand"><x-icon name="check" class="size-3 stroke-3" /></span>
                            {{ $point }}
                        </li>
                    @endforeach
                </ul>

                <div class="mt-8 flex-1"></div>
                <a href="/cv/builder" class="inline-flex items-center justify-center gap-2 rounded-xl bg-ink px-6 py-3.5 text-sm font-bold text-white transition-all hover:brightness-125 active:scale-[0.98]">
                    Open the CV Builder <x-icon name="arrow-right" />
                </a>
                <p class="mt-3 text-center text-xs text-muted-foreground">Free forever · Upgrade to Pro only if you want more</p>
            </div>
        </div>

        {{-- Done for you --}}
        <div class="card-lift group relative flex flex-col overflow-hidden rounded-2xl bg-ink p-8 text-white shadow-2xl">
            <div class="pointer-events-none absolute -right-16 -top-16 size-60 rounded-full bg-[#1d6fe0]/30 blur-3xl"></div>
            <div class="pointer-events-none absolute -left-16 bottom-0 size-48 rounded-full bg-lime/15 blur-3xl"></div>
            <div class="relative flex flex-1 flex-col">
                <div class="flex items-center justify-between gap-3">
                    <span class="flex size-12 items-center justify-center rounded-xl border border-white/15 bg-white/5 text-lime"><x-icon name="user-check" class="size-6" /></span>
                    <span class="rounded-full border border-white/20 bg-white/5 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-white/80">From {{ $fromPrice }}</span>
                </div>

                <h3 class="mt-6 font-display text-2xl font-semibold tracking-tight">We write it for you</h3>
                <p class="mt-2 text-[15px] leading-relaxed text-white/60">
                    Hand it to a professional writer who has hired in your industry. You answer a short brief; we do the thinking, the wording and the layout.
                </p>

                <ul class="mt-6 space-y-2.5">
                    @foreach ($writingPoints as $point)
                        <li class="flex items-start gap-2.5 text-sm text-white/85">
                            <span class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full bg-lime text-lime-foreground"><x-icon name="check" class="size-3 stroke-3" /></span>
                            {{ $point }}
                        </li>
                    @endforeach
                </ul>

                <div class="mt-8 flex-1"></div>
                <a href="#packages" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3.5 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                    See writing packages <x-icon name="arrow-right" />
                </a>
                <p class="mt-3 text-center text-xs text-white/40">60-day interview guarantee on every package</p>
            </div>
        </div>
    </div>
</section>

{{-- Builder plans --}}
<section id="builder" class="scroll-mt-24 border-y border-border/60 bg-surface py-24" aria-labelledby="cv-builder-title">
    <div class="mx-auto max-w-7xl px-6">
        @include('pages.cv._heading', [
            'eyebrow' => 'The CV Builder',
            'title' => 'Start free. <em class="text-brand not-italic">Upgrade when it pays off.</em>',
            'subtitle' => 'Everything you need for a solid CV is free. Pro unlocks the extras that help you apply faster and stand out further.',
            'id' => 'cv-builder-title',
        ])

        <div class="mt-12 overflow-hidden rounded-2xl border border-border/70 bg-card shadow-card">
            <div class="grid grid-cols-[1fr_auto_auto] items-end gap-4 border-b border-border/60 p-6 sm:grid-cols-[1fr_140px_140px] sm:gap-6 sm:p-8">
                <div class="hidden sm:block">
                    <h3 class="font-display text-xl font-semibold tracking-tight text-foreground">What's included</h3>
                    <p class="mt-1 text-sm text-muted-foreground">No card needed to start building.</p>
                </div>
                <div class="text-center">
                    <div class="text-xs font-semibold uppercase tracking-widest text-muted-foreground">Free</div>
                    <div class="mt-1 font-display text-3xl font-semibold tracking-tight text-foreground">$0</div>
                </div>
                <div class="rounded-xl bg-ink px-4 py-3 text-center text-white">
                    <div class="flex items-center justify-center gap-1.5 text-xs font-semibold uppercase tracking-widest text-lime">
                        <x-icon name="sparkles" class="size-3.5" /> Pro
                    </div>
                    <div class="mt-1 font-display text-3xl font-semibold tracking-tight">$5<span class="ml-1 text-xs font-medium text-white/50">/mo</span></div>
                </div>
            </div>

            <ul class="divide-y divide-border/50">
                @foreach ($builderFeatures as [$label, $free, $pro])
                    <li class="grid grid-cols-[1fr_auto_auto] items-center gap-4 px-6 py-3.5 transition-colors hover:bg-surface sm:grid-cols-[1fr_140px_140px] sm:gap-6 sm:px-8">
                        <span class="text-sm text-foreground">{{ $label }}</span>
                        @foreach ([$free, $pro] as $value)
                            <span class="flex min-w-14 justify-center text-center">
                                @if ($value === true)
                                    <span class="inline-flex size-5 items-center justify-center rounded-full bg-brand-soft text-brand" title="Included">
                                        <x-icon name="check" class="size-3 stroke-3" /><span class="sr-only">Included</span>
                                    </span>
                                @elseif ($value === false)
                                    <span class="text-muted-foreground/40" title="Not included"><x-icon name="minus" /><span class="sr-only">Not included</span></span>
                                @else
                                    <span class="text-xs font-semibold text-foreground">{{ $value }}</span>
                                @endif
                            </span>
                        @endforeach
                    </li>
                @endforeach
            </ul>

            <div class="grid gap-3 border-t border-border/60 p-6 sm:grid-cols-2 sm:p-8">
                <a href="/cv/builder" class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-background px-6 py-3.5 text-sm font-bold text-foreground transition-colors hover:border-brand hover:text-brand">
                    Start free <x-icon name="arrow-right" />
                </a>
                <a href="/cv/builder" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3.5 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                    <x-icon name="lock" /> Unlock Pro
                </a>
            </div>
        </div>

        <p class="mt-6 text-center text-sm text-muted-foreground">Cancel any time. Your CVs stay yours.</p>
    </div>
</section>

{{-- What you get --}}
<section class="mx-auto max-w-7xl px-6 py-24" aria-labelledby="cv-includes-title">
    @include('pages.cv._heading', [
        'eyebrow' => 'Done-for-you writing',
        'title' => 'More than a document. <em class="text-brand not-italic">A shortlist ticket.</em>',
        'subtitle' => 'Every written CV is built from scratch by a professional who knows the Zimbabwean job market.',
        'id' => 'cv-includes-title',
    ])
    <div class="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach ($included as $i => [$icon, $title, $body])
            <div class="animate-fade-up group relative overflow-hidden rounded-2xl border border-border/70 bg-card p-7 transition-all hover:-translate-y-0.5 hover:border-brand/40 hover:shadow-[var(--shadow-lift)]" style="animation-delay: {{ $i * 70 }}ms">
                <div class="pointer-events-none absolute -right-8 -top-8 size-28 rounded-full bg-brand-soft opacity-0 transition-opacity duration-500 group-hover:opacity-100"></div>
                <div class="relative">
                    <div class="flex size-11 items-center justify-center rounded-xl bg-ink text-lime"><x-icon :name="$icon" class="size-5" /></div>
                    <h3 class="mt-5 text-lg font-semibold text-foreground">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $body }}</p>
                </div>
            </div>
        @endforeach
    </div>
</section>

{{-- Writing packages --}}
<section id="packages" class="scroll-mt-24 overflow-x-clip border-y border-border/60 bg-surface py-24" aria-labelledby="cv-packages-title">
    <div class="mx-auto max-w-7xl px-6">
        @include('pages.cv._heading', [
            'eyebrow' => 'Writing packages',
            'title' => 'Simple pricing. <em class="text-brand not-italic">Serious results.</em>',
            'subtitle' => "One flat fee, no subscriptions. Pay only when you're happy with the direction.",
            'id' => 'cv-packages-title',
        ])

        <div class="mt-12 grid items-start gap-5 lg:grid-cols-3" x-data>
            @foreach ($packages as $i => $package)
                @php $featured = $package['featured']; @endphp
                <div class="animate-fade-up relative flex flex-col rounded-2xl p-7 {{ $featured ? 'bg-ink text-white shadow-2xl lg:-mt-4 lg:pb-10 lg:pt-10' : 'border border-border/70 bg-card shadow-card' }}" style="animation-delay: {{ $i * 80 }}ms">
                    @if ($featured)
                        <div class="pointer-events-none absolute -right-10 -top-10 size-40 rounded-full bg-[#1d6fe0]/30 blur-2xl"></div>
                        <span class="absolute -top-3 left-7 rounded-full bg-lime px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-lime-foreground">Most popular</span>
                    @endif

                    <div class="relative flex flex-1 flex-col">
                        <h3 class="text-sm font-semibold uppercase tracking-widest {{ $featured ? 'text-lime' : 'text-muted-foreground' }}">{{ $package['name'] }}</h3>
                        <div class="mt-4 flex items-baseline gap-1.5">
                            <span class="font-display text-5xl font-semibold tracking-tight {{ $featured ? 'text-white' : 'text-foreground' }}">{{ $prices[$package['key']] }}</span>
                            <span class="text-sm {{ $featured ? 'text-white/50' : 'text-muted-foreground' }}">once-off</span>
                        </div>
                        <p class="mt-2 text-sm {{ $featured ? 'text-white/60' : 'text-muted-foreground' }}">{{ $package['tagline'] }}</p>

                        <ul class="mt-6 flex-1 space-y-3">
                            @foreach ($package['features'] as $feature)
                                <li class="flex items-start gap-2.5 text-sm {{ $featured ? 'text-white/85' : 'text-foreground' }}">
                                    <span class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full {{ $featured ? 'bg-lime text-lime-foreground' : 'bg-brand-soft text-brand' }}"><x-icon name="check" class="size-3 stroke-3" /></span>
                                    {{ $feature }}
                                </li>
                            @endforeach
                        </ul>

                        <a href="#start" @click="$dispatch('cv-package', '{{ $package['key'] }}')"
                           class="mt-8 inline-flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-sm font-bold transition-all active:scale-[0.98] {{ $featured ? 'bg-lime text-lime-foreground shadow-lg hover:brightness-105' : 'border border-border bg-background text-foreground hover:border-brand hover:text-brand' }}">
                            Choose {{ $package['name'] }} <x-icon name="arrow-right" />
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-muted-foreground">
            <span class="flex items-center gap-2"><x-icon name="shield-check" class="size-4 text-emerald-600" /> 60-day interview guarantee: free rewrite or full refund.</span>
            <span>Rather do it yourself? <a href="/cv/builder" class="font-semibold text-brand underline-offset-4 hover:underline">Build it free</a></span>
        </div>
    </div>
</section>

{{-- Process --}}
<section id="process" class="mx-auto max-w-7xl scroll-mt-24 px-6 py-24" aria-labelledby="cv-process-title">
    @include('pages.cv._heading', [
        'eyebrow' => 'How the writing service works',
        'title' => 'From brief to interview in <em class="text-brand not-italic">four steps.</em>',
        'subtitle' => 'No back-and-forth, no jargon, no surprises. Just a CV that works harder than the last one.',
        'id' => 'cv-process-title',
    ])
    <div class="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-4">
        @foreach ($process as $i => [$title, $body])
            <div class="animate-fade-up relative rounded-2xl border border-border/70 bg-card p-6" style="animation-delay: {{ $i * 80 }}ms">
                <span class="font-mono text-xs font-semibold text-brand">0{{ $i + 1 }}</span>
                <h3 class="mt-4 text-lg font-semibold text-foreground">{{ $title }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $body }}</p>
                @unless ($loop->last)
                    <span class="absolute -right-3 top-1/2 hidden -translate-y-1/2 text-border lg:block"><x-icon name="arrow-right" class="size-5" /></span>
                @endunless
            </div>
        @endforeach
    </div>
</section>

{{-- FAQ: every answer is in the HTML; the script only collapses them. --}}
<section class="mx-auto max-w-3xl px-6 py-24" aria-labelledby="cv-faq-title">
    @include('pages.cv._heading', [
        'eyebrow' => 'Questions',
        'title' => 'Everything you\'re <em class="text-brand not-italic">wondering.</em>',
        'subtitle' => "Still unsure? Send us a message and we'll answer before you pay a cent.",
        'id' => 'cv-faq-title',
    ])
    <div class="mt-10 divide-y divide-border/60 rounded-2xl border border-border/70 bg-card" x-data="{ open: 0 }">
        @foreach ($faqs as $i => [$question, $answer])
            <div>
                <h3>
                    <button type="button" @click="open = open === {{ $i }} ? null : {{ $i }}" :aria-expanded="open === {{ $i }}" aria-controls="cv-faq-{{ $i }}"
                            class="flex w-full items-center justify-between gap-4 px-6 py-5 text-left">
                        <span class="text-[15px] font-semibold text-foreground">{{ $question }}</span>
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-surface text-foreground">
                            <span x-show="open !== {{ $i }}" @if ($i === 0) x-cloak @endif><x-icon name="plus" /></span>
                            <span x-show="open === {{ $i }}" @if ($i !== 0) x-cloak @endif><x-icon name="minus" /></span>
                        </span>
                    </button>
                </h3>
                <p id="cv-faq-{{ $i }}" x-show="open === {{ $i }}" @if ($i !== 0) x-cloak @endif class="px-6 pb-5 text-sm leading-relaxed text-muted-foreground">{{ $answer }}</p>
            </div>
        @endforeach
    </div>
</section>

{{-- Order (Paynow guest checkout) --}}
<section id="start" class="mx-auto max-w-7xl scroll-mt-24 px-6 pb-24">
    <div class="relative overflow-hidden rounded-3xl bg-ink px-8 py-16 text-white md:px-16 md:py-20">
        <div class="pointer-events-none absolute -right-24 -top-24 size-96 rounded-full bg-[#1d6fe0]/30 blur-3xl"></div>
        <div class="pointer-events-none absolute -left-24 bottom-0 size-80 rounded-full bg-lime/15 blur-3xl"></div>

        <div class="relative grid gap-10 md:grid-cols-2 md:items-center">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/5 px-3 py-1 text-xs font-semibold uppercase tracking-widest">
                    <x-icon name="sparkles" class="size-3.5" /> Start today
                </span>
                <h2 class="mt-5 font-display text-4xl font-semibold tracking-tight md:text-5xl">Your next job is one CV away.</h2>
                <p class="mt-4 max-w-lg text-white/60">
                    Pay securely with Paynow (EcoCash, OneMoney, InnBucks or card) and a writer will be in touch within one working day.
                </p>
                <div class="mt-6 flex items-center gap-2 text-sm text-white/50">
                    <x-icon name="shield-check" class="size-4 text-lime" /> 60-day interview guarantee
                </div>
            </div>

            <form x-data="cvOrderForm({{ Js::from($prices) }}, {{ Js::from(collect($payMethods)->filter(fn ($m) => $m[2])->pluck(0)->values()) }})"
                  @cv-package.window="pick($event.detail)" @submit.prevent="submit"
                  class="rounded-2xl border border-white/10 bg-white/[0.04] p-6 backdrop-blur" aria-label="Order a professional CV">
                <div class="space-y-3">
                    <div>
                        <label for="cv-name" class="sr-only">Full name</label>
                        <input id="cv-name" required x-model="name" placeholder="Full name" autocomplete="name" class="{{ $orderInput }}">
                    </div>
                    <div>
                        <label for="cv-email" class="sr-only">Email address</label>
                        <input id="cv-email" type="email" required x-model="email" placeholder="Email address" autocomplete="email" class="{{ $orderInput }}">
                    </div>
                    <div>
                        <label for="cv-package" class="sr-only">Package</label>
                        <select id="cv-package" x-model="pkg" class="{{ $orderInput }} cursor-pointer [&>option]:text-ink">
                            @foreach ($packages as $package)
                                <option value="{{ $package['key'] }}" @selected($package['featured'])>{{ $package['name'] }} · {{ $prices[$package['key']] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="cv-method" class="sr-only">Pay with</label>
                        <select id="cv-method" x-model="method" class="{{ $orderInput }} cursor-pointer [&>option]:text-ink">
                            @foreach ($payMethods as [$value, $label])
                                <option value="{{ $value }}">Pay with {{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="cv-phone" class="sr-only" x-text="mobile ? 'Mobile money number' : 'Phone number (optional)'">Mobile money number</label>
                        <input id="cv-phone" type="tel" :required="mobile" x-model="phone" autocomplete="tel" :aria-invalid="phoneError ? 'true' : null"
                               :placeholder="mobile ? 'Mobile money number, e.g. 0771234567' : 'Phone number (optional)'" placeholder="Mobile money number, e.g. 0771234567" class="{{ $orderInput }}">
                        <p x-show="phoneError" x-cloak x-text="phoneError" role="alert" class="mt-1.5 text-xs text-red-300"></p>
                    </div>
                </div>

                <p x-show="error" x-cloak x-text="error" role="alert" class="mt-3 rounded-lg border border-red-400/30 bg-red-500/10 px-3 py-2 text-sm text-red-200"></p>

                <button type="submit" :disabled="busy"
                        class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-lime px-6 py-4 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60">
                    <span x-text="busy ? 'Starting payment...' : 'Pay ' + price + ' with Paynow'">Pay with Paynow</span>
                    <span x-show="!busy"><x-icon name="arrow-right" /></span>
                </button>
                <p class="mt-3 flex items-center justify-center gap-1.5 text-center text-xs text-white/40"><x-icon name="lock" class="size-3" /> Secure payment by Paynow</p>
                <p class="mt-2 text-center text-xs text-white/40">
                    Prefer to do it yourself? <a href="/cv/builder" class="font-semibold text-lime underline-offset-4 hover:underline">Open the free builder</a>
                </p>
            </form>
        </div>
    </div>
</section>
@endsection
