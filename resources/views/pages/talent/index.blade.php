@extends('layouts.app')

@section('content')
<div class="bg-background">
    <section class="bg-ink text-white">
        <div class="mx-auto max-w-5xl px-6 pb-16 pt-20">
            <span class="inline-flex items-center gap-2 rounded-full border border-lime/30 bg-lime/10 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-lime">
                <x-icon name="users" class="size-3.5" /> Candidates and employers
            </span>
            <h1 class="mt-6 font-display text-4xl font-semibold leading-[1.05] tracking-tight sm:text-5xl">
                Be found by employers. <span class="text-lime">On your terms.</span>
            </h1>
            <p class="mt-4 max-w-2xl text-lg text-white/65">
                Register a free candidate profile and build an ATS-ready CV. Employers can ask to contact you, and your details are only shared if you say yes.
            </p>
        </div>
    </section>

    <section class="mx-auto grid max-w-5xl gap-6 px-6 py-16 md:grid-cols-2">
        <article class="flex flex-col rounded-2xl border border-border/70 bg-card p-8">
            <span class="flex size-11 items-center justify-center rounded-xl bg-surface text-brand ring-1 ring-border/60"><x-icon name="file-text" class="size-5" /></span>
            <h2 class="mt-5 font-display text-2xl font-semibold tracking-tight text-foreground">I am looking for work</h2>
            <p class="mt-2 flex-1 text-muted-foreground">Create your profile, build a CV and apply to live vacancies. Registering is free.</p>
            <div class="mt-6 flex flex-wrap gap-3">
                <a href="/talent/register" class="inline-flex items-center justify-center rounded-xl bg-lime px-5 py-3 text-sm font-bold text-lime-foreground transition-all hover:brightness-105">Register my CV free</a>
                <a href="/cv/builder" class="inline-flex items-center justify-center rounded-xl border border-border/70 px-5 py-3 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">Open the CV builder</a>
            </div>
        </article>

        <article class="flex flex-col rounded-2xl border border-border/70 bg-card p-8">
            <span class="flex size-11 items-center justify-center rounded-xl bg-surface text-brand ring-1 ring-border/60"><x-icon name="briefcase" class="size-5" /></span>
            <h2 class="mt-5 font-display text-2xl font-semibold tracking-tight text-foreground">I am hiring</h2>
            <p class="mt-2 flex-1 text-muted-foreground">Create an employer account, post your vacancies and manage applications in one place.</p>
            <div class="mt-6">
                <a href="/employer" class="inline-flex items-center justify-center rounded-xl bg-ink px-5 py-3 text-sm font-bold text-white transition-all hover:brightness-110">Employer sign up</a>
            </div>
        </article>
    </section>

    <section class="mx-auto max-w-5xl px-6 pb-20">
        <div class="flex items-start gap-4 rounded-2xl border border-border/70 bg-surface p-6">
            <x-icon name="shield-check" class="mt-0.5 size-5 shrink-0 text-brand" />
            <p class="text-sm leading-relaxed text-muted-foreground">
                Your contact details are never shown publicly. An employer has to request them and you decide whether to share. You can update your profile, and delete your CVs and uploaded files, at any time.
            </p>
        </div>
    </section>
</div>
@endsection
