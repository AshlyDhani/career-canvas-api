@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/employer.js')
@endpush

@php
    $siteName = config('seo.site.name');
    $steps = [
        ['building-2', 'Create your account', 'Sign up as an employer and add your company details.'],
        ['clipboard-check', 'Write your vacancy', 'Describe the role, pay and how to apply. Save a draft until you are ready.'],
        ['badge-check', 'We review, then publish', 'Every posting is checked by our team before it goes live for 30 days.'],
    ];
    $cta = 'inline-flex items-center gap-2 rounded-xl bg-lime px-5 py-3 text-sm font-semibold text-lime-foreground transition-opacity hover:opacity-90';
@endphp

@section('content')
<div class="bg-background" x-data="employerLanding">
    <section class="border-b border-border/60 bg-surface">
        <div class="mx-auto max-w-5xl px-6 py-14">
            <span class="inline-flex items-center gap-2 rounded-full border border-border/70 bg-background px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-brand">
                <x-icon name="users" class="size-3.5" /> For employers
            </span>
            <h1 class="mt-4 max-w-2xl font-display text-3xl font-semibold tracking-tight text-foreground md:text-5xl">
                Hire in Zimbabwe, on ships and remotely
            </h1>
            <p class="mt-4 max-w-2xl text-lg text-muted-foreground">
                Post your vacancies on {{ $siteName }} and reach job seekers across Zimbabwe. Free to list, reviewed before publishing.
            </p>

            <div class="mt-8 flex flex-wrap items-center gap-3">
                <a x-show="isEmployer" x-cloak href="/recruit" class="{{ $cta }}">
                    Go to your dashboard <x-icon name="arrow-right" class="size-4" />
                </a>
                <button x-show="!isEmployer" type="button" @click="open('signup')" class="{{ $cta }}">
                    Create employer account <x-icon name="arrow-right" class="size-4" />
                </button>
                <button x-show="!isEmployer" type="button" @click="open('signin')"
                        class="rounded-xl border border-border px-5 py-3 text-sm font-semibold text-foreground transition-colors hover:border-brand/40">
                    I already have an account
                </button>
            </div>

            <p x-show="isOther" x-cloak class="mt-4 max-w-xl rounded-xl border border-border bg-background p-4 text-sm text-muted-foreground">
                You are signed in with a <span x-text="$store.account.role === 'admin' ? 'staff' : 'job seeker'"></span> account.
                Employer accounts are separate: sign out and create an employer account with your work email to post jobs.
            </p>
        </div>
    </section>

    <section class="mx-auto max-w-5xl px-6 py-14">
        <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">How it works</h2>
        <div class="mt-6 grid gap-4 md:grid-cols-3">
            @foreach ($steps as $i => [$icon, $title, $body])
                <div class="rounded-2xl border border-border/70 bg-card p-6">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-brand-soft text-brand">
                        <x-icon :name="$icon" class="size-5" />
                    </span>
                    <h3 class="mt-4 font-semibold text-foreground">{{ $i + 1 }}. {{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $body }}</p>
                </div>
            @endforeach
        </div>

        <p class="mt-8 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
            <x-icon name="globe-2" class="size-4" /> Already hiring on your own site?
            <a href="/employer/embed" class="font-semibold text-brand hover:underline">Embed your live jobs</a>
        </p>
    </section>
</div>
@endsection
