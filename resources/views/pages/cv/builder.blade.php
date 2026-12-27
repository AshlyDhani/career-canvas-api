@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/cv.js')
@endpush

@php
    use App\Domains\Candidate\Models\CvTemplate;

    // The free templates the API can render to PDF. Read from the same table the
    // API validates against, so the picker never offers a template it would refuse.
    $templates = rescue(fn () => CvTemplate::query()
        ->where('is_active', true)->where('is_premium', false)
        ->orderBy('sort_order')->get(['key', 'name', 'description'])
        ->map(fn ($t) => ['key' => $t->key, 'name' => $t->name, 'description' => $t->description])
        ->values()->all(), [], false);

    if ($templates === []) {
        $templates = [['key' => 'ats-classic', 'name' => 'ATS Classic', 'description' => 'Single-column serif layout with clear section headings.']];
    }

    // Free PDFs carry this line at the foot of each page (see CvWatermark).
    $showWatermark = (bool) config('site.cv.watermark', true);
    $watermark = \App\Domains\Candidate\Support\CvWatermark::text();
    $cheapest = min((array) config('monetization.cv_packages', [1000]));
    $fromPrice = '$'.rtrim(rtrim(number_format($cheapest / 100, 2), '0'), '.');

    $steps = [
        ['user', 'Contact details', 'Name, title, phone, email, location'],
        ['pen-line', 'Professional summary', 'Two or three lines that sell you'],
        ['briefcase', 'Work experience', 'Roles, dates and achievements'],
        ['award', 'Education', 'Qualifications and certificates'],
        ['sparkles', 'Skills & languages', "What you're good at"],
        ['download', 'Template & download', 'Pick a look, export your CV'],
    ];

    $perks = [
        ['layout-template', 'ATS-safe templates', 'Clean single-column layouts that applicant tracking software reads without tripping up.'],
        ['eye', 'Live preview', 'Your CV takes shape beside the form as you type, so you always see what an employer will.'],
        ['download', 'Free PDF download', 'Download your CV as a PDF as many times as you need.'.($showWatermark ? ' Free CVs carry one small line at the foot of the page.' : '')],
    ];

    $faqs = [
        ['Is the CV builder really free?', 'Yes. Filling in your CV, previewing it and downloading the PDF cost nothing.'.($showWatermark ? ' A free CV carries one small "'.$watermark.'" line at the foot of each page; it comes off when you buy any CV writing package.' : '')],
        ['Do I need an account?', 'You can fill in the whole CV and preview it without one. A free job seeker account is only needed to save the CV and create the PDF, so you can come back and update it for your next application.'],
        ['Will my CV pass applicant tracking systems (ATS)?', 'The templates are single-column with standard section headings and real text (not images), which is what applicant tracking systems read most reliably.'],
        ['Is my CV shared with employers?', 'No. A CV you build here stays private in your account. Employers only see it when you send it with an application.'],
        ['Can I edit my CV later?', 'Yes. Sign in on any device and the builder opens with your saved CV. Change anything, save, and download a fresh PDF.'],
        ['What if I would rather have it written for me?', 'Our professional writers can do the whole thing: see the CV writing packages.'],
    ];

    $locations = ['Harare', 'Bulawayo', 'Mutare', 'Gweru', 'Kwekwe', 'Masvingo', 'Chitungwiza', 'Victoria Falls'];

    $input = 'mt-1.5 block w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm text-foreground outline-none transition-colors placeholder:text-muted-foreground/60 focus:border-brand';
    $label = 'block text-sm font-medium text-foreground';
    $primary = 'inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-5 py-3 text-sm font-bold text-lime-foreground transition-all hover:brightness-105 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60';
    $secondary = 'inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-card px-5 py-3 text-sm font-semibold text-foreground transition-colors hover:border-brand/50 hover:text-brand disabled:cursor-not-allowed disabled:opacity-60';
    $iconButton = 'inline-flex size-8 items-center justify-center rounded-lg border border-border text-muted-foreground transition-colors hover:border-brand/50 hover:text-brand disabled:opacity-40';
    $addButton = 'inline-flex items-center gap-2 rounded-xl border border-dashed border-border px-4 py-2.5 text-sm font-semibold text-brand transition-colors hover:border-brand/60 hover:bg-brand-soft';
@endphp

@section('content')
<style>
    /* Below the lg breakpoint the preview is a separate screen, opened from the editor. */
    .cv-preview-col { display: none; }
    .cv-preview-col.is-open { display: block; }
    @media (min-width: 1024px) { .cv-preview-col { display: block; } }

    /* The on-screen preview mirrors the PDF templates in resources/views/cv. */
    .cvp { background: #fff; color: #1a1a1a; padding: 30px 32px; font-size: 11.5px; line-height: 1.5; min-height: 560px; overflow-wrap: anywhere; }
    .cvp-name { font-size: 24px; font-weight: 700; line-height: 1.15; margin: 0; }
    .cvp-headline { font-size: 13px; color: #333; margin-top: 3px; }
    .cvp-contact { font-size: 10.5px; color: #444; margin-top: 5px; white-space: pre-wrap; }
    .cvp-section { margin-top: 15px; }
    .cvp-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; border-bottom: 1px solid #999; padding-bottom: 2px; margin: 0 0 7px; }
    .cvp-entry { margin-bottom: 9px; }
    .cvp-entry-head { display: flex; justify-content: space-between; gap: 12px; }
    .cvp-entry-title { font-weight: 700; }
    .cvp-entry-period { color: #555; font-size: 10.5px; white-space: nowrap; }
    .cvp-entry-sub { font-style: italic; color: #444; font-size: 11px; }
    .cvp ul { list-style: disc; padding-left: 17px; margin-top: 3px; }
    .cvp li { margin-bottom: 2px; }
    .cvp-text { white-space: pre-line; }
    .cvp-muted { color: #9aa0a6; }
    .cvp-watermark { margin-top: 28px; text-align: center; font-family: ui-sans-serif, system-ui, sans-serif; font-size: 8.5px; letter-spacing: 0.3px; color: #9aa3ad; }

    .cvp-ats-classic { font-family: Georgia, 'Times New Roman', serif; }
    .cvp-ats-classic .cvp-header { border-bottom: 2px solid #1a1a1a; padding-bottom: 10px; }
    .cvp-ats-classic .cvp-headline { font-style: italic; }

    .cvp-ats-modern { font-family: Helvetica, Arial, sans-serif; color: #202124; }
    .cvp-ats-modern .cvp-name { color: #0f766e; }
    .cvp-ats-modern .cvp-title { color: #0f766e; border-bottom: 2px solid #0f766e; letter-spacing: 1.5px; font-size: 11.5px; }
    .cvp-ats-modern .cvp-entry-sub { color: #0f766e; font-style: normal; }

    .cvp-ats-minimal { font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 10.5px; line-height: 1.38; }
    .cvp-ats-minimal .cvp-name { font-size: 18px; }
    .cvp-ats-minimal .cvp-headline { font-size: 11px; }
    .cvp-ats-minimal .cvp-contact { font-size: 9.5px; margin-top: 2px; }
    .cvp-ats-minimal .cvp-section { margin-top: 10px; }
    .cvp-ats-minimal .cvp-title { font-size: 10.5px; letter-spacing: 0.5px; border-bottom: 1px solid #ccc; margin-bottom: 4px; }
    .cvp-ats-minimal .cvp-entry { margin-bottom: 6px; }
    .cvp-ats-minimal .cvp-entry-sub { font-style: normal; font-size: 10px; }
</style>

{{-- Hero --}}
<section class="relative overflow-hidden bg-ink text-white">
    <div class="pointer-events-none absolute inset-0">
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_100%_80%_at_50%_-10%,#12305c_0%,transparent_60%)]"></div>
        <div class="absolute -right-24 top-1/2 size-[420px] -translate-y-1/2 rounded-full bg-lime/10 blur-[90px]"></div>
    </div>
    <div class="relative mx-auto max-w-7xl px-6 pb-12 pt-12 lg:pb-14 lg:pt-16">
        <a href="/cv" class="inline-flex items-center gap-2 text-sm font-medium text-white/60 transition-colors hover:text-white">
            <x-icon name="arrow-left" class="size-4" /> Back to CV services
        </a>
        <div class="mt-6 max-w-3xl">
            <span class="animate-fade-up inline-flex items-center gap-2 rounded-full border border-lime/30 bg-lime/10 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-lime">
                <x-icon name="wand-2" class="size-3.5" /> Free CV builder
            </span>
            <h1 class="animate-fade-up stagger-1 mt-5 font-display text-4xl font-semibold leading-[1.05] tracking-tight sm:text-5xl">
                Build your CV for free, <span class="text-lime">step by step.</span>
            </h1>
            <p class="animate-fade-up stagger-2 mt-4 max-w-2xl text-lg text-white/60">
                Fill in six short sections, watch your CV take shape as you type, then download it as a clean, ATS-safe PDF. No design skills needed.
            </p>
        </div>
    </div>
</section>

{{-- The builder --}}
<section class="bg-surface" x-data="cvBuilder({{ Js::from($templates) }})">
    <div class="mx-auto max-w-7xl px-6 py-10 lg:py-14">
        {{-- Ad under the hero. --}}
        <x-ad-slot variant="leaderboard" position="cv_builder_top" class="mb-8" />

        <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,460px)] xl:grid-cols-[minmax(0,1fr)_minmax(0,520px)]">

            {{-- Editor --}}
            <div x-ref="editor" class="min-w-0 scroll-mt-24" :class="showPreview ? 'hidden lg:block' : ''">
                {{-- Step navigation --}}
                <nav aria-label="CV sections" class="-mx-1 overflow-x-auto pb-2">
                    <ol class="flex gap-2 px-1 max-sm:min-w-max sm:flex-wrap">
                        @foreach ($steps as $i => [$icon, $name, $note])
                            <li>
                                <button type="button" @click="go({{ $i }})" :aria-current="step === {{ $i }} ? 'step' : null"
                                        class="inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-xs font-semibold transition-colors"
                                        :class="step === {{ $i }} ? 'border-ink bg-ink text-white' : 'border-border bg-card text-muted-foreground hover:border-brand/50 hover:text-foreground'">
                                    <span class="flex size-5 items-center justify-center rounded-full text-[11px]"
                                          :class="step === {{ $i }} ? 'bg-lime text-lime-foreground' : 'bg-surface text-muted-foreground'">{{ $i + 1 }}</span>
                                    {{ $name }}
                                </button>
                            </li>
                        @endforeach
                    </ol>
                </nav>

                <div class="mt-4 rounded-2xl border border-border/70 bg-card p-6 shadow-card sm:p-8">
                    {{-- Messages --}}
                    <div x-show="wrongRole" x-cloak class="mb-6 flex items-start gap-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-foreground">
                        <span class="mt-0.5 shrink-0 text-amber-600"><x-icon name="alert-triangle" class="size-4" /></span>
                        <p>You are signed in with an employer or admin account. You can try the builder, but saving and downloading a CV needs a job seeker account.</p>
                    </div>
                    <p x-show="notice" x-cloak role="status" class="mb-6 flex items-start gap-2 rounded-xl border border-brand/20 bg-brand-soft px-4 py-3 text-sm text-foreground">
                        <span class="mt-0.5 shrink-0 text-brand"><x-icon name="check-circle-2" class="size-4" /></span>
                        <span x-text="notice"></span>
                    </p>
                    <p x-show="error" x-cloak role="alert" class="mb-6 flex items-start gap-2 rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive">
                        <span class="mt-0.5 shrink-0"><x-icon name="alert-circle" class="size-4" /></span>
                        <span x-text="error"></span>
                    </p>

                    {{-- 1. Contact details --}}
                    <div x-show="step === 0">
                        <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Contact details</h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">How an employer reaches you. This is the heading of your CV.</p>
                        <div class="mt-6 grid gap-5 sm:grid-cols-2">
                            <label class="{{ $label }} sm:col-span-2">Full name
                                <input type="text" x-model="contact.name" autocomplete="name" maxlength="120" placeholder="e.g. Tendai Moyo" class="{{ $input }}">
                            </label>
                            <label class="{{ $label }} sm:col-span-2">Professional title
                                <input type="text" x-model="contact.headline" maxlength="120" placeholder="e.g. Senior Accountant" class="{{ $input }}">
                            </label>
                            <label class="{{ $label }}">Email address
                                <input type="email" x-model="contact.email" autocomplete="email" maxlength="190" placeholder="you@example.com" class="{{ $input }}">
                            </label>
                            <label class="{{ $label }}">Phone number
                                <input type="tel" x-model="contact.phone" autocomplete="tel" maxlength="40" placeholder="e.g. 0771 234 567" class="{{ $input }}">
                            </label>
                            <label class="{{ $label }} sm:col-span-2">Location
                                <input type="text" x-model="contact.location" list="cv-locations" maxlength="120" placeholder="e.g. Harare" class="{{ $input }}">
                            </label>
                            <datalist id="cv-locations">
                                @foreach ($locations as $location)
                                    <option value="{{ $location }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                    </div>

                    {{-- 2. Summary --}}
                    <div x-show="step === 1" x-cloak>
                        <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Professional summary</h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">Two or three sentences: who you are, your strongest experience, and what you are looking for.</p>
                        <label class="{{ $label }} mt-6">Summary
                            <textarea x-model="summary" rows="6" maxlength="1200"
                                      placeholder="e.g. Chartered accountant with 6 years in audit and financial reporting across retail and mining. Led month-end close for a 40-branch group and cut reporting time by a third."
                                      class="{{ $input }} resize-y leading-relaxed"></textarea>
                        </label>
                        <p class="mt-1.5 text-xs text-muted-foreground"><span x-text="summary.length">0</span> / 1200 characters. Aim for 200 to 500.</p>
                    </div>

                    {{-- 3. Experience --}}
                    <div x-show="step === 2" x-cloak>
                        <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Work experience</h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">Most recent role first. Write achievements, not duties, and put numbers on them where you can.</p>
                        <div class="mt-6 space-y-5">
                            <template x-for="(item, i) in experience" :key="i">
                                <div role="group" class="rounded-xl border border-border/70 bg-surface/60 p-5">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold text-foreground" x-text="item.title || 'Role ' + (i + 1)"></p>
                                        <div class="flex gap-1.5">
                                            <button type="button" @click="move('experience', i, -1)" :disabled="i === 0" class="{{ $iconButton }}" aria-label="Move this role up"><x-icon name="arrow-up" class="size-4" /></button>
                                            <button type="button" @click="move('experience', i, 1)" :disabled="i === experience.length - 1" class="{{ $iconButton }}" aria-label="Move this role down"><x-icon name="arrow-down" class="size-4" /></button>
                                            <button type="button" @click="remove('experience', i)" class="{{ $iconButton }} hover:border-destructive/50 hover:text-destructive" aria-label="Remove this role"><x-icon name="trash-2" class="size-4" /></button>
                                        </div>
                                    </div>
                                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                        <label class="{{ $label }}">Job title
                                            <input type="text" x-model="item.title" maxlength="120" placeholder="e.g. Accountant" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }}">Company
                                            <input type="text" x-model="item.company" maxlength="120" placeholder="e.g. Delta Corporation" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }} sm:col-span-2">Location <span class="font-normal text-muted-foreground">(optional)</span>
                                            <input type="text" x-model="item.location" maxlength="120" placeholder="e.g. Harare" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }}">Start
                                            <input type="text" x-model="item.start" maxlength="30" placeholder="e.g. Mar 2021" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }}">End
                                            <input type="text" x-model="item.end" :disabled="item.current" maxlength="30" :placeholder="item.current ? 'Present' : 'e.g. Jun 2024'" class="{{ $input }} disabled:opacity-50">
                                        </label>
                                        <label class="flex items-center gap-2 text-sm text-foreground sm:col-span-2">
                                            <input type="checkbox" x-model="item.current" class="size-4 rounded border-border accent-[var(--brand)]"> I currently work here
                                        </label>
                                        <label class="{{ $label }} sm:col-span-2">Achievements <span class="font-normal text-muted-foreground">(one per line)</span>
                                            <textarea x-model="item.bullets" rows="4" maxlength="2000"
                                                      placeholder="Reduced month-end close from 10 days to 6&#10;Managed a team of 4 accounts clerks"
                                                      class="{{ $input }} resize-y leading-relaxed"></textarea>
                                        </label>
                                    </div>
                                </div>
                            </template>
                        </div>
                        <button type="button" @click="addExperience()" class="{{ $addButton }} mt-5"><x-icon name="plus" class="size-4" /> Add another role</button>
                    </div>

                    {{-- 4. Education --}}
                    <div x-show="step === 3" x-cloak>
                        <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Education</h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">Your highest qualification first.</p>
                        <div class="mt-6 space-y-5">
                            <template x-for="(item, i) in education" :key="i">
                                <div role="group" class="rounded-xl border border-border/70 bg-surface/60 p-5">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold text-foreground" x-text="item.qualification || 'Qualification ' + (i + 1)"></p>
                                        <div class="flex gap-1.5">
                                            <button type="button" @click="move('education', i, -1)" :disabled="i === 0" class="{{ $iconButton }}" aria-label="Move this qualification up"><x-icon name="arrow-up" class="size-4" /></button>
                                            <button type="button" @click="move('education', i, 1)" :disabled="i === education.length - 1" class="{{ $iconButton }}" aria-label="Move this qualification down"><x-icon name="arrow-down" class="size-4" /></button>
                                            <button type="button" @click="remove('education', i)" class="{{ $iconButton }} hover:border-destructive/50 hover:text-destructive" aria-label="Remove this qualification"><x-icon name="trash-2" class="size-4" /></button>
                                        </div>
                                    </div>
                                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                        <label class="{{ $label }} sm:col-span-2">Qualification
                                            <input type="text" x-model="item.qualification" maxlength="160" placeholder="e.g. BCom Accounting (Honours)" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }} sm:col-span-2">School, college or university
                                            <input type="text" x-model="item.institution" maxlength="160" placeholder="e.g. University of Zimbabwe" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }}">Start year
                                            <input type="text" x-model="item.start" maxlength="20" placeholder="e.g. 2015" class="{{ $input }}">
                                        </label>
                                        <label class="{{ $label }}">End year
                                            <input type="text" x-model="item.end" maxlength="20" placeholder="e.g. 2018" class="{{ $input }}">
                                        </label>
                                    </div>
                                </div>
                            </template>
                        </div>
                        <button type="button" @click="addEducation()" class="{{ $addButton }} mt-5"><x-icon name="plus" class="size-4" /> Add another qualification</button>

                        <h3 class="mt-9 text-base font-semibold text-foreground">Certificates and short courses <span class="font-normal text-muted-foreground">(optional)</span></h3>
                        <div class="mt-4 space-y-4">
                            <template x-for="(item, i) in certifications" :key="i">
                                <div class="grid gap-3 rounded-xl border border-border/70 bg-surface/60 p-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,2fr)_minmax(0,1fr)_auto] sm:items-end">
                                    <label class="{{ $label }}">Certificate
                                        <input type="text" x-model="item.title" maxlength="160" placeholder="e.g. ACCA Part 2" class="{{ $input }}">
                                    </label>
                                    <label class="{{ $label }}">Issued by
                                        <input type="text" x-model="item.issuer" maxlength="160" placeholder="e.g. ACCA" class="{{ $input }}">
                                    </label>
                                    <label class="{{ $label }}">Year
                                        <input type="text" x-model="item.year" maxlength="20" placeholder="2023" class="{{ $input }}">
                                    </label>
                                    <button type="button" @click="remove('certifications', i)" class="{{ $iconButton }} mb-1 hover:border-destructive/50 hover:text-destructive" aria-label="Remove this certificate"><x-icon name="trash-2" class="size-4" /></button>
                                </div>
                            </template>
                        </div>
                        <button type="button" @click="addCertification()" class="{{ $addButton }} mt-4"><x-icon name="plus" class="size-4" /> Add a certificate</button>
                    </div>

                    {{-- 5. Skills and languages --}}
                    <div x-show="step === 4" x-cloak>
                        <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Skills &amp; languages</h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">Use the same words the job adverts use. Press Enter or a comma after each one.</p>

                        <div class="mt-6">
                            <label for="cv-skill" class="{{ $label }}">Skills</label>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2 rounded-xl border border-border bg-background px-3 py-2.5 transition-colors focus-within:border-brand">
                                <template x-for="(skill, i) in skills" :key="skill">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-brand-soft px-2.5 py-1 text-xs font-semibold text-brand">
                                        <span x-text="skill"></span>
                                        <button type="button" @click="remove('skills', i)" class="rounded-full p-0.5 hover:bg-brand/15" :aria-label="'Remove ' + skill"><x-icon name="x" class="size-3" /></button>
                                    </span>
                                </template>
                                <input id="cv-skill" type="text" x-model="skillDraft" @keydown="tagKey($event, 'skills', 'skillDraft')" @blur="addTag('skills', 'skillDraft')" maxlength="60"
                                       placeholder="e.g. Financial reporting" class="min-w-40 flex-1 bg-transparent py-1 text-sm text-foreground outline-none placeholder:text-muted-foreground/60">
                            </div>
                            <p class="mt-1.5 text-xs text-muted-foreground"><span x-text="skills.length">0</span> added. Six to twelve is a good number.</p>
                        </div>

                        <div class="mt-6">
                            <label for="cv-language" class="{{ $label }}">Languages <span class="font-normal text-muted-foreground">(optional)</span></label>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2 rounded-xl border border-border bg-background px-3 py-2.5 transition-colors focus-within:border-brand">
                                <template x-for="(language, i) in languages" :key="language">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-brand-soft px-2.5 py-1 text-xs font-semibold text-brand">
                                        <span x-text="language"></span>
                                        <button type="button" @click="remove('languages', i)" class="rounded-full p-0.5 hover:bg-brand/15" :aria-label="'Remove ' + language"><x-icon name="x" class="size-3" /></button>
                                    </span>
                                </template>
                                <input id="cv-language" type="text" x-model="languageDraft" @keydown="tagKey($event, 'languages', 'languageDraft')" @blur="addTag('languages', 'languageDraft')" maxlength="60"
                                       placeholder="e.g. English (fluent)" class="min-w-40 flex-1 bg-transparent py-1 text-sm text-foreground outline-none placeholder:text-muted-foreground/60">
                            </div>
                        </div>
                    </div>

                    {{-- 6. Template and download --}}
                    <div x-show="step === 5" x-cloak>
                        <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Template &amp; download</h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">Pick a look. All three are ATS-safe, and you can switch at any time.</p>

                        <div class="mt-6 grid gap-3 sm:grid-cols-3" role="radiogroup" aria-label="CV template">
                            @foreach ($templates as $template)
                                <button type="button" role="radio" @click="template = '{{ $template['key'] }}'" :aria-checked="template === '{{ $template['key'] }}' ? 'true' : 'false'"
                                        class="rounded-xl border p-4 text-left transition-colors"
                                        :class="template === '{{ $template['key'] }}' ? 'border-brand bg-brand-soft ring-1 ring-brand' : 'border-border bg-background hover:border-brand/50'">
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-semibold text-foreground">{{ $template['name'] }}</span>
                                        <span x-show="template === '{{ $template['key'] }}'" class="text-brand"><x-icon name="check-circle-2" class="size-4" /></span>
                                    </span>
                                    <span class="mt-1.5 block text-xs leading-relaxed text-muted-foreground">{{ $template['description'] }}</span>
                                </button>
                            @endforeach
                        </div>

                        <label class="{{ $label }} mt-6">Name this CV <span class="font-normal text-muted-foreground">(optional, only you see it)</span>
                            <input type="text" x-model="title" maxlength="120" :placeholder="(contact.name || 'Your name') + ' CV'" placeholder="Your name CV" class="{{ $input }}">
                        </label>

                        <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                            <button type="button" @click="download()" :disabled="downloading || saving" class="{{ $primary }}" data-test="cv-download">
                                <span x-show="downloading" x-cloak><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                <span x-show="!downloading"><x-icon name="download" class="size-4" /></span>
                                <span x-text="downloading ? 'Creating your PDF...' : 'Download PDF'">Download PDF</span>
                            </button>
                            <button type="button" @click="save()" :disabled="saving || downloading" class="{{ $secondary }}" data-test="cv-save">
                                <span x-show="saving && !downloading" x-cloak><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                <span x-show="!(saving && !downloading)"><x-icon name="save" class="size-4" /></span>
                                <span x-text="saving && !downloading ? 'Saving...' : 'Save to my account'">Save to my account</span>
                            </button>
                        </div>

                        @if ($showWatermark)
                        <div x-show="watermarked" class="mt-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5 text-xs leading-relaxed text-amber-900" data-test="cv-watermark-note">
                            <span class="mt-0.5 shrink-0"><x-icon name="info" class="size-4" /></span>
                            <p>
                                Free CVs carry one small line at the foot of each page: <span class="font-semibold">{{ $watermark }}</span>.
                                Want it gone? <a href="/cv#packages" class="font-semibold underline underline-offset-2 hover:text-amber-950">Get your CV professionally written from {{ $fromPrice }}</a> and every download is clean.
                            </p>
                        </div>
                        @endif

                        <p x-show="savedAt && !dirty" x-cloak class="mt-3 flex items-center gap-1.5 text-xs font-medium text-brand" data-test="cv-saved">
                            <x-icon name="check" class="size-3.5" /> Saved to your account.
                        </p>
                        <p x-show="!$store.account.user" class="mt-4 flex items-start gap-2 text-xs leading-relaxed text-muted-foreground">
                            <span class="mt-0.5 shrink-0"><x-icon name="lock" class="size-3.5" /></span>
                            Saving and the PDF need a free job seeker account, so your CV is there when you come back. What you have typed is kept in this browser until then.
                        </p>
                    </div>

                    {{-- Step controls --}}
                    <div class="mt-8 flex items-center justify-between gap-3 border-t border-border/70 pt-6">
                        <button type="button" @click="go(step - 1)" x-show="step > 0" x-cloak class="{{ $secondary }} px-4 py-2.5">
                            <x-icon name="arrow-left" class="size-4" /> Back
                        </button>
                        <button type="button" @click="startOver()" x-show="step === 0" class="text-xs font-medium text-muted-foreground underline-offset-4 hover:text-destructive hover:underline">Start over</button>
                        <button type="button" @click="go(step + 1)" x-show="step < steps.length - 1" class="{{ $primary }} px-5 py-2.5">
                            <span x-text="'Next: ' + (steps[step + 1]?.label ?? '')">Next: Professional summary</span>
                            <x-icon name="arrow-right" class="size-4" />
                        </button>
                    </div>
                </div>

                {{-- Mobile: jump to the preview --}}
                <button type="button" @click="showPreview = true; window.scrollTo({ top: $root.offsetTop - 70, behavior: 'smooth' })" class="{{ $secondary }} mt-4 w-full lg:hidden">
                    <x-icon name="eye" class="size-4" /> Preview my CV
                </button>
            </div>

            {{-- Live preview --}}
            <aside class="cv-preview-col min-w-0" :class="{ 'is-open': showPreview }" aria-label="CV preview">
                <div class="lg:sticky lg:top-24">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-muted-foreground">
                            <x-icon name="eye" class="size-3.5" /> Live preview
                            <span class="normal-case tracking-normal text-muted-foreground/70" x-text="templateName ? '· ' + templateName : ''"></span>
                        </p>
                        <div class="flex items-center gap-2">
                            <span class="hidden h-1.5 w-24 overflow-hidden rounded-full bg-border sm:block" aria-hidden="true">
                                <span class="block h-full rounded-full bg-brand transition-all" :style="'width:' + completion + '%'"></span>
                            </span>
                            <span class="text-xs font-semibold text-muted-foreground" x-text="completion + '% complete'"></span>
                        </div>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-border/70 shadow-card lg:max-h-[calc(100vh-9rem)] lg:overflow-y-auto">
                        <div class="cvp" :class="'cvp-' + template" data-test="cv-preview">
                            <div class="cvp-header">
                                <p class="cvp-name" :class="contact.name.trim() ? '' : 'cvp-muted'" x-text="contact.name.trim() || 'Your Name'">Your Name</p>
                                <p class="cvp-headline" x-show="contact.headline.trim()" x-text="contact.headline"></p>
                                <p class="cvp-contact" :class="contactLine ? '' : 'cvp-muted'" x-text="contactLine || 'email  ·  phone  ·  location'">email  ·  phone  ·  location</p>
                            </div>

                            <div class="cvp-section" x-show="summary.trim()">
                                <p class="cvp-title">Summary</p>
                                <p class="cvp-text" x-text="summary.trim()"></p>
                            </div>

                            <div class="cvp-section" x-show="filledExperience.length">
                                <p class="cvp-title">Experience</p>
                                <template x-for="(item, i) in filledExperience" :key="i">
                                    <div class="cvp-entry">
                                        <div class="cvp-entry-head">
                                            <span class="cvp-entry-title" x-text="item.title"></span>
                                            <span class="cvp-entry-period" x-text="period(item.start, expEnd(item))"></span>
                                        </div>
                                        <p class="cvp-entry-sub" x-show="item.company.trim() || item.location.trim()" x-text="[item.company, item.location].map((v) => v.trim()).filter(Boolean).join('  ·  ')"></p>
                                        <ul x-show="bullets(item.bullets).length">
                                            <template x-for="(bullet, b) in bullets(item.bullets)" :key="b">
                                                <li x-text="bullet"></li>
                                            </template>
                                        </ul>
                                    </div>
                                </template>
                            </div>

                            <div class="cvp-section" x-show="filledEducation.length">
                                <p class="cvp-title">Education</p>
                                <template x-for="(item, i) in filledEducation" :key="i">
                                    <div class="cvp-entry">
                                        <div class="cvp-entry-head">
                                            <span class="cvp-entry-title" x-text="item.qualification"></span>
                                            <span class="cvp-entry-period" x-text="period(item.start, item.end)"></span>
                                        </div>
                                        <p class="cvp-entry-sub" x-show="item.institution.trim()" x-text="item.institution"></p>
                                    </div>
                                </template>
                            </div>

                            <div class="cvp-section" x-show="filledCertifications.length">
                                <p class="cvp-title">Certifications</p>
                                <template x-for="(item, i) in filledCertifications" :key="i">
                                    <div class="cvp-entry">
                                        <div class="cvp-entry-head">
                                            <span class="cvp-entry-title" x-text="item.title"></span>
                                            <span class="cvp-entry-period" x-text="item.year"></span>
                                        </div>
                                        <p class="cvp-entry-sub" x-show="item.issuer.trim()" x-text="item.issuer"></p>
                                    </div>
                                </template>
                            </div>

                            <div class="cvp-section" x-show="skills.length">
                                <p class="cvp-title">Skills</p>
                                <p x-text="skills.join('  ·  ')"></p>
                            </div>

                            <div class="cvp-section" x-show="languages.length">
                                <p class="cvp-title">Languages</p>
                                <p x-text="languages.join('  ·  ')"></p>
                            </div>

                            <p class="cvp-section cvp-muted" x-show="isEmpty">Start typing and your CV appears here.</p>
                            @if ($showWatermark)<p class="cvp-watermark" x-show="watermarked" data-test="cv-preview-watermark">{{ $watermark }}</p>@endif
                        </div>
                    </div>

                    <button type="button" @click="showPreview = false" class="{{ $secondary }} mt-4 w-full lg:hidden">
                        <x-icon name="pencil" class="size-4" /> Back to editing
                    </button>
                </div>
            </aside>
        </div>

        {{-- Ad under the builder. --}}
        <x-ad-slot variant="leaderboard" position="cv_builder_middle" class="mt-10" />
    </div>
</section>

{{-- What you get --}}
<section class="bg-background">
    <div class="mx-auto max-w-7xl px-6 py-16 lg:py-20">
        @include('pages.cv._heading', [
            'eyebrow' => 'Why use it',
            'title' => 'Everything you need for a CV that <em class="not-italic text-brand">gets read</em>',
            'subtitle' => 'Free to use from the first field to the finished PDF.',
        ])
        <div class="mt-10 grid gap-5 md:grid-cols-3">
            @foreach ($perks as [$icon, $title, $text])
                <div class="rounded-2xl border border-border/70 bg-card p-6">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$icon" class="size-5" /></span>
                    <h3 class="mt-4 text-base font-semibold text-foreground">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $text }}</p>
                </div>
            @endforeach
        </div>

        {{-- Ad between the benefits and the steps. --}}
        <x-ad-slot variant="native" position="cv_builder_guide" class="mt-12" />

        <div class="mt-12 grid gap-10 lg:grid-cols-2">
            <div>
                <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">Six steps to a finished CV</h2>
                <ol class="mt-6 space-y-3">
                    @foreach ($steps as $i => [$icon, $name, $note])
                        <li class="flex items-center gap-4 rounded-xl border border-border/70 bg-card px-4 py-3.5">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-ink text-sm font-semibold text-lime">{{ $i + 1 }}</span>
                            <span>
                                <span class="block text-sm font-semibold text-foreground">{{ $name }}</span>
                                <span class="block text-xs text-muted-foreground">{{ $note }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </div>

            <div>
                <h2 class="font-display text-2xl font-semibold tracking-tight text-foreground">CV builder questions</h2>
                <div class="mt-6 divide-y divide-border/70 rounded-2xl border border-border/70 bg-card" x-data="{ open: 0 }">
                    @foreach ($faqs as $i => [$question, $answer])
                        <div>
                            <h3>
                                <button type="button" @click="open = open === {{ $i }} ? null : {{ $i }}" :aria-expanded="open === {{ $i }} ? 'true' : 'false'"
                                        class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left text-sm font-semibold text-foreground">
                                    {{ $question }}
                                    <span class="shrink-0 text-muted-foreground transition-transform" :class="open === {{ $i }} ? 'rotate-180' : ''"><x-icon name="chevron-down" class="size-4" /></span>
                                </button>
                            </h3>
                            <div x-show="open === {{ $i }}" @if ($i !== 0) x-cloak @endif class="px-5 pb-4 text-sm leading-relaxed text-muted-foreground">
                                {{ $answer }}
                                @if ($loop->last)
                                    <a href="/cv#packages" class="font-semibold text-brand underline-offset-4 hover:underline">View packages</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Ad above the footer. --}}
        <x-ad-slot variant="leaderboard" position="cv_builder_bottom" class="mt-14" />
    </div>
</section>
@endsection
