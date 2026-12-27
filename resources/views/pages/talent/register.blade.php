@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/talent.js')
@endpush

@php
    use App\Domains\Jobs\Support\CategoryTaxonomy;

    $siteName = config('seo.site.name');

    $steps = [
        [1, 'About you', 'Private contact details'],
        [2, 'Your profile', 'Your experience and skills'],
        [3, 'Preferences', 'Availability and pay'],
        [4, 'CV & privacy', 'Upload and finish'],
    ];

    $categories = CategoryTaxonomy::names();
    $levels = ['Entry', 'Mid', 'Senior', 'Executive'];
    $qualifications = ['Certificate / Diploma', "Bachelor's Degree", 'Honours Degree', "Master's Degree", 'Professional (CA/ACCA/CIMA)'];
    $availabilities = ['Immediately', '1 month', '3 months', 'Open to offers'];
    $workModes = ['On-site', 'Hybrid', 'Remote'];
    $employmentTypes = ['Full-time', 'Contract', 'Part-time', 'Internship'];
    $locations = ['Harare', 'Bulawayo', 'Mutare', 'Gweru', 'Kwekwe', 'Masvingo', 'Chitungwiza', 'Victoria Falls', 'Remote'];

    $heroPoints = ['Free forever', 'Contact details never public', 'You approve every employer request'];

    // true = part of the profile an employer can be shown, false = private.
    $visibility = [
        [true, 'Headline, skills, summary'],
        [true, 'City, experience, availability'],
        [true, 'Salary expectation'],
        [false, 'Phone number and email'],
        [false, 'Your uploaded CV file'],
    ];

    $input = 'mt-1.5 block w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm text-foreground outline-none transition-colors placeholder:text-muted-foreground/60 focus:border-brand';
    $label = 'block text-sm font-medium text-foreground';
    $hint = 'mt-1.5 block text-xs font-normal text-muted-foreground';
    $req = '<span class="text-destructive" aria-hidden="true">*</span>';
    $primary = 'inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3 text-sm font-bold text-lime-foreground transition-all hover:brightness-105 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60';
    $secondary = 'inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-card px-5 py-3 text-sm font-semibold text-foreground transition-colors hover:border-brand/50 hover:text-brand disabled:cursor-not-allowed disabled:opacity-60';
    $chip = 'rounded-xl border px-4 py-2.5 text-sm font-semibold transition-colors';
@endphp

@section('content')
<div class="bg-background">
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-ink text-white">
        <div class="pointer-events-none absolute inset-0">
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_100%_80%_at_50%_-10%,#12305c_0%,transparent_60%)]"></div>
            <div class="absolute -right-24 top-1/2 size-[420px] -translate-y-1/2 rounded-full bg-lime/10 blur-[90px]"></div>
        </div>
        <div class="relative mx-auto max-w-7xl px-6 pb-12 pt-14">
            <a href="/talent" class="inline-flex items-center gap-2 text-sm font-medium text-white/60 transition-colors hover:text-white">
                <x-icon name="arrow-left" class="size-4" /> For candidates
            </a>
            <h1 class="animate-fade-up mt-6 max-w-3xl font-display text-4xl font-semibold leading-[1.05] tracking-tight sm:text-5xl">
                Register your CV. <span class="text-lime">Stay in control.</span>
            </h1>
            <p class="animate-fade-up stagger-1 mt-4 max-w-2xl text-lg text-white/60">
                Create a free candidate profile on {{ $siteName }}. Your phone number, email and CV file stay private: an employer has to ask to contact you, and nothing is shared unless you say yes.
            </p>
            <div class="animate-fade-up stagger-2 mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm text-white/50">
                @foreach ($heroPoints as $point)
                    <span class="inline-flex items-center gap-2"><x-icon name="check" class="size-4 stroke-3 text-lime" /> {{ $point }}</span>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Ad under the hero. --}}
    <div class="mx-auto max-w-7xl px-6 pt-8"><x-ad-slot variant="leaderboard" position="cv_register_top" /></div>

    <div x-data="candidateRegistration({{ Js::from(['qualifications' => $qualifications]) }})">
        {{-- Saved --}}
        <div x-show="done" x-cloak x-ref="done" class="mx-auto max-w-3xl scroll-mt-24 px-6 py-16">
            <div class="rounded-2xl border border-border/70 bg-card p-8 text-center shadow-card md:p-12">
                <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-lime text-lime-foreground"><x-icon name="party-popper" class="size-7" /></span>
                <h2 class="mt-6 font-display text-3xl font-semibold tracking-tight text-foreground">Your profile is saved.</h2>
                <p class="mx-auto mt-3 max-w-lg text-muted-foreground">
                    When an employer asks to contact you, we email you and the request appears on this page. Your details are shared only if you accept.
                </p>

                <div class="mt-8 rounded-2xl border border-border/70 bg-surface p-6 text-left">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-xs font-semibold uppercase tracking-widest text-muted-foreground">How employers see you</span>
                        <span class="font-mono text-xs text-muted-foreground" x-text="completion + '% complete'"></span>
                    </div>
                    <div class="mt-4 flex items-start gap-4">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-ink to-[#1d6fe0] font-display text-sm font-bold text-white" aria-hidden="true" x-text="initials || '??'"></span>
                        <div class="min-w-0">
                            <p class="font-semibold text-foreground" x-text="p.headline || 'Your headline'"></p>
                            <p class="mt-1 text-sm text-muted-foreground" x-text="meta"></p>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <template x-for="skill in p.skills.slice(0, 6)" :key="skill">
                                    <span class="rounded-lg bg-card px-2.5 py-1 text-xs font-medium text-foreground" x-text="skill"></span>
                                </template>
                            </div>
                            <p class="mt-4 inline-flex items-center gap-2 rounded-lg border border-dashed border-border px-3 py-2 text-xs text-muted-foreground">
                                <x-icon name="lock" class="size-3.5 shrink-0" /> Phone, email and CV file: private until you accept a request
                            </p>
                        </div>
                    </div>
                </div>

                <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="/jobs" class="inline-flex items-center justify-center gap-2 rounded-xl bg-ink px-6 py-3.5 text-sm font-bold text-white transition-all hover:brightness-125">
                        Browse live jobs <x-icon name="arrow-right" class="size-4" />
                    </a>
                    <button type="button" @click="editAgain()" class="{{ $secondary }} px-6 py-3.5">Edit my profile</button>
                    <a href="/cv/builder" class="{{ $secondary }} px-6 py-3.5">Build a CV</a>
                </div>
            </div>
        </div>

        <div x-show="!done" class="mx-auto max-w-7xl px-6 py-12">
            {{-- Employer or admin account --}}
            <div x-show="wrongRole" x-cloak class="mb-8 flex items-start gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 p-5 text-sm text-foreground">
                <span class="mt-0.5 shrink-0 text-amber-600"><x-icon name="alert-triangle" class="size-5" /></span>
                <div>
                    <p class="font-semibold">You are signed in with an employer or admin account.</p>
                    <p class="mt-1 text-muted-foreground">Candidate profiles belong to job seeker accounts. Sign out, then come back here to register as a candidate.</p>
                    <button type="button" @click="$store.account.signOut()" class="mt-3 text-sm font-semibold text-brand underline-offset-4 hover:underline">Sign out</button>
                </div>
            </div>

            {{-- Contact requests from employers --}}
            <section x-show="isCandidate && requests.length > 0" x-cloak class="mb-8 rounded-2xl border border-border/70 bg-card p-6" aria-labelledby="contact-requests-title">
                <h2 id="contact-requests-title" class="flex items-center gap-2 text-base font-semibold text-foreground">
                    <x-icon name="user-check" class="size-4 text-brand" /> Employer contact requests
                    <span x-show="pendingRequests.length" class="rounded-full bg-lime px-2 py-0.5 text-[11px] font-bold text-lime-foreground" x-text="pendingRequests.length + ' new'"></span>
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">Accepting shares your email address with that employer. Declining shares nothing.</p>
                <p x-show="requestError" x-text="requestError" role="alert" class="mt-3 text-sm text-destructive"></p>
                <ul class="mt-4 divide-y divide-border/70">
                    <template x-for="request in requests" :key="request.id">
                        <li class="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="font-semibold text-foreground" x-text="request.employer?.company_name ?? 'An employer'"></p>
                                <p x-show="request.message" class="mt-1 whitespace-pre-line text-sm text-muted-foreground" x-text="request.message"></p>
                                <p class="mt-1 text-xs font-medium" :class="request.status === 'pending' ? 'text-brand' : 'text-muted-foreground'" x-text="requestStatus(request)"></p>
                            </div>
                            <div x-show="request.status === 'pending'" class="flex shrink-0 gap-2">
                                <button type="button" @click="respond(request, 'decline')" :disabled="responding !== null" class="{{ $secondary }} px-4 py-2 text-xs">Decline</button>
                                <button type="button" @click="respond(request, 'accept')" :disabled="responding !== null" class="{{ $primary }} px-4 py-2 text-xs">
                                    <span x-show="responding === request.id"><x-icon name="loader-2" class="size-3.5 animate-spin" /></span>
                                    Accept
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>
            </section>

            <div class="grid gap-8 lg:grid-cols-12">
                {{-- Progress --}}
                <aside class="order-2 lg:order-1 lg:col-span-4" aria-label="Registration progress">
                    <div class="space-y-5 lg:sticky lg:top-24">
                        <ol class="space-y-1 rounded-2xl border border-border/70 bg-card p-4">
                            @foreach ($steps as [$id, $title, $blurb])
                                <li>
                                    <button type="button" @click="goTo({{ $id }})" :disabled="{{ $id }} > step && !existing" :aria-current="step === {{ $id }} ? 'step' : null"
                                            class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition-colors hover:bg-surface disabled:cursor-default disabled:hover:bg-transparent"
                                            :class="step === {{ $id }} ? 'bg-surface' : ''">
                                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg text-sm font-bold"
                                              :class="{{ $id }} < step ? 'bg-brand text-brand-foreground' : (step === {{ $id }} ? 'bg-ink text-lime' : 'bg-surface text-muted-foreground')">
                                            <span x-show="{{ $id }} < step" x-cloak><x-icon name="check" class="size-4 stroke-3" /></span>
                                            <span x-show="{{ $id }} >= step">{{ $id }}</span>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-sm font-semibold" :class="{{ $id }} <= step ? 'text-foreground' : 'text-muted-foreground'">{{ $title }}</span>
                                            <span class="block text-xs text-muted-foreground">{{ $blurb }}</span>
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        </ol>

                        <div class="rounded-2xl border border-border/70 bg-card p-5">
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-semibold text-foreground">Profile strength</span>
                                <span class="font-mono text-xs font-semibold tabular-nums text-brand" x-text="completion + '%'">0%</span>
                            </div>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-surface">
                                <div class="h-full rounded-full bg-brand transition-all duration-500" style="width: 0%" :style="'width:' + completion + '%'"></div>
                            </div>
                            <p class="mt-3 text-xs leading-relaxed text-muted-foreground">
                                A complete profile tells an employer everything they need to decide to get in touch.
                            </p>
                        </div>

                        <div class="rounded-2xl border border-brand/20 bg-brand-soft/50 p-5">
                            <h2 class="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <x-icon name="shield-check" class="size-4 text-brand" /> Who sees what
                            </h2>
                            <p class="mt-2 text-xs leading-relaxed text-muted-foreground">
                                Your profile is never public and never indexed by search engines. The professional half can be shown to employers. The private half is released only when you accept an employer's request.
                            </p>
                            <ul class="mt-3 space-y-2 text-xs text-muted-foreground">
                                @foreach ($visibility as [$shown, $item])
                                    <li class="flex items-center gap-2">
                                        @if ($shown)
                                            <x-icon name="eye" class="size-3.5 shrink-0 text-brand" />
                                            <span>{{ $item }}</span>
                                        @else
                                            <x-icon name="eye-off" class="size-3.5 shrink-0 text-muted-foreground/70" />
                                            <span class="text-muted-foreground/80">{{ $item }} <span class="sr-only">(private)</span></span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <x-ad-slot variant="sidebar" position="cv_register_sidebar" class="!rounded-xl" />
                    </div>
                </aside>

                {{-- Form --}}
                <div class="order-1 lg:order-2 lg:col-span-8">
                    <form x-ref="form" @submit.prevent="next()" novalidate class="scroll-mt-24 rounded-2xl border border-border/70 bg-card p-6 shadow-card md:p-9" aria-label="Candidate profile">
                        <div class="flex items-baseline justify-between gap-4">
                            <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground"
                                x-text="['About you', 'Your profile', 'Preferences', 'CV & privacy'][step - 1]">About you</h2>
                            <span class="shrink-0 text-xs font-semibold uppercase tracking-widest text-muted-foreground" x-text="'Step ' + step + ' of 4'">Step 1 of 4</span>
                        </div>

                        <p x-show="loading" x-cloak class="mt-4 flex items-center gap-2 text-sm text-muted-foreground">
                            <x-icon name="loader-2" class="size-4 animate-spin" /> Loading your saved profile...
                        </p>

                        <div class="mt-7 space-y-6">
                            {{-- Step 1 --}}
                            <div x-show="step === 1" class="space-y-6">
                                <div class="flex items-start gap-3 rounded-xl bg-surface p-4">
                                    <span class="mt-0.5 shrink-0 text-brand"><x-icon name="lock" class="size-4" /></span>
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        Nothing on this step is ever shown publicly. We use it only to reach you when an employer asks to connect.
                                    </p>
                                </div>
                                <label class="{{ $label }}">Full name {!! $req !!}
                                    <input type="text" x-model="p.fullName" autocomplete="name" maxlength="120" placeholder="e.g. Tendai Moyo" class="{{ $input }}">
                                </label>
                                <div class="grid gap-6 sm:grid-cols-2">
                                    <label class="{{ $label }}">Email address {!! $req !!}
                                        <input type="email" x-model="p.email" autocomplete="email" maxlength="190" placeholder="you@email.com" class="{{ $input }}">
                                    </label>
                                    <label class="{{ $label }}">Phone / WhatsApp {!! $req !!}
                                        <input type="tel" x-model="p.phone" autocomplete="tel" maxlength="40" placeholder="+263 77 123 4567" class="{{ $input }}">
                                    </label>
                                </div>
                                <label class="{{ $label }}">Where are you based? {!! $req !!}
                                    <input type="text" x-model="p.location" list="talent-locations" maxlength="120" placeholder="e.g. Harare" class="{{ $input }}">
                                </label>
                                <datalist id="talent-locations">
                                    @foreach ($locations as $location)
                                        <option value="{{ $location }}"></option>
                                    @endforeach
                                </datalist>

                                {{-- Account, for visitors who are not signed in --}}
                                <div x-show="needsAccount" class="rounded-xl border border-border/70 bg-surface/60 p-5">
                                    <p class="flex items-center gap-2 text-sm font-semibold text-foreground"><x-icon name="key-round" class="size-4 text-brand" /> Choose a password</p>
                                    <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                                        This creates your free job seeker account, so you can come back to edit your profile and answer employers.
                                        Already have an account?
                                        <button type="button" @click="signInInstead()" class="font-semibold text-brand underline-offset-4 hover:underline">Sign in</button>
                                    </p>
                                    <div class="mt-4 grid gap-5 sm:grid-cols-2">
                                        <label class="{{ $label }}">Password {!! $req !!}
                                            <input type="password" x-model="password" autocomplete="new-password" minlength="8" maxlength="200" placeholder="At least 8 characters" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }}">Repeat password {!! $req !!}
                                            <input type="password" x-model="passwordConfirmation" autocomplete="new-password" maxlength="200" class="{{ $input }}">
                                        </label>
                                    </div>
                                </div>
                            </div>

                            {{-- Step 2 --}}
                            <div x-show="step === 2" x-cloak class="space-y-6">
                                <label class="{{ $label }}">Professional headline {!! $req !!}
                                    <input type="text" x-model="p.headline" maxlength="70" placeholder="e.g. Senior Full-Stack Engineer" class="{{ $input }}">
                                    <span class="{{ $hint }}">This is the first thing an employer reads. Be specific.</span>
                                </label>
                                <div class="grid gap-6 sm:grid-cols-2">
                                    <label class="{{ $label }}">Industry {!! $req !!}
                                        <select x-model="p.category" class="{{ $input }} cursor-pointer">
                                            <option value="">Select an industry</option>
                                            @foreach ($categories as $category)
                                                <option value="{{ $category }}">{{ $category }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="{{ $label }}">Experience level {!! $req !!}
                                        <select x-model="p.level" class="{{ $input }} cursor-pointer">
                                            <option value="">Select a level</option>
                                            @foreach ($levels as $level)
                                                <option value="{{ $level }}">{{ $level }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="{{ $label }}">Years of experience {!! $req !!}
                                        <input type="number" x-model="p.years" min="0" max="80" step="1" inputmode="numeric" placeholder="e.g. 6" class="{{ $input }}">
                                    </label>
                                    <label class="{{ $label }}">Highest qualification {!! $req !!}
                                        <select x-model="p.education" class="{{ $input }} cursor-pointer">
                                            <option value="">Select a qualification</option>
                                            @foreach ($qualifications as $qualification)
                                                <option value="{{ $qualification }}">{{ $qualification }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>
                                <label class="{{ $label }}">Institution
                                    <input type="text" x-model="p.institution" maxlength="150" placeholder="e.g. University of Zimbabwe" class="{{ $input }}">
                                    <span class="{{ $hint }}">Optional. Shown next to your qualification.</span>
                                </label>

                                <div>
                                    <label for="talent-skill" class="{{ $label }}">Skills {!! $req !!}</label>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-2 rounded-xl border border-border bg-background px-3 py-2.5 transition-colors focus-within:border-brand">
                                        <template x-for="(skill, i) in p.skills" :key="skill">
                                            <span class="inline-flex items-center gap-1 rounded-full bg-brand-soft px-2.5 py-1 text-xs font-semibold text-brand">
                                                <span x-text="skill"></span>
                                                <button type="button" @click="p.skills.splice(i, 1)" class="rounded-full p-0.5 hover:bg-brand/15" :aria-label="'Remove ' + skill"><x-icon name="x" class="size-3" /></button>
                                            </span>
                                        </template>
                                        <input id="talent-skill" type="text" x-model="skillDraft" @keydown="skillKey($event)" @blur="addSkill()" maxlength="100"
                                               :placeholder="p.skills.length ? 'Add another...' : 'e.g. IFRS, Excel, Team leadership'" placeholder="e.g. IFRS, Excel, Team leadership"
                                               class="min-w-40 flex-1 bg-transparent py-1 text-sm text-foreground outline-none placeholder:text-muted-foreground/60">
                                    </div>
                                    <span class="{{ $hint }}">Add at least three, up to 15. Press Enter or a comma after each. <span x-text="p.skills.length">0</span>/15 added.</span>
                                </div>

                                <label class="{{ $label }}">Professional summary {!! $req !!}
                                    <textarea x-model="p.summary" rows="5" maxlength="600"
                                              placeholder="Two or three sentences on what you do, who you've done it for, and one result you're proud of."
                                              class="{{ $input }} resize-y leading-relaxed"></textarea>
                                    <span class="{{ $hint }}"><span x-text="p.summary.length">0</span>/600 characters. Lead with results, not duties.</span>
                                </label>
                            </div>

                            {{-- Step 3 --}}
                            <div x-show="step === 3" x-cloak class="space-y-6">
                                <label class="{{ $label }}">When can you start? {!! $req !!}
                                    <select x-model="p.availability" class="{{ $input }} cursor-pointer">
                                        <option value="">Select your availability</option>
                                        @foreach ($availabilities as $availability)
                                            <option value="{{ $availability }}">{{ $availability }}</option>
                                        @endforeach
                                    </select>
                                </label>

                                <div role="group" aria-labelledby="talent-modes">
                                    <p id="talent-modes" class="{{ $label }}">Preferred work mode {!! $req !!}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($workModes as $mode)
                                            <button type="button" @click="toggle('workModes', '{{ $mode }}')" :aria-pressed="p.workModes.includes('{{ $mode }}') ? 'true' : 'false'"
                                                    class="{{ $chip }}" :class="p.workModes.includes('{{ $mode }}') ? 'border-brand bg-brand-soft text-brand' : 'border-border bg-background text-foreground hover:border-brand/50'">{{ $mode }}</button>
                                        @endforeach
                                    </div>
                                </div>

                                <div role="group" aria-labelledby="talent-types">
                                    <p id="talent-types" class="{{ $label }}">Employment type {!! $req !!}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($employmentTypes as $type)
                                            <button type="button" @click="toggle('employmentTypes', '{{ $type }}')" :aria-pressed="p.employmentTypes.includes('{{ $type }}') ? 'true' : 'false'"
                                                    class="{{ $chip }}" :class="p.employmentTypes.includes('{{ $type }}') ? 'border-brand bg-brand-soft text-brand' : 'border-border bg-background text-foreground hover:border-brand/50'">{{ $type }}</button>
                                        @endforeach
                                    </div>
                                </div>

                                <div role="group" aria-labelledby="talent-salary">
                                    <p id="talent-salary" class="{{ $label }}">Salary expectation (USD / month) {!! $req !!}</p>
                                    <div class="grid grid-cols-2 gap-4">
                                        <input type="number" x-model="p.salaryMin" min="0" step="50" inputmode="numeric" placeholder="From" aria-label="Salary from" class="{{ $input }}">
                                        <input type="number" x-model="p.salaryMax" min="0" step="50" inputmode="numeric" placeholder="To" aria-label="Salary to" class="{{ $input }}">
                                    </div>
                                    <span class="{{ $hint }}">Shown as a range, so employers know whether a role fits before they ask.</span>
                                </div>
                            </div>

                            {{-- Step 4 --}}
                            <div x-show="step === 4" x-cloak class="space-y-6">
                                <div>
                                    <p class="{{ $label }}">Upload your CV</p>
                                    <label class="mt-1.5 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border bg-surface px-6 py-10 text-center transition-colors hover:border-brand"
                                           :class="uploading ? 'pointer-events-none opacity-60' : ''">
                                        <span x-show="!uploading" class="text-muted-foreground"><x-icon name="upload-cloud" class="size-6" /></span>
                                        <span x-show="uploading" x-cloak class="text-muted-foreground"><x-icon name="loader-2" class="size-6 animate-spin" /></span>
                                        <span class="text-sm font-semibold text-foreground"
                                              x-text="uploading ? 'Uploading...' : (cvDocument ? cvDocument.original_name : 'Click to choose your CV file')">Click to choose your CV file</span>
                                        <span class="text-xs text-muted-foreground"
                                              x-text="cvDocument ? fileSize(cvDocument.size) + ' on file. Click to replace it.' : 'No CV yet? Build one free in our CV builder.'">No CV yet? Build one free in our CV builder.</span>
                                        <input type="file" accept=".pdf,.doc,.docx" class="sr-only" @change="chooseFile($event)" aria-label="CV file">
                                    </label>
                                    <span class="{{ $hint }}">PDF or Word, max 5MB. Optional. Kept private in your account.</span>
                                    <p x-show="fileError" x-cloak x-text="fileError" role="alert" class="mt-2 text-sm text-destructive"></p>
                                    <div x-show="cvDocument" x-cloak class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                        <span class="inline-flex items-center gap-1.5 font-medium text-brand"><x-icon name="check-circle-2" class="size-4" /> CV uploaded</span>
                                        <button type="button" @click="openFile()" class="font-semibold text-foreground underline-offset-4 hover:underline">Download</button>
                                        <button type="button" @click="removeFile()" :disabled="uploading" class="font-semibold text-muted-foreground underline-offset-4 hover:text-destructive hover:underline">Remove</button>
                                    </div>
                                </div>

                                <a x-show="!cvDocument" href="/cv/builder" class="inline-flex items-center gap-2 text-sm font-semibold text-brand underline-offset-4 hover:underline">
                                    Build a CV free first <x-icon name="arrow-right" class="size-4" />
                                </a>

                                <div class="flex items-start gap-3 rounded-xl border border-border/70 bg-surface p-5">
                                    <span class="mt-0.5 shrink-0 text-brand"><x-icon name="shield-check" class="size-4" /></span>
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        <span class="block text-sm font-semibold text-foreground">You stay in control</span>
                                        An employer who wants to talk to you sends a contact request. We email you, you accept or decline on this page, and your contact details are shared only when you accept.
                                    </p>
                                </div>

                                <label class="flex cursor-pointer items-start gap-3">
                                    <input type="checkbox" x-model="p.consent" class="mt-0.5 size-4 rounded border-border accent-[var(--brand)]">
                                    <span class="text-sm leading-relaxed text-muted-foreground">
                                        I confirm the information is accurate and I agree to the
                                        <a href="/terms" class="font-semibold text-brand hover:underline">terms</a> and
                                        <a href="/privacy" class="font-semibold text-brand hover:underline">privacy policy</a>.
                                        I can edit my profile at any time.
                                    </span>
                                </label>
                            </div>
                        </div>

                        {{-- Problems --}}
                        <div x-show="errors.length > 0" x-cloak role="alert" class="mt-6 rounded-xl border border-destructive/30 bg-destructive/5 p-4">
                            <p class="text-sm font-semibold text-destructive">Please fix the following before continuing:</p>
                            <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-destructive/90">
                                <template x-for="message in errors" :key="message">
                                    <li x-text="message"></li>
                                </template>
                            </ul>
                            <button x-show="emailTaken" type="button" @click="signInInstead()" class="mt-3 text-sm font-semibold text-brand underline-offset-4 hover:underline">Sign in to that account instead</button>
                        </div>

                        {{-- Controls --}}
                        <div class="mt-8 flex items-center justify-between gap-3 border-t border-border/70 pt-6">
                            <button type="button" @click="back()" x-show="step > 1" x-cloak :disabled="busy" class="{{ $secondary }}">
                                <x-icon name="arrow-left" class="size-4" /> Back
                            </button>
                            <span x-show="step === 1"></span>
                            <button type="submit" :disabled="busy || uploading || wrongRole || loading" class="{{ $primary }}" data-test="talent-next">
                                <span x-show="busy" x-cloak><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                <span x-text="busy ? 'Saving...' : (step === 4 ? 'Save my profile' : (step === 1 && needsAccount ? 'Create account and continue' : 'Save and continue'))">Continue</span>
                                <span x-show="!busy"><x-icon name="arrow-right" class="size-4" /></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Ad above the footer: it stays when the form gives way to the "saved" message. --}}
    <div class="mx-auto max-w-7xl px-6 pb-12"><x-ad-slot variant="leaderboard" position="cv_register_bottom" /></div>
</div>
@endsection
