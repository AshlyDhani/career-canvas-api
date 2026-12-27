@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/employer.js')
@endpush

@php

    $siteName = config('seo.site.name');
    $input = \App\Domains\Web\Support\FormUi::INPUT;
    $primary = \App\Domains\Web\Support\FormUi::PRIMARY;
    $secondary = \App\Domains\Web\Support\FormUi::SECONDARY;
    $small = \App\Domains\Web\Support\FormUi::SMALL;

    // The fixed category list: the API rejects anything else.
    $categories = \App\Domains\Jobs\Support\CategoryTaxonomy::names();
    $industries = config('employer.industries');
    $sizeLabels = [
        '1-10' => ['1 to 10', 'Startup / micro'],
        '11-50' => ['11 to 50', 'Small'],
        '51-200' => ['51 to 200', 'Mid-size'],
        '201-500' => ['201 to 500', 'Large'],
        '501-1000' => ['501 to 1,000', 'Large'],
        '1001-5000' => ['1,001 to 5,000', 'Enterprise'],
        '5000+' => ['5,000+', 'Enterprise'],
    ];
    $employmentTypes = ['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'internship' => 'Internship', 'temporary' => 'Temporary'];
    $levels = ['entry' => 'Entry', 'mid' => 'Mid', 'senior' => 'Senior', 'lead' => 'Lead', 'executive' => 'Executive'];
    $modes = ['onsite' => 'On-site', 'remote' => 'Remote', 'hybrid' => 'Hybrid'];
    $hubs = ['zimbabwe' => 'Zimbabwe', 'cruise-ship' => 'Cruise ship', 'remote' => 'Remote'];
    $periods = ['year', 'month', 'week', 'day', 'hour'];
    $currencies = ['USD', 'ZWG', 'ZAR', 'GBP', 'EUR'];
    $stats = [['Live jobs', 'live', 'sparkles'], ['In review', 'pending', 'clock'], ['Drafts', 'draft', 'file-text'], ['Applications', 'applications', 'users']];
    $tabs = [['jobs', 'Job posts', 'briefcase'], ['applications', 'Applications', 'users'], ['profile', 'Company profile', 'building-2']];
    $choice = 'border-brand bg-brand-soft ring-4 ring-brand/10';
    $noChoice = 'border-border bg-background hover:border-foreground/30';
@endphp

@section('content')
<div class="min-h-[70vh] bg-surface">
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-10" x-data="employerDashboard(@js(['categories' => $categories]))" x-cloak>

        {{-- Signed out --}}
        <template x-if="view === 'signedout'">
            <div class="rounded-2xl border border-border/70 bg-card p-8 shadow-sm">
                <h1 class="font-display text-2xl font-semibold tracking-tight text-foreground">Sign in to your employer account</h1>
                <div class="mt-3 text-sm text-muted-foreground">
                    <button type="button" @click="signIn()" class="{{ $primary }}">Sign in</button>
                    <a href="/employer" class="ml-2 text-sm font-semibold text-brand hover:underline">Create an account</a>
                </div>
            </div>
        </template>

        {{-- Signed in, but not as an employer --}}
        <template x-if="view === 'wrongrole'">
            <div class="rounded-2xl border border-border/70 bg-card p-8 shadow-sm">
                <h1 class="font-display text-2xl font-semibold tracking-tight text-foreground">This area is for employer accounts</h1>
                <p class="mt-3 text-sm text-muted-foreground">
                    Your account is a <span x-text="$store.account.role"></span> account. Create a separate employer account with your work email to post jobs.
                </p>
            </div>
        </template>

        <template x-if="view === 'loading'">
            <div class="flex items-center gap-2 py-16 text-sm text-muted-foreground">
                <x-icon name="loader-2" class="size-4 animate-spin" /> Loading
            </div>
        </template>

        <template x-if="view === 'ready'">
            <div class="space-y-6">

                {{-- Back from Paynow with ?boost=<token> --}}
                <template x-if="boostReturn">
                    <div role="status" class="flex flex-wrap items-center gap-3 rounded-2xl border px-4 py-3 text-sm"
                         :class="returnState === 'paid' ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : (returnState === 'failed' ? 'border-destructive/30 bg-destructive/10 text-destructive' : 'border-brand/30 bg-brand-soft text-brand')">
                        <span x-show="returnState === 'paid'"><x-icon name="check-circle-2" class="size-5 shrink-0" /></span>
                        <span x-show="returnState === 'failed'"><x-icon name="x-circle" class="size-5 shrink-0" /></span>
                        <span x-show="returnState === 'pending'"><x-icon name="loader-2" class="size-5 shrink-0 animate-spin" /></span>
                        <p class="min-w-0 flex-1 font-medium"
                           x-text="returnState === 'paid' ? 'Payment received. Your ' + (boostReturn.status?.tier ?? '') + ' boost is active.' : (returnState === 'failed' ? 'That boost payment was cancelled or declined. You have not been charged.' : 'Confirming your boost payment with Paynow...')"></p>
                        <button x-show="returnState === 'pending'" type="button" @click="checkBoost(boostReturn)" :disabled="boostReturn.checking" class="font-semibold underline">Check now</button>
                        <button type="button" @click="dismissBoostReturn()" class="font-semibold underline">Dismiss</button>
                    </div>
                </template>

                {{-- Header --}}
                <section class="relative overflow-hidden rounded-3xl bg-ink p-6 text-white shadow-lg sm:p-8">
                    <div class="pointer-events-none absolute -right-20 -top-24 size-72 rounded-full bg-[#1d6fe0]/30 blur-3xl"></div>
                    <div class="pointer-events-none absolute -bottom-24 left-10 size-64 rounded-full bg-lime/15 blur-3xl"></div>
                    <div class="relative flex flex-wrap items-center gap-5">
                        <template x-if="profile?.logo_url">
                            <img :src="profile.logo_url" :alt="profile.company_name + ' logo'" class="size-16 shrink-0 rounded-2xl border border-border bg-white object-contain p-1">
                        </template>
                        <template x-if="!profile?.logo_url">
                            <span class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-ink to-[#1d6fe0] font-display text-lg font-bold text-white" aria-hidden="true" x-text="initials(profile?.company_name)"></span>
                        </template>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold uppercase tracking-widest text-white/50">Employer dashboard</p>
                            <h1 class="mt-1 truncate font-display text-2xl font-semibold tracking-tight sm:text-3xl" x-text="profile?.company_name ?? 'Set up your company'"></h1>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-white/65">
                                <span x-show="profile" class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="verification.cls">
                                    <span x-show="profile?.verification_status === 'verified'"><x-icon name="badge-check" class="size-3.5" /></span>
                                    <span x-show="profile?.verification_status === 'pending'"><x-icon name="clock" class="size-3.5" /></span>
                                    <span x-show="profile?.verification_status === 'rejected'"><x-icon name="alert-circle" class="size-3.5" /></span>
                                    <span x-text="verification.label"></span>
                                </span>
                                <span x-show="profile?.location" class="inline-flex items-center gap-1">
                                    <x-icon name="map-pin" class="size-3.5" /> <span x-text="placeLine"></span>
                                </span>
                                <span x-show="profile?.industry" x-text="profile?.industry"></span>
                            </div>
                        </div>
                    </div>

                    <dl x-show="profile" class="relative mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($stats as [$label, $key, $icon])
                            <div class="rounded-2xl border border-white/10 bg-white/[0.06] p-4">
                                <dt class="flex items-center gap-2 text-xs font-medium text-white/60">
                                    <x-icon :name="$icon" class="size-3.5 text-lime" /> {{ $label }}
                                </dt>
                                <dd class="mt-1 font-display text-2xl font-semibold" x-text="posts === null ? '-' : counts.{{ $key }}"></dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <p x-show="error" x-text="error" class="rounded-xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"></p>

                <div role="tablist" aria-label="Dashboard sections" class="inline-flex max-w-full flex-wrap rounded-xl border border-border bg-card p-1 shadow-sm">
                    @foreach ($tabs as [$key, $label, $icon])
                        <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" @click="setTab('{{ $key }}')"
                                @if ($key !== 'profile') :disabled="!profile" @endif
                                class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition disabled:opacity-50"
                                :class="tab === '{{ $key }}' ? 'bg-ink text-white shadow-sm' : 'text-muted-foreground hover:text-foreground'">
                            <x-icon :name="$icon" class="size-4" /> {{ $label }}
                        </button>
                    @endforeach
                </div>

                {{-- ============================ Company profile ============================ --}}
                <template x-if="tab === 'profile' || !profile">
                    <form @submit.prevent="saveProfile()" novalidate class="space-y-5">
                        <p x-show="profile === null" class="flex items-start gap-2 rounded-2xl border border-brand/20 bg-brand-soft p-4 text-sm text-brand">
                            <x-icon name="sparkles" class="mt-0.5 size-4 shrink-0" />
                            Tell us about your company. It takes a minute, and you can post your first job straight after.
                        </p>
                        <p x-show="profile?.verification_status === 'pending'" class="flex items-start gap-2 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            <x-icon name="clock" class="mt-0.5 size-4 shrink-0" />
                            Your company is awaiting verification. You can write and submit jobs now; every posting is reviewed by our team before it goes live.
                        </p>
                        <p x-show="profile?.verification_status === 'rejected'" class="flex items-start gap-2 rounded-2xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive">
                            <x-icon name="alert-circle" class="mt-0.5 size-4 shrink-0" />
                            Your company verification was not approved. Update your details or contact support.
                        </p>

                        {{-- Where a request to be linked to an already listed company stands (CompanyClaims) --}}
                        <template x-if="claimState">
                            <div class="rounded-2xl border p-4 text-sm"
                                 :class="claimState === 'approved' ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : (claimState === 'rejected' ? 'border-destructive/30 bg-destructive/10 text-destructive' : 'border-amber-200 bg-amber-50 text-amber-900')">
                                <p class="flex items-start gap-2 font-semibold">
                                    <span x-show="claimState === 'approved'"><x-icon name="badge-check" class="mt-0.5 size-4 shrink-0" /></span>
                                    <span x-show="claimState === 'email'"><x-icon name="mail" class="mt-0.5 size-4 shrink-0" /></span>
                                    <span x-show="claimState === 'review'"><x-icon name="clock" class="mt-0.5 size-4 shrink-0" /></span>
                                    <span x-show="claimState === 'rejected'"><x-icon name="alert-circle" class="mt-0.5 size-4 shrink-0" /></span>
                                    <span x-text="claimText[0]"></span>
                                </p>
                                <p class="mt-1 pl-6" x-text="claimText[1]"></p>
                                <div x-show="claimState === 'email' || claimState === 'review'" class="mt-3 flex flex-wrap items-center gap-2 pl-6">
                                    <button x-show="claimState === 'email'" type="button" @click="resendClaim()" :disabled="claim.pending" class="{{ $small }}">
                                        <x-icon name="mail" class="size-3.5" /> Send the link again
                                    </button>
                                    <button type="button" @click="cancelClaim()" :disabled="claim.pending" class="{{ $small }}">
                                        <x-icon name="x" class="size-3.5" /> This is not my company
                                    </button>
                                </div>
                                <a x-show="claimState === 'approved' && profile?.company" :href="'/companies/' + (profile?.company?.slug ?? '')" target="_blank" rel="noopener"
                                   class="mt-2 inline-flex items-center gap-1 pl-6 font-semibold underline">
                                    See the company page <x-icon name="external-link" class="size-3.5" />
                                </a>
                                <p x-show="claim.notice && !claim.company" x-text="claim.notice" role="status" class="mt-2 pl-6 font-medium"></p>
                                <p x-show="claim.error && !claim.company" x-text="claim.error" role="alert" class="mt-2 pl-6 font-medium"></p>
                            </div>
                        </template>

                        {{-- The picker: a new employer sees it open; one with a profile opens it with the button --}}
                        <template x-if="profile === null || canLinkCompany">
                            <x-employer.section title="Is your company already listed?"
                                                description="We list adverts from many companies already. Pick yours and your jobs appear on the same page, instead of a second one.">
                                <div class="sm:col-span-2" x-show="profile !== null && !claim.show">
                                    <button type="button" @click="claim.show = true" class="{{ $secondary }}">
                                        <x-icon name="link" class="size-4" /> Link a listed company
                                    </button>
                                </div>

                                <div class="space-y-4 sm:col-span-2" x-show="profile === null || claim.show">
                                    {{-- Search --}}
                                    <x-employer.field label="Find your company" for="claim-search" x-show="!claim.company"
                                                      hint="Not there? Leave this empty and carry on with the form below.">
                                        <div class="relative" @click.outside="claim.open = false">
                                            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground">
                                                <span x-show="!claim.searching"><x-icon name="search" class="size-4" /></span>
                                                <span x-show="claim.searching"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                            </span>
                                            <input id="claim-search" type="search" autocomplete="off" x-model="claim.query"
                                                   role="combobox" aria-autocomplete="list" aria-controls="claim-results" :aria-expanded="claim.open ? 'true' : 'false'"
                                                   @input="searchCompanies()" @focus="claim.open = claim.results.length > 0"
                                                   @keydown.enter.prevent="claim.results.length && pickCompany(claim.results[0])"
                                                   @keydown.escape="claim.open = false"
                                                   placeholder="Type the company name" class="{{ $input }} pl-9">
                                            <ul id="claim-results" role="listbox" x-show="claim.open"
                                                class="absolute inset-x-0 top-full z-20 mt-1 max-h-64 overflow-auto rounded-xl border border-border bg-card p-1 shadow-lg">
                                                <template x-for="company in claim.results" :key="company.id">
                                                    <li role="option" aria-selected="false">
                                                        <button type="button" @click="pickCompany(company)"
                                                                class="block w-full rounded-lg px-3 py-2 text-left text-sm text-foreground transition hover:bg-brand-soft hover:text-brand"
                                                                x-text="company.label"></button>
                                                    </li>
                                                </template>
                                                <li x-show="claim.results.length === 0" class="px-3 py-2 text-sm text-muted-foreground">
                                                    Not listed yet. Leave this empty and carry on.
                                                </li>
                                            </ul>
                                        </div>
                                    </x-employer.field>

                                    {{-- Picked --}}
                                    <template x-if="claim.company">
                                        <div class="space-y-4">
                                            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-brand/30 bg-brand-soft px-4 py-3">
                                                <x-icon name="building-2" class="size-4 shrink-0 text-brand" />
                                                <p class="min-w-0 flex-1 text-sm font-semibold text-brand" x-text="claim.company.label"></p>
                                                <button type="button" @click="clearCompany()" class="{{ $small }}">
                                                    <x-icon name="x" class="size-3.5" /> Remove
                                                </button>
                                            </div>
                                            <p x-show="claim.notice" x-text="claim.notice" role="status" class="text-sm text-muted-foreground"></p>

                                            <x-employer.field label="Your work email" for="claim-email" required
                                                              error="(pfShow || claim.error) && claimEmailError ? claimEmailError : null"
                                                              hint-x="claimHint">
                                                <input id="claim-email" type="email" inputmode="email" autocomplete="email" x-model="claim.email"
                                                       @blur="refreshClaimHint()" @keydown.enter.prevent="profile !== null && submitClaim()"
                                                       placeholder="you@company.co.zw" class="{{ $input }}">
                                            </x-employer.field>

                                            <div x-show="profile !== null" class="flex flex-wrap items-center gap-3">
                                                <button type="button" @click="submitClaim()" :disabled="claim.pending" class="{{ $primary }}">
                                                    <span x-show="claim.pending"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                                    Link this company
                                                </button>
                                                <span x-show="claim.error && !claimEmailError" x-text="claim.error" role="alert" class="text-sm text-destructive"></span>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </x-employer.section>
                        </template>

                        <x-employer.section title="Brand" description="How your company appears on job listings.">
                            <x-employer.input label="Company name" form="pf" name="company_name" required class="sm:col-span-2" blur="suggestCompany()" />
                            <div class="sm:col-span-2">
                                <x-employer.upload kind="logo" label="Company logo" model="pf.logo_url" error="pfErr('logo_url')" pending="pfPending" />
                            </div>
                        </x-employer.section>

                        <x-employer.section title="About the business">
                            <x-employer.field label="Industry" for="pf-industry" error="pfErr('industry')">
                                <x-employer.select id="pf-industry" x-model="pf.industry" empty="pf.industry === ''" ::disabled="pfPending">
                                    <option value="">Select an industry</option>
                                    @foreach ($industries as $industry)
                                        <option value="{{ $industry }}" class="text-foreground">{{ $industry }}</option>
                                    @endforeach
                                </x-employer.select>
                            </x-employer.field>
                            <x-employer.input label="Website" form="pf" name="website" type="url" inputmode="url" autocomplete="url"
                                              placeholder="www.company.co.zw" check blur="tidyWebsite()" />
                            <div class="sm:col-span-2">
                                <x-employer.field label="Company size" hint="Number of employees" error="pfErr('size')">
                                    <div role="radiogroup" aria-label="Company size" class="flex flex-wrap gap-2">
                                        @foreach (config('employer.sizes') as $size)
                                            <button type="button" role="radio" :aria-checked="pf.size === '{{ $size }}'" :disabled="pfPending"
                                                    @click="pf.size = pf.size === '{{ $size }}' ? '' : '{{ $size }}'"
                                                    class="rounded-xl border px-3.5 py-2 text-left text-sm transition disabled:opacity-60"
                                                    :class="pf.size === '{{ $size }}' ? 'border-brand bg-brand-soft text-brand shadow-sm ring-4 ring-brand/10' : 'border-border bg-background text-foreground hover:border-foreground/30'">
                                                <span class="block font-semibold leading-tight">{{ $sizeLabels[$size][0] ?? $size }}</span>
                                                <span class="block text-[11px] text-muted-foreground">{{ $sizeLabels[$size][1] ?? 'employees' }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </x-employer.field>
                            </div>
                            <x-employer.field label="About the company" for="pf-description" class="sm:col-span-2" error="pfErr('description')" hint-x="pf.description.length + '/5000'">
                                <textarea id="pf-description" rows="4" maxlength="5000" x-model="pf.description" :disabled="pfPending" class="{{ $input }}"
                                          placeholder="What you do, who you serve, and what it is like to work with you."></textarea>
                            </x-employer.field>
                        </x-employer.section>

                        <x-employer.section title="Where you are based">
                            <div class="sm:col-span-2">
                                <x-employer.location form="pf" city-label="City / town" />
                            </div>
                        </x-employer.section>

                        <x-employer.section title="Contact" description="Shown to candidates on your company page. Use a monitored inbox.">
                            <x-employer.input label="Contact email" form="pf" name="contact_email" type="email" inputmode="email" autocomplete="email"
                                              placeholder="hr@company.co.zw" check />
                            <x-employer.input label="Contact phone" form="pf" name="contact_phone" type="tel" inputmode="tel" autocomplete="tel"
                                              placeholder="+263 77 123 4567" check />
                        </x-employer.section>

                        <div class="flex flex-wrap items-center gap-3">
                            <button type="submit" :disabled="pfPending" class="{{ $primary }}">
                                <span x-show="pfPending"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                <span x-text="profile ? 'Save changes' : 'Create company profile'"></span>
                            </button>
                            <span x-show="pfSaved && !pfError" class="text-sm font-medium text-emerald-700">Saved</span>
                            <span x-show="pfError" x-text="pfError" role="alert" class="text-sm text-destructive"></span>
                        </div>
                    </form>
                </template>

                {{-- ============================ Job posts: list ============================ --}}
                <template x-if="tab === 'jobs' && profile && editing === null">
                    <section class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="font-display text-xl font-semibold text-foreground">Your job posts</h2>
                                <p class="text-sm text-muted-foreground">Posts are reviewed by our team, then stay live for 30 days.</p>
                            </div>
                            <button type="button" @click="openPost(null)" class="{{ $primary }}">
                                <x-icon name="plus" class="size-4" /> New job
                            </button>
                        </div>
                        <p x-show="postsError" x-text="postsError" role="alert" class="text-sm text-destructive"></p>

                        <div x-show="posts === null" class="flex items-center gap-2 py-16 text-sm text-muted-foreground">
                            <x-icon name="loader-2" class="size-4 animate-spin" /> Loading
                        </div>
                        <div x-show="posts !== null && posts.length === 0" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                            <x-icon name="briefcase" class="mx-auto size-8 text-muted-foreground" />
                            <p class="mt-3 font-semibold text-foreground">No jobs yet</p>
                            <p class="mt-1 text-sm text-muted-foreground">Write your first vacancy and reach candidates across Zimbabwe and beyond.</p>
                            <button type="button" @click="openPost(null)" class="{{ $primary }} mt-5">
                                <x-icon name="plus" class="size-4" /> Post a job
                            </button>
                        </div>

                        <ul class="space-y-3">
                            <template x-for="post in (posts ?? [])" :key="post.id">
                                <li class="rounded-2xl border border-border/70 bg-card p-5 shadow-sm transition hover:shadow-md">
                                    <div class="flex flex-wrap items-start gap-4">
                                        <template x-if="profile.logo_url">
                                            <img :src="profile.logo_url" alt="" class="size-12 shrink-0 rounded-2xl border border-border bg-white object-contain p-1">
                                        </template>
                                        <template x-if="!profile.logo_url">
                                            <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-ink to-[#1d6fe0] font-display text-lg font-bold text-white" aria-hidden="true" x-text="initials(profile.company_name)"></span>
                                        </template>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="truncate font-display text-base font-semibold text-foreground" x-text="post.title"></p>
                                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="statusClass(post)" x-text="statusLabel(post)"></span>
                                                <span x-show="post.boost" class="inline-flex items-center gap-1 rounded-full bg-lime/25 px-2.5 py-0.5 text-xs font-semibold text-lime-foreground">
                                                    <x-icon name="rocket" class="size-3" /> <span x-text="boostLabel(post)"></span>
                                                </span>
                                            </div>
                                            <p class="mt-1 text-xs text-muted-foreground" x-text="postMeta(post)"></p>
                                            <p x-show="post.status === 'pending'" class="mt-2 text-xs text-muted-foreground">
                                                Waiting for review. It goes live as soon as our team approves it.
                                            </p>
                                        </div>
                                    </div>

                                    <div class="mt-4 flex flex-wrap gap-2 border-t border-border/60 pt-4">
                                        <button x-show="canBoost(post)" type="button" @click="openBoost(post)" :disabled="busyPost === post.id"
                                                class="inline-flex items-center gap-1.5 rounded-lg bg-lime px-3 py-1.5 text-xs font-bold text-lime-foreground shadow-sm transition hover:brightness-105 disabled:opacity-60">
                                            <x-icon name="rocket" class="size-3.5" /> Boost
                                        </button>
                                        <button x-show="canEdit(post)" type="button" @click="openPost(post)" :disabled="busyPost === post.id" class="{{ $small }}">
                                            <x-icon name="pencil" class="size-3.5" /> Edit
                                        </button>
                                        <button x-show="post.status === 'draft'" type="button" @click="act(post, 'submit')" :disabled="busyPost === post.id" class="{{ $small }}">Submit for review</button>
                                        <button x-show="post.status === 'live'" type="button" @click="act(post, 'close')" :disabled="busyPost === post.id" class="{{ $small }}">Close</button>
                                        <button x-show="post.status === 'closed' || post.status === 'expired'" type="button" @click="act(post, 'renew')" :disabled="busyPost === post.id" class="{{ $small }}">Renew</button>
                                        <button type="button" @click="viewApplications(post)" :disabled="busyPost === post.id" class="{{ $small }}">
                                            <x-icon name="users" class="size-3.5" /> <span x-text="applicationsLabel(post)"></span>
                                        </button>
                                        <button x-show="post.status !== 'live'" type="button" @click="remove(post)" :disabled="busyPost === post.id"
                                                class="{{ $small }} ml-auto hover:!border-destructive/40 hover:!text-destructive">Delete</button>
                                    </div>
                                </li>
                            </template>
                        </ul>
                    </section>
                </template>

                {{-- ============================ Job posts: form ============================ --}}
                <template x-if="tab === 'jobs' && profile && editing !== null">
                    <form @submit.prevent="savePost(false)" novalidate class="space-y-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="font-display text-xl font-semibold text-foreground" x-text="editingPost ? 'Edit job' : 'Post a new job'"></h2>
                                <p class="text-sm text-muted-foreground">Fields marked <span class="text-destructive">*</span> are required.</p>
                            </div>
                            <button type="button" @click="closePost()" class="{{ $secondary }}">Back to jobs</button>
                        </div>

                        <x-employer.section title="The role">
                            <x-employer.input label="Job title" form="jf" name="title" required class="sm:col-span-2" placeholder="e.g. Senior Accountant" />
                            <x-employer.field label="Category" for="jf-category" error="jfErr('category')">
                                <x-employer.select id="jf-category" x-model="jf.category" empty="jf.category === ''" ::disabled="jfPending">
                                    <option value="">Select a category</option>
                                    <template x-for="name in categoryOptions" :key="name">
                                        <option :value="name" x-text="name" :selected="name === jf.category" class="text-foreground"></option>
                                    </template>
                                </x-employer.select>
                            </x-employer.field>
                            <x-employer.field label="Employment type" for="jf-employment-type" error="jfErr('employment_type')">
                                <x-employer.select id="jf-employment-type" x-model="jf.employment_type" ::disabled="jfPending">
                                    @foreach ($employmentTypes as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-employer.select>
                            </x-employer.field>
                            <x-employer.field label="Level" for="jf-level" error="jfErr('level')">
                                <x-employer.select id="jf-level" x-model="jf.level" empty="jf.level === ''" ::disabled="jfPending">
                                    <option value="">Not specified</option>
                                    @foreach ($levels as $value => $label)
                                        <option value="{{ $value }}" class="text-foreground">{{ $label }}</option>
                                    @endforeach
                                </x-employer.select>
                            </x-employer.field>
                            <x-employer.field label="Work mode" for="jf-mode" error="jfErr('mode')">
                                <x-employer.select id="jf-mode" x-model="jf.mode" ::disabled="jfPending">
                                    @foreach ($modes as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-employer.select>
                            </x-employer.field>
                            <x-employer.field label="Description" for="jf-description" required class="sm:col-span-2" error="jfErr('description')"
                                              hint="Plain text works: leave a blank line between paragraphs and start list items with a dash.">
                                <textarea id="jf-description" rows="10" x-model="jf.description" :disabled="jfPending" @blur="jfTouched.description = true"
                                          :aria-invalid="jfErr('description') ? 'true' : null" class="{{ $input }}"
                                          placeholder="About the role...&#10;&#10;Responsibilities&#10;- ...&#10;&#10;Requirements&#10;- ...&#10;&#10;How to apply"></textarea>
                            </x-employer.field>
                        </x-employer.section>

                        <x-employer.section title="Where" description-x="remote ? 'Remote roles do not need a city. Add a country if you hire only from one.' : 'Pick the country first, then the city.'">
                            <x-employer.field label="Job board" for="jf-hub" class="sm:col-span-2" hint="Choose where candidates will find this job." error="jfErr('hub')">
                                <x-employer.select id="jf-hub" x-model="jf.hub" ::disabled="jfPending">
                                    @foreach ($hubs as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-employer.select>
                            </x-employer.field>
                            <div class="sm:col-span-2">
                                <x-employer.location form="jf" needed="!remote" />
                            </div>
                        </x-employer.section>

                        <x-employer.section title="Compensation" description="Optional, but jobs with a salary get more applications.">
                            <x-employer.field label="Currency" for="jf-currency" error="jfErr('salary_currency')">
                                <x-employer.select id="jf-currency" x-model="jf.salary_currency" ::disabled="jfPending">
                                    @foreach ($currencies as $currency)
                                        <option value="{{ $currency }}">{{ $currency }}</option>
                                    @endforeach
                                </x-employer.select>
                            </x-employer.field>
                            <x-employer.field label="Paid per" for="jf-period" error="jfErr('salary_period')">
                                <x-employer.select id="jf-period" x-model="jf.salary_period" ::disabled="jfPending">
                                    @foreach ($periods as $period)
                                        <option value="{{ $period }}">{{ ucfirst($period) }}</option>
                                    @endforeach
                                </x-employer.select>
                            </x-employer.field>
                            <x-employer.input label="Minimum" form="jf" name="salary_min" type="number" inputmode="numeric" />
                            <x-employer.input label="Maximum" form="jf" name="salary_max" type="number" inputmode="numeric" />
                        </x-employer.section>

                        <x-employer.section title="Apply and media">
                            <x-employer.input label="External apply link" form="jf" name="apply_url" type="url" inputmode="url" class="sm:col-span-2" check
                                              placeholder="https://company.co.zw/careers/accountant"
                                              hint="Optional. Leave blank to collect applications on {{ $siteName }}." />
                            <div class="sm:col-span-2">
                                <x-employer.upload kind="flyer" label="Job flyer" model="jf.flyer_url" error="jfErr('flyer_url')" pending="jfPending" />
                            </div>
                        </x-employer.section>

                        {{-- Screening questions belong to a saved post. --}}
                        <fieldset class="rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6">
                            <legend class="sr-only">Screening questions</legend>
                            <h3 class="font-display text-base font-semibold text-foreground">Screening questions</h3>
                            <p class="mt-0.5 text-xs text-muted-foreground">Optional. Candidates answer these when they apply on {{ $siteName }}.</p>

                            <p x-show="!editingPost" class="mt-4 rounded-xl border border-dashed border-border bg-background px-4 py-3 text-sm text-muted-foreground">
                                Save this job as a draft first, then open it again to add screening questions.
                            </p>

                            <div x-show="editingPost" class="mt-4 space-y-4">
                                <p x-show="questions === null" class="flex items-center gap-2 text-sm text-muted-foreground">
                                    <x-icon name="loader-2" class="size-4 animate-spin" /> Loading questions
                                </p>
                                <ul x-show="questions?.length" class="space-y-2">
                                    <template x-for="q in (questions ?? [])" :key="q.id">
                                        <li class="flex items-start gap-3 rounded-xl border border-border bg-background p-3">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-sm font-semibold text-foreground" x-text="q.question"></p>
                                                <p class="mt-0.5 text-xs text-muted-foreground"
                                                   x-text="[questionType(q.type), q.is_required ? 'Required' : 'Optional', q.type === 'choice' ? (q.options ?? []).join(', ') : null].filter(Boolean).join('  |  ')"></p>
                                            </div>
                                            <button type="button" @click="removeQuestion(q)" :disabled="qBusy" aria-label="Remove question"
                                                    class="rounded-lg border border-border p-2 text-muted-foreground hover:border-destructive/40 hover:text-destructive disabled:opacity-60">
                                                <x-icon name="trash-2" class="size-4" />
                                            </button>
                                        </li>
                                    </template>
                                </ul>

                                <div class="grid gap-3 sm:grid-cols-[1fr_12rem]">
                                    <div>
                                        <label for="qf-question" class="mb-1.5 block text-[13px] font-semibold text-foreground">New question</label>
                                        <input id="qf-question" x-model="qf.question" maxlength="500" :disabled="qBusy" @keydown.enter.prevent="addQuestion()"
                                               placeholder="e.g. Do you have a valid driver's licence?" class="{{ $input }}">
                                    </div>
                                    <div>
                                        <label for="qf-type" class="mb-1.5 block text-[13px] font-semibold text-foreground">Answer type</label>
                                        <x-employer.select id="qf-type" x-model="qf.type" ::disabled="qBusy">
                                            <option value="text">Short answer</option>
                                            <option value="boolean">Yes / No</option>
                                            <option value="choice">Multiple choice</option>
                                        </x-employer.select>
                                    </div>
                                    <div x-show="qf.type === 'choice'" class="sm:col-span-2">
                                        <label for="qf-options" class="mb-1.5 block text-[13px] font-semibold text-foreground">Choices</label>
                                        <input id="qf-options" x-model="qf.options" :disabled="qBusy" @keydown.enter.prevent="addQuestion()"
                                               placeholder="Separate choices with commas, e.g. 0 to 2 years, 3 to 5 years, 6+ years" class="{{ $input }}">
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <label class="inline-flex items-center gap-2 text-sm text-foreground">
                                        <input type="checkbox" x-model="qf.is_required" :disabled="qBusy" class="size-4 rounded border-border accent-brand"> Candidates must answer
                                    </label>
                                    <button type="button" @click="addQuestion()" :disabled="qBusy" class="{{ $small }} ml-auto">
                                        <x-icon name="plus" class="size-3.5" /> Add question
                                    </button>
                                </div>
                                <p x-show="qError" x-text="qError" role="alert" class="text-xs text-destructive"></p>
                            </div>
                        </fieldset>

                        <p x-show="jfError" x-text="jfError" role="alert" class="rounded-xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"></p>

                        <div class="sticky bottom-3 z-10 flex flex-wrap items-center gap-2 rounded-2xl border border-border bg-card/95 p-3 shadow-lg backdrop-blur">
                            <button type="submit" :disabled="jfPending" class="{{ $secondary }}">
                                <span x-show="jfPending"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                <span x-text="editingPost && editingPost.status !== 'draft' ? 'Save changes' : 'Save draft'"></span>
                            </button>
                            <button x-show="!editingPost || editingPost.status === 'draft'" type="button" :disabled="jfPending" @click="savePost(true)" class="{{ $primary }}">
                                Save and submit for review
                            </button>
                            <p class="ml-auto hidden text-xs text-muted-foreground sm:block">You can boost this job from the list once it is saved.</p>
                        </div>
                    </form>
                </template>

                {{-- ============================ Applications ============================ --}}
                <template x-if="tab === 'applications' && profile">
                    <section class="space-y-4">
                        <div class="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <h2 class="font-display text-xl font-semibold text-foreground">Applications</h2>
                                <p class="text-sm text-muted-foreground">Candidates who applied on {{ $siteName }}. Their contact details stay private until they accept your request.</p>
                            </div>
                            <div class="w-full sm:w-72">
                                <label for="apps-filter" class="sr-only">Filter by job post</label>
                                <x-employer.select id="apps-filter" x-model="appsFilter" @change="loadApps()">
                                    <option value="">All job posts</option>
                                    <template x-for="post in (posts ?? [])" :key="post.id">
                                        <option :value="String(post.id)" x-text="post.title" :selected="String(post.id) === appsFilter"></option>
                                    </template>
                                </x-employer.select>
                            </div>
                        </div>
                        <p x-show="appsError" x-text="appsError" role="alert" class="text-sm text-destructive"></p>

                        <div x-show="apps === null" class="flex items-center gap-2 py-16 text-sm text-muted-foreground">
                            <x-icon name="loader-2" class="size-4 animate-spin" /> Loading
                        </div>
                        <div x-show="apps !== null && apps.length === 0" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                            <x-icon name="users" class="mx-auto size-8 text-muted-foreground" />
                            <p class="mt-3 font-semibold text-foreground">No applications yet</p>
                            <p class="mt-1 text-sm text-muted-foreground">Applications to your live jobs will show up here.</p>
                        </div>

                        <ul class="space-y-3">
                            <template x-for="app in (apps ?? [])" :key="app.id">
                                <li class="rounded-2xl border border-border/70 bg-card p-5 shadow-sm">
                                    <div class="flex flex-wrap items-center gap-4">
                                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-soft font-display text-sm font-bold text-brand" aria-hidden="true" x-text="initials(app.candidate?.name)"></span>
                                        <div class="min-w-[12rem] flex-1">
                                            <p class="truncate font-display text-base font-semibold text-foreground" x-text="app.candidate?.name ?? 'Candidate'"></p>
                                            <p class="mt-0.5 text-xs text-muted-foreground" x-text="[postTitle(app.job_post_id), 'Applied ' + appliedOn(app)].join('  |  ')"></p>
                                        </div>
                                        <div class="w-40">
                                            <label :for="'app-status-' + app.id" class="sr-only">Application status</label>
                                            <select :id="'app-status-' + app.id" :disabled="appBusy === app.id" @change="setAppStatus(app, $event.target.value)"
                                                    class="w-full cursor-pointer rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground outline-none transition focus:border-brand disabled:opacity-60">
                                                <template x-for="option in applicationStatuses" :key="option.value">
                                                    <option :value="option.value" x-text="option.label" :selected="option.value === app.status"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <button type="button" @click="toggleApp(app)" class="{{ $small }}" :aria-expanded="appOpen === app.id">
                                            <span x-text="appOpen === app.id ? 'Hide' : 'View'"></span>
                                        </button>
                                    </div>

                                    <div x-show="appOpen === app.id" class="mt-4 space-y-4 border-t border-border/60 pt-4">
                                        <div>
                                            <h4 class="text-[13px] font-semibold text-foreground">Cover letter</h4>
                                            <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-muted-foreground" x-text="app.cover_letter || 'No cover letter was included.'"></p>
                                        </div>
                                        <div x-show="answers(app).length">
                                            <h4 class="text-[13px] font-semibold text-foreground">Screening answers</h4>
                                            <dl class="mt-1 space-y-2">
                                                <template x-for="(row, index) in answers(app)" :key="index">
                                                    <div class="rounded-xl border border-border bg-background px-3 py-2">
                                                        <dt class="text-xs text-muted-foreground" x-text="row.question"></dt>
                                                        <dd class="text-sm font-medium text-foreground" x-text="row.answer"></dd>
                                                    </div>
                                                </template>
                                            </dl>
                                        </div>
                                        <div>
                                            <h4 class="text-[13px] font-semibold text-foreground">Contact</h4>
                                            <template x-if="app.candidate?.contact?.email">
                                                <a :href="'mailto:' + app.candidate.contact.email" class="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold text-brand hover:underline">
                                                    <x-icon name="mail" class="size-4" /> <span x-text="app.candidate.contact.email"></span>
                                                </a>
                                            </template>
                                            <template x-if="!app.candidate?.contact?.email">
                                                <div class="mt-1 flex flex-wrap items-center gap-3">
                                                    <p class="flex items-center gap-1.5 text-sm text-muted-foreground">
                                                        <x-icon name="lock" class="size-4" />
                                                        <span x-text="contactNote(app)"></span>
                                                    </p>
                                                    <button x-show="canRequestContact(app)" type="button" @click="requestContact(app)" :disabled="appBusy === app.id" class="{{ $small }}">
                                                        <x-icon name="send" class="size-3.5" /> Request contact details
                                                    </button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </li>
                            </template>
                        </ul>
                    </section>
                </template>

                {{-- ============================ Boost dialog ============================ --}}
                <template x-if="boost">
                    <div class="fixed inset-0 z-[90] flex items-center justify-center overflow-y-auto bg-ink/60 p-4 backdrop-blur-sm" @click.self="closeBoost()" @keydown.escape.window="closeBoost()">
                        <div role="dialog" aria-modal="true" aria-labelledby="boost-title" class="animate-fade-up my-auto w-full max-w-xl overflow-hidden rounded-2xl border border-border/70 bg-card shadow-2xl">
                            <div class="bg-ink px-6 py-5 text-white">
                                <div class="flex items-center gap-3">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-lime text-lime-foreground"><x-icon name="rocket" class="size-5" /></span>
                                    <div class="min-w-0 flex-1">
                                        <h2 id="boost-title" class="font-display text-lg font-semibold">Boost this job</h2>
                                        <p class="truncate text-sm text-white/60" x-text="boost.post.title"></p>
                                    </div>
                                    <button type="button" @click="closeBoost()" aria-label="Close" class="flex size-8 shrink-0 items-center justify-center rounded-lg text-white/60 transition-colors hover:bg-white/10 hover:text-white">
                                        <x-icon name="x" />
                                    </button>
                                </div>
                            </div>

                            <div class="space-y-5 p-6">
                                {{-- Payment started: wait for it --}}
                                <template x-if="boost.token">
                                    <div class="py-4 text-center">
                                        <div x-show="boostState === 'paid'">
                                            <x-icon name="check-circle-2" class="mx-auto size-12 text-emerald-600" />
                                            <h3 class="mt-3 font-display text-xl font-semibold">Boost activated</h3>
                                            <p class="mt-1 text-sm text-muted-foreground">Your job now carries the <span x-text="boost.status?.tier"></span> boost.</p>
                                            <button type="button" @click="closeBoost()" class="{{ $primary }} mt-5">Done</button>
                                        </div>
                                        <div x-show="boostState === 'failed'">
                                            <x-icon name="x-circle" class="mx-auto size-12 text-destructive" />
                                            <h3 class="mt-3 font-display text-xl font-semibold">Payment not completed</h3>
                                            <p class="mt-1 text-sm text-muted-foreground">The payment was cancelled or declined. You have not been charged.</p>
                                            <button type="button" @click="closeBoost()" class="{{ $secondary }} mt-5">Close</button>
                                        </div>
                                        <div x-show="boostState !== 'paid' && boostState !== 'failed'">
                                            <x-icon name="clock" class="mx-auto size-12 text-brand" />
                                            <h3 class="mt-3 font-display text-xl font-semibold">Waiting for your payment</h3>
                                            <p class="mx-auto mt-2 max-w-sm text-[15px] font-semibold text-foreground" x-text="boostPrompt.lead"></p>
                                            <p class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground" x-text="boostPrompt.detail"></p>
                                            <button type="button" @click="checkBoost(boost)" :disabled="boost.checking" class="{{ $secondary }} mt-5">
                                                <span x-show="boost.checking"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                                I have paid, check now
                                            </button>
                                        </div>
                                    </div>
                                </template>

                                {{-- Choose a boost and how to pay --}}
                                <template x-if="!boost.token">
                                    <div class="space-y-5">
                                        <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Boost level">
                                            <p x-show="boost.options === null && !boost.error" class="text-sm text-muted-foreground sm:col-span-2">Loading options...</p>
                                            <template x-for="option in (boost.options ?? [])" :key="option.tier">
                                                <button type="button" role="radio" :aria-checked="option.tier === boost.tier" @click="boost.tier = option.tier"
                                                        class="relative rounded-2xl border p-4 text-left transition"
                                                        :class="option.tier === boost.tier ? '{{ $choice }}' : '{{ $noChoice }}'">
                                                    <span x-show="option.tier === 'sponsored'" class="absolute -top-2.5 right-3 inline-flex items-center gap-1 rounded-full bg-lime px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-lime-foreground">
                                                        <x-icon name="star" class="size-3" /> Best reach
                                                    </span>
                                                    <span class="block font-display text-base font-semibold" x-text="option.label"></span>
                                                    <span class="mt-1 block font-display text-2xl font-semibold">
                                                        <span x-text="money(option.amount, option.currency)"></span>
                                                        <span class="text-xs font-medium text-muted-foreground"> / <span x-text="option.days"></span> days</span>
                                                    </span>
                                                    <span class="mt-3 block space-y-1.5 text-xs text-muted-foreground">
                                                        <template x-for="perk in (option.perks ?? [])" :key="perk">
                                                            <span class="flex gap-1.5">
                                                                <x-icon name="check-circle-2" class="mt-px size-3.5 shrink-0 text-brand" /> <span x-text="perk"></span>
                                                            </span>
                                                        </template>
                                                    </span>
                                                </button>
                                            </template>
                                        </div>

                                        <div>
                                            <p class="mb-2 text-[13px] font-semibold">Pay with</p>
                                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="Payment method">
                                                <template x-for="method in payMethods" :key="method.value">
                                                    <button type="button" role="radio" :aria-checked="method.value === boost.method" @click="boost.method = method.value"
                                                            class="flex items-center justify-center gap-1.5 rounded-xl border px-2 py-2.5 text-sm font-semibold transition"
                                                            :class="method.value === boost.method ? '{{ $choice }} text-brand' : '{{ $noChoice }}'">
                                                        <span x-show="method.mobile"><x-icon name="smartphone" class="size-4" /></span>
                                                        <span x-show="!method.mobile"><x-icon name="credit-card" class="size-4" /></span>
                                                        <span x-text="method.label"></span>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>

                                        <div x-show="boostMobile">
                                            <label for="boost-phone" class="mb-1.5 block text-[13px] font-semibold text-foreground">Mobile money number<span class="ml-0.5 text-destructive" aria-hidden="true">*</span></label>
                                            <input id="boost-phone" type="tel" inputmode="tel" autocomplete="tel" x-model="boost.phone" placeholder="0771234567"
                                                   :aria-invalid="boost.phoneError ? 'true' : null" class="{{ $input }}">
                                            <p x-show="boost.phoneError" x-text="boost.phoneError" role="alert" class="mt-1.5 text-xs text-destructive"></p>
                                            <p x-show="!boost.phoneError" class="mt-1.5 text-xs text-muted-foreground">You will get a prompt on this phone to approve the payment.</p>
                                        </div>

                                        <p x-show="boost.error" x-text="boost.error" role="alert" class="rounded-xl border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"></p>

                                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                                            <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                <x-icon name="shield-check" class="size-4 text-emerald-600" /> Secure payment by Paynow
                                            </p>
                                            <div class="flex gap-2">
                                                <button type="button" @click="closeBoost()" class="{{ $secondary }}">Cancel</button>
                                                <button type="button" @click="payBoost()" :disabled="boost.busy || !boostChoice || (boostMobile && boost.phone.trim() === '')" class="{{ $primary }}">
                                                    <span x-show="boost.busy"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                                    <span x-text="boost.busy ? 'Starting...' : 'Pay ' + (boostChoice ? money(boostChoice.amount, boostChoice.currency) : '')"></span>
                                                </button>
                                            </div>
                                        </div>
                                        <p x-show="boost.post.status !== 'live'" class="text-xs text-muted-foreground">
                                            This job is not live yet. The boost starts the moment payment clears and shows as soon as our team approves the job.
                                        </p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </template>
    </div>
</div>
@endsection
