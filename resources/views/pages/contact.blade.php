@extends('layouts.app')

@php
    $site = config('seo.site.name');
    $email = config('site.contact_email');
    $phone = config('site.contact_phone');
    $location = config('site.contact_location');
    // A message that opens with its subject filled in, so it reaches the right person.
    $write = fn (string $subject): ?string => $email ? 'mailto:'.$email.'?subject='.rawurlencode($subject) : null;
    // [icon, title, what it is for, [button label, href] or null, [link label, href] or null]
    $topics = [
        ['user', 'Job seekers', 'Questions about your account, job alerts, the CV builder or a CV writing order. Many answers are already on the FAQs page.',
            $write('Job seeker question') ? ['Write to us', $write('Job seeker question')] : null, ['Read the FAQs', '/faq']],
        ['building-2', 'Employers', 'Post a vacancy, manage applications, claim your company page or put a jobs widget on your own website.',
            ['Post a job', '/employer'], $write('Employer enquiry') ? ['Email the team', $write('Employer enquiry')] : null],
        ['megaphone', 'Advertising', 'Reach job seekers and employers with a banner or sponsored placement. Packages and booking are on the advertising page.',
            ['See advertising options', '/advertise'], $write('Advertising enquiry') ? ['Email the team', $write('Advertising enquiry')] : null],
        ['flag', 'Report a listing', 'Seen a vacancy that asks for money, looks fake, is out of date or should not be here? Send us its link and what is wrong, and we will check it.',
            $write('Report a listing') ? ['Report a listing', $write('Report a listing')] : null, ['How to spot a job scam', '/blog/job-scams-zimbabwe-how-to-spot']],
        ['shield-check', 'Privacy and your data', 'Ask what information we hold about you, or to have it corrected or deleted.',
            $write('Privacy request') ? ['Send a privacy request', $write('Privacy request')] : null, ['Privacy policy', '/privacy']],
        ['pen-line', 'Corrections', 'Is something wrong on your vacancy or your company page? If you are the employer or the original source, tell us and we will fix or remove it.',
            $write('Correction') ? ['Request a correction', $write('Correction')] : null, null],
    ];
@endphp

@section('content')
<x-page-hero :trail="['Home' => '/', 'Contact' => '/contact']" heading="Contact us" eyebrow="Help" icon="mail"
             intro="Get in touch with the {{ $site }} team about a listing, your account, posting a job or advertising." />

<div class="bg-surface">
    <div class="mx-auto grid max-w-7xl grid-cols-1 gap-10 px-6 py-14 lg:grid-cols-12 lg:gap-16">
        <aside class="min-w-0 lg:col-span-4">
            <div class="lg:sticky lg:top-28">
                <div class="rounded-2xl border border-border/70 bg-card p-5 shadow-card" data-test="contact-details">
                    <h2 class="text-sm font-semibold text-foreground">Contact details</h2>
                    <ul class="mt-4 space-y-4 text-sm text-muted-foreground">
                        @if ($email)
                            <li class="flex items-start gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon name="mail" class="size-5" /></span>
                                <span class="min-w-0">
                                    <span class="block text-xs font-semibold uppercase tracking-widest text-muted-foreground">Email</span>
                                    <a href="mailto:{{ $email }}" class="block break-words font-medium text-foreground transition-colors hover:text-brand">{{ $email }}</a>
                                </span>
                            </li>
                        @endif
                        @if ($phone)
                            <li class="flex items-start gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon name="phone" class="size-5" /></span>
                                <span class="min-w-0">
                                    <span class="block text-xs font-semibold uppercase tracking-widest text-muted-foreground">Phone</span>
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="block font-medium text-foreground transition-colors hover:text-brand">{{ $phone }}</a>
                                </span>
                            </li>
                        @endif
                        @if ($location)
                            <li class="flex items-start gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon name="map-pin" class="size-5" /></span>
                                <span class="min-w-0">
                                    <span class="block text-xs font-semibold uppercase tracking-widest text-muted-foreground">Based in</span>
                                    <span class="block font-medium text-foreground">{{ $location }}</span>
                                </span>
                            </li>
                        @endif
                    </ul>
                </div>

                <div class="mt-6 rounded-2xl border border-border/70 bg-card p-5 shadow-card">
                    <p class="flex items-center gap-2 text-sm font-semibold text-foreground"><x-icon name="info" class="size-4 text-brand" /> Applying for a job?</p>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">
                        We are not the employer for the vacancies listed here, so please do not send your CV or application to us.
                        Apply in the way each advert describes, under "How to apply" on the job's page.
                    </p>
                    <a href="/jobs" class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-brand transition-opacity hover:opacity-80">Browse jobs <x-icon name="arrow-right" /></a>
                </div>
            </div>
        </aside>

        <div class="min-w-0 lg:col-span-8">
            <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">What do you need help with?</h2>
            <p class="mt-2 text-sm text-muted-foreground">Choose the closest topic so your message reaches the right person.</p>

            <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach ($topics as [$icon, $title, $about, $button, $link])
                    <section class="flex flex-col rounded-2xl border border-border/70 bg-card p-6 shadow-card">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$icon" class="size-5" /></span>
                        <h3 class="mt-4 font-display text-lg font-semibold tracking-tight text-foreground">{{ $title }}</h3>
                        <p class="mt-2 flex-1 text-sm leading-relaxed text-muted-foreground">{{ $about }}</p>
                        <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-3">
                            @if ($button)
                                <a href="{{ $button[1] }}" class="inline-flex items-center gap-2 rounded-xl bg-ink px-4 py-2.5 text-sm font-semibold text-white transition-all hover:brightness-125 active:scale-[0.98]">{{ $button[0] }}</a>
                            @endif
                            @if ($link)
                                <a href="{{ $link[1] }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand transition-opacity hover:opacity-80">{{ $link[0] }} <x-icon name="arrow-right" /></a>
                            @endif
                        </div>
                    </section>
                @endforeach
            </div>

            <p class="mt-8 text-sm text-muted-foreground">
                Want to know who we are and where the vacancies come from? Read <a href="/about" class="font-semibold text-brand underline-offset-4 hover:underline">about {{ $site }}</a>.
            </p>
        </div>
    </div>
</div>
@endsection
