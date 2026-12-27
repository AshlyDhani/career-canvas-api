@extends('layouts.app')

{{-- Where the "confirm your work email" link lands (CompanyClaimController).
     Only classes other pages already use, so no asset rebuild is needed. --}}
@php
    [$icon, $title, $body] = match ($state) {
        'linked' => ['badge-check', $company.' is linked to your account', 'Your work email is confirmed. Jobs you post now appear on the company\'s page, next to the adverts already listed there.'],
        'review' => ['clock', 'Work email confirmed', 'Thank you. We are now checking that this address belongs to '.$company.', which usually takes a working day. We will email you when it is done. You can post jobs in the meantime.'],
        default => ['alert-circle', 'This link no longer works', 'It has expired, or a newer link was sent after it. Open your company profile to send a fresh one.'],
    };
@endphp

@section('content')
<div class="bg-background">
    <section class="border-b border-border/60 bg-surface">
        <div class="mx-auto max-w-3xl px-6 py-12">
            <span class="flex size-10 items-center justify-center rounded-xl bg-brand-soft text-brand">
                <x-icon :name="$icon" class="size-5" />
            </span>
            <h1 class="mt-4 font-display text-3xl font-semibold tracking-tight text-foreground md:text-4xl">{{ $title }}</h1>
            <p class="mt-3 text-lg leading-relaxed text-muted-foreground">{{ $body }}</p>

            <div class="mt-8 flex flex-wrap items-center gap-3">
                <a href="/recruit/company-profile" class="inline-flex items-center gap-2 rounded-xl bg-lime px-5 py-3 text-sm font-semibold text-lime-foreground transition-opacity hover:opacity-90">
                    Open your company profile <x-icon name="arrow-right" class="size-4" />
                </a>
            </div>
        </div>
    </section>
</div>
@endsection
