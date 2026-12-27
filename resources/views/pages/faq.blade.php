@extends('layouts.app')
@use('App\Domains\Web\Support\Faqs')

@php
    $total = collect($groups)->sum(fn ($group) => count($group['items']));
    // The first question is open when the page arrives; a link to one question (#its-id) opens that one instead.
    $first = $groups === [] ? '' : $groups[0]['id'].'-1';
    // [label, href, icon, what it is for]
    $next = [
        ['Jobs in Zimbabwe', '/zimbabwe', 'briefcase', 'The newest local vacancies'],
        ['Remote jobs', '/remote', 'globe', 'Roles open to people in Zimbabwe'],
        ['Cruise ship jobs', '/cruise-ship', 'ship', 'Contracts that take Zimbabweans'],
        ['Free CV builder', '/cv/builder', 'file-text', 'A clean CV in minutes'],
    ];
@endphp

@section('content')
<x-page-hero :trail="['Home' => '/', 'FAQs' => Faqs::PATH]" heading="Frequently asked questions" eyebrow="Help" icon="circle-help"
             intro="Straight answers about finding work in Zimbabwe, applying safely, CVs, remote and cruise ship jobs, and posting a vacancy.">
    <nav class="mt-7 flex flex-wrap gap-2" aria-label="Question topics">
        @foreach ($groups as $group)
            <a href="#{{ $group['id'] }}" class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.05] px-3.5 py-2 text-sm font-medium text-white/85 transition-colors hover:border-lime/40 hover:bg-white/[0.09] hover:text-white">
                <x-icon :name="$group['icon']" class="size-4 text-lime" /> {{ $group['title'] }}
            </a>
        @endforeach
    </nav>
</x-page-hero>

<div class="bg-surface">
    <div class="mx-auto grid max-w-7xl grid-cols-1 gap-10 px-6 py-14 lg:grid-cols-12 lg:gap-16"
         x-data="{ open: @js($first) }"
         x-init="(() => { const el = location.hash.length > 1 ? document.getElementById(location.hash.slice(1)) : null; if (el && el.dataset.faq !== undefined) open = el.id })()">
        {{-- On a phone the questions come first; the contact card follows them. --}}
        <aside class="order-last min-w-0 lg:order-none lg:col-span-4">
            <div class="lg:sticky lg:top-28">
                @if ($total > 0)
                    <p class="hidden text-[11px] font-semibold uppercase tracking-[0.2em] text-brand lg:block">{{ $total }} {{ $total === 1 ? 'question' : 'questions' }} answered</p>
                @endif
                <ul class="mt-4 hidden space-y-1 lg:block">
                    @foreach ($groups as $group)
                        <li>
                            <a href="#{{ $group['id'] }}" class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-card hover:text-brand">
                                <x-icon :name="$group['icon']" class="size-4 text-muted-foreground transition-colors group-hover:text-brand" />
                                <span class="flex-1">{{ $group['title'] }}</span>
                                <span class="font-mono text-xs font-medium text-muted-foreground">{{ count($group['items']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if (config('site.contact_email'))
                    <div class="rounded-2xl border border-border/70 bg-card p-5 shadow-card lg:mt-6">
                        <p class="text-sm font-semibold text-foreground">Still have a question?</p>
                        <p class="mt-1 text-sm text-muted-foreground">Write to us and we will get back to you.</p>
                        <a href="mailto:{{ config('site.contact_email') }}" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-ink px-4 py-2.5 text-sm font-semibold text-white transition-all hover:brightness-125 active:scale-[0.98]">
                            <x-icon name="mail" /> Contact us
                        </a>
                    </div>
                @endif
            </div>
        </aside>

        {{-- One answer open at a time. Every answer stays in the page markup, open or not. --}}
        <div class="min-w-0 space-y-12 lg:col-span-8">
            @if ($groups === [])
                <p class="rounded-2xl border border-border/70 bg-card p-6 text-sm text-muted-foreground">We are updating these answers. Please check back shortly.</p>
            @endif
            @foreach ($groups as $group)
                <section id="{{ $group['id'] }}" class="scroll-mt-28" aria-labelledby="{{ $group['id'] }}-title">
                    <h2 id="{{ $group['id'] }}-title" class="flex items-center gap-3 font-display text-2xl font-semibold tracking-tight text-foreground">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$group['icon']" class="size-5" /></span>
                        {{ $group['title'] }}
                    </h2>

                    <div class="mt-5 space-y-3">
                        @foreach ($group['items'] as $i => $faq)
                            @php $key = $group['id'].'-'.($i + 1); $isFirst = $key === $first; @endphp
                            <div id="{{ $key }}" data-faq class="scroll-mt-28 rounded-2xl border bg-card transition-all duration-300"
                                 :class="open === '{{ $key }}' ? 'border-brand/40 shadow-[var(--shadow-lift)]' : 'border-border/70 hover:border-brand/30'">
                                <h3>
                                    <button type="button" id="{{ $key }}-q" aria-controls="{{ $key }}-a" @click="open = open === '{{ $key }}' ? null : '{{ $key }}'"
                                            :aria-expanded="open === '{{ $key }}'" aria-expanded="{{ $isFirst ? 'true' : 'false' }}"
                                            class="flex w-full items-center gap-4 px-5 py-5 text-left sm:px-6">
                                        <span class="flex-1 text-[15px] font-semibold text-foreground sm:text-base">{{ $faq['q'] }}</span>
                                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full border transition-all duration-300"
                                              :class="open === '{{ $key }}' ? 'rotate-45 border-brand bg-brand text-brand-foreground' : 'border-border text-muted-foreground'" aria-hidden="true">
                                            <x-icon name="plus" />
                                        </span>
                                    </button>
                                </h3>
                                <div id="{{ $key }}-a" role="region" aria-labelledby="{{ $key }}-q"
                                     class="grid transition-[grid-template-rows] duration-300 ease-out" style="grid-template-rows: {{ $isFirst ? '1fr' : '0fr' }}"
                                     :style="{ gridTemplateRows: open === '{{ $key }}' ? '1fr' : '0fr' }">
                                    <div class="overflow-hidden">
                                        <div class="faq-answer px-5 pb-6 text-sm leading-relaxed text-muted-foreground sm:px-6">{{ Faqs::html($faq['a']) }}</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                @if ($loop->iteration === 2)
                    <x-ad-slot variant="leaderboard" position="faq_middle" />
                @endif
            @endforeach
        </div>
    </div>
</div>

<section class="border-t border-border/60 bg-background py-14" aria-labelledby="faq-next-title">
    <div class="mx-auto max-w-7xl px-6">
        <h2 id="faq-next-title" class="font-display text-2xl font-semibold tracking-tight text-foreground">Ready to start looking?</h2>
        <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($next as [$label, $href, $icon, $about])
                <a href="{{ $href }}" class="card-lift group flex items-center gap-4 rounded-2xl border border-border/70 bg-card p-5">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand transition-colors group-hover:bg-brand group-hover:text-white">
                        <x-icon :name="$icon" class="size-5" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-foreground transition-colors group-hover:text-brand">{{ $label }}</span>
                        <span class="block truncate text-xs text-muted-foreground">{{ $about }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
</section>

<div class="border-t border-border/60 bg-surface">
    <div class="mx-auto max-w-7xl px-6 py-3"><x-ad-slot variant="leaderboard" position="faq_bottom" /></div>
</div>
@endsection
