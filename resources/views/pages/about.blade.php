@extends('layouts.app')

@php
    $site = config('seo.site.name');
    $email = config('site.contact_email');
    $phone = config('site.contact_phone');
    $location = config('site.contact_location');
    // [label, href, icon, what it is for]
    $next = [
        ['Jobs in Zimbabwe', '/zimbabwe', 'briefcase', 'The newest local vacancies'],
        ['Remote jobs', '/remote', 'globe', 'Roles open to people in Zimbabwe'],
        ['Cruise ship jobs', '/cruise-ship', 'ship', 'Contracts that take Zimbabweans'],
        ['Career guides', '/blog', 'book-open', 'CVs, interviews and applying'],
    ];
@endphp

@section('content')
<x-page-hero :trail="['Home' => '/', 'About' => '/about']" heading="About {{ $site }}" eyebrow="About us" icon="info"
             intro="A job board for people in Zimbabwe: local vacancies, remote roles you can do from here, and cruise ship contracts, with free tools to help you apply." />

<div class="bg-surface">
    <div class="mx-auto grid max-w-7xl grid-cols-1 gap-10 px-6 py-14 lg:grid-cols-12 lg:gap-16">
        <div class="min-w-0 lg:col-span-8">
            <div class="prose-article">
                <h2>What {{ $site }} is</h2>
                <p>
                    {{ $site }} brings job vacancies for Zimbabweans into one place. It covers three kinds of work:
                    <a href="/zimbabwe">jobs based in Zimbabwe</a>, <a href="/remote">remote jobs</a> that people living in
                    Zimbabwe can apply for, and <a href="/cruise-ship">cruise ship jobs</a> that take Zimbabwean crew.
                </p>
                <p>
                    Alongside the vacancies there are free tools for job seekers: a CV builder, job alerts by email,
                    <a href="/blog">career guides</a> written for the Zimbabwean job market, and answers to
                    <a href="/faq">common questions</a> about finding work and applying safely.
                </p>

                <h2>Where the vacancies come from</h2>
                <p>Listings reach the site in two ways.</p>
                <ul>
                    <li><strong>Employers post them directly.</strong> An employer creates an account, writes the vacancy and receives applications through the site. Each vacancy is checked before it is published.</li>
                    <li><strong>We collect public vacancy notices.</strong> These come from employers' own careers pages, from government bodies, councils, state institutions and banks, and from other job boards. Every collected listing names its source and links to the original notice.</li>
                </ul>
                <p>
                    For collected listings we are not the employer and we do not receive your application. Apply in the way
                    the advert describes, and read the original notice first, because it is the official version.
                </p>

                <h2>What we do with each listing</h2>
                <ul>
                    <li>Sort it into one of a fixed list of <a href="/categories">job categories</a>, so you can browse by field instead of by guesswork.</li>
                    <li>Show the closing date wherever the notice gives one.</li>
                    <li>Mark a job as closed once its deadline has passed, instead of leaving it looking open.</li>
                    <li>For remote jobs, keep the roles that people in Zimbabwe can apply for and show who can apply.</li>
                    <li>Remove duplicates when the same vacancy appears in more than one place.</li>
                    <li>Take down listings that are reported to us and turn out to be false or misleading.</li>
                </ul>

                <h2>Free tools for job seekers</h2>
                <ul>
                    <li><a href="/cv/builder">CV builder</a>: build a clean, readable CV and download it as a PDF, free.</li>
                    <li><a href="/talent/register">Register your CV</a>: let employers find you. Your contact details are shared with an employer only when you agree.</li>
                    <li><a href="#footer-alerts-title">Job alerts</a>: new vacancies that match the fields and towns you choose, by email.</li>
                    <li><a href="/blog">Career guides</a>: practical advice on CVs, application letters, interviews, scams and more.</li>
                </ul>
                <p>If you would like a specialist to write your CV for you, there is also a paid <a href="/cv">CV writing service</a>.</p>

                <h2>For employers</h2>
                <p>
                    Employers can <a href="/employer">post vacancies</a>, receive and manage applications in one place, and show
                    their open roles on their own website with a jobs widget. Businesses that want to reach job seekers can also
                    <a href="/advertise">advertise on the site</a>.
                </p>

                <h2>How the site is paid for</h2>
                <p>
                    {{ $site }} is free for job seekers. We never charge anyone to view a vacancy or to apply for one. The site
                    is paid for by advertising shown on its pages, by the CV writing service, and by services for employers
                    and advertisers. Adverts are labelled as adverts.
                </p>

                <h2>Staying safe</h2>
                <p>
                    We take care over what is listed, but we cannot guarantee that every vacancy is genuine or still open.
                    A real employer does not ask you to pay for an application, an interview or a job. Read our guide to
                    <a href="/blog/job-scams-zimbabwe-how-to-spot">spotting job scams</a>, and if you see a listing that looks
                    wrong, please <a href="/contact">tell us</a> so we can check it.
                </p>
            </div>
        </div>

        <aside class="min-w-0 lg:col-span-4">
            <div class="lg:sticky lg:top-28">
                <div class="rounded-2xl border border-border/70 bg-card p-5 shadow-card">
                    <p class="text-sm font-semibold text-foreground">Get in touch</p>
                    <p class="mt-1 text-sm text-muted-foreground">Questions, corrections or a listing to report: we read every message.</p>
                    <ul class="mt-4 space-y-3 text-sm text-muted-foreground">
                        @if ($email)
                            <li class="flex items-center gap-3"><x-icon name="mail" class="size-4 shrink-0 text-brand" /> <a href="mailto:{{ $email }}" class="min-w-0 break-words font-medium text-foreground transition-colors hover:text-brand">{{ $email }}</a></li>
                        @endif
                        @if ($phone)
                            <li class="flex items-center gap-3"><x-icon name="phone" class="size-4 shrink-0 text-brand" /> <a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="font-medium text-foreground transition-colors hover:text-brand">{{ $phone }}</a></li>
                        @endif
                        @if ($location)
                            <li class="flex items-center gap-3"><x-icon name="map-pin" class="size-4 shrink-0 text-brand" /> {{ $location }}</li>
                        @endif
                    </ul>
                    <a href="/contact" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-ink px-4 py-2.5 text-sm font-semibold text-white transition-all hover:brightness-125 active:scale-[0.98]">
                        <x-icon name="mail" /> Contact us
                    </a>
                </div>
            </div>
        </aside>
    </div>
</div>

<section class="border-t border-border/60 bg-background py-14" aria-labelledby="about-next-title">
    <div class="mx-auto max-w-7xl px-6">
        <h2 id="about-next-title" class="font-display text-2xl font-semibold tracking-tight text-foreground">Start here</h2>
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
@endsection
