@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/employer.js')
@endpush

@php
    $siteName = config('seo.site.name');
    // Snippets point at this site: the loader and the iframe page are served here.
    $host = rtrim(url('/'), '/');
    $themeOn = 'rounded-lg bg-brand px-4 py-2 text-sm font-semibold capitalize text-brand-foreground';
    $themeOff = 'rounded-lg border border-border bg-surface px-4 py-2 text-sm font-medium capitalize text-foreground transition-colors hover:border-brand hover:text-brand';
    $copy = 'inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-ink px-3 py-2 text-xs font-semibold text-white transition-all hover:brightness-125 active:scale-[0.98]';
    $snippets = [
        ['script', '3. Copy the snippet (recommended)', 'A lightweight script: no iframe sizing issues, and it resizes with your page.', 'scriptSnippet'],
        ['iframe', 'Or use an iframe', 'A drop-in fallback if your site blocks third-party scripts.', 'iframeSnippet'],
    ];
@endphp

@section('content')
<div class="bg-background" x-data="embedBuilder(@js($host))">
    <section class="border-b border-border/60 bg-surface">
        <div class="mx-auto max-w-5xl px-6 py-12">
            <span class="inline-flex items-center gap-2 rounded-full border border-border/70 bg-background px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-brand">
                <x-icon name="code-2" class="size-3.5" /> Embed widget
            </span>
            <h1 class="mt-4 font-display text-3xl font-semibold tracking-tight text-foreground md:text-4xl">
                Put your live jobs on your own website
            </h1>
            <p class="mt-3 max-w-2xl text-lg text-muted-foreground">
                Copy one snippet onto any page and your live {{ $siteName }} listings render automatically: always up to date, no code to maintain.
            </p>
        </div>
    </section>

    <section class="mx-auto max-w-5xl px-6 py-10">
        <div class="grid gap-8 lg:grid-cols-2">
            {{-- Config + snippets --}}
            <div class="min-w-0 space-y-6">
                <div class="rounded-2xl border border-border/70 bg-card p-6">
                    <h2 class="text-sm font-semibold text-foreground">1. Your embed token</h2>

                    {{-- Signed-in employers get their token here; everyone else can paste one. --}}
                    <p x-show="!isEmployer" class="mt-1 text-xs text-muted-foreground">
                        <button type="button" @click="$dispatch('open-account', { mode: 'signin', role: 'employer' })" class="font-semibold text-brand hover:underline">Sign in as an employer</button>
                        to get your token, or paste one below.
                    </p>
                    <p x-show="isEmployer && mineState === 'loading'" x-cloak class="mt-1 text-xs text-muted-foreground">Loading your token...</p>
                    <p x-show="isEmployer && mineState === 'noprofile'" x-cloak class="mt-1 text-xs text-muted-foreground">
                        Add your company first:
                        <a href="/recruit/company-profile" class="font-semibold text-brand hover:underline">open your dashboard</a>.
                    </p>
                    <div x-show="isEmployer && mineState === 'ready'" x-cloak class="mt-1">
                        <p class="text-xs text-muted-foreground"
                           x-text="mine?.embed_token ? 'This is your token. Keep it to your own website: anyone who has it can list your live jobs.' : 'You do not have a token yet. Create one to get your snippet.'"></p>
                        <button type="button" @click="makeToken()" :disabled="tokenBusy"
                                class="mt-3 inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground transition hover:border-brand/40 hover:text-brand disabled:opacity-60">
                            <span :class="tokenBusy && 'animate-spin'"><x-icon name="refresh-cw" class="size-3.5" /></span>
                            <span x-text="mine?.embed_token ? 'Make a new token' : 'Create my token'"></span>
                        </button>
                        <p x-show="tokenError" x-text="tokenError" role="alert" class="mt-2 text-xs text-destructive"></p>
                    </div>

                    <label for="embed-token" class="sr-only">Embed token</label>
                    <input id="embed-token" type="text" x-model="token" placeholder="Paste your embed token" spellcheck="false" autocomplete="off"
                           class="mt-3 w-full rounded-xl border border-border bg-background px-4 py-3 font-mono text-sm outline-none focus:border-brand">

                    <h2 class="mt-6 text-sm font-semibold text-foreground">2. Theme</h2>
                    <div class="mt-3 flex gap-2">
                        @foreach (['auto', 'light', 'dark'] as $option)
                            <button type="button" @click="theme = '{{ $option }}'" :aria-pressed="theme === '{{ $option }}'"
                                    :class="theme === '{{ $option }}' ? '{{ $themeOn }}' : '{{ $themeOff }}'">{{ $option }}</button>
                        @endforeach
                    </div>
                </div>

                @foreach ($snippets as [$key, $title, $subtitle, $code])
                    <div class="rounded-2xl border border-border/70 bg-card p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-sm font-semibold text-foreground">{{ $title }}</h2>
                                <p class="mt-1 text-xs text-muted-foreground">{{ $subtitle }}</p>
                            </div>
                            <button type="button" @click="copy('{{ $key }}')" class="{{ $copy }}">
                                <span x-show="copied === '{{ $key }}'" x-cloak><x-icon name="check" class="size-3.5" /></span>
                                <span x-show="copied !== '{{ $key }}'"><x-icon name="copy" class="size-3.5" /></span>
                                <span x-text="copied === '{{ $key }}' ? 'Copied' : 'Copy'">Copy</span>
                            </button>
                        </div>
                        <pre class="mt-3 overflow-x-auto rounded-xl bg-ink p-4 text-xs leading-relaxed text-white/90"><code x-text="{{ $code }}"></code></pre>
                    </div>
                @endforeach
            </div>

            {{-- Live preview --}}
            <div class="min-w-0 lg:sticky lg:top-24 lg:self-start">
                <div class="rounded-2xl border border-border/70 bg-card p-6">
                    <div class="flex items-center gap-2 text-sm font-semibold text-foreground">
                        <x-icon name="eye" class="size-4 text-brand" /> Live preview
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">Exactly what visitors to your site will see.</p>

                    <div class="mt-4">
                        <div x-show="preview.status === 'idle'" class="rounded-xl border border-dashed border-border/70 bg-surface p-8 text-center text-sm text-muted-foreground">
                            Paste your token above to preview your jobs.
                        </div>
                        <div x-show="preview.status === 'loading'" x-cloak class="flex items-center justify-center gap-2 rounded-xl border border-border/70 bg-surface p-8 text-sm text-muted-foreground">
                            <x-icon name="refresh-cw" class="size-4 animate-spin" /> Loading preview...
                        </div>
                        <div x-show="preview.status === 'error'" x-cloak x-text="preview.message" class="rounded-xl border border-destructive/30 bg-destructive/5 p-6 text-center text-sm text-destructive"></div>

                        <div x-show="preview.status === 'ready'" x-cloak class="rounded-xl border p-4"
                             :class="theme === 'dark' ? 'border-white/10 bg-[#0f1729]' : 'border-border/70 bg-background'">
                            <div x-show="preview.meta?.company" class="mb-3 text-sm font-semibold" :class="theme === 'dark' ? 'text-white' : 'text-foreground'" x-text="preview.meta?.company?.name"></div>
                            <div x-show="preview.jobs.length === 0" class="py-6 text-center text-sm text-muted-foreground">No live jobs to show yet.</div>
                            <div class="grid gap-2.5">
                                <template x-for="job in preview.jobs.slice(0, 5)" :key="job.id">
                                    <div class="rounded-lg border p-3" :class="theme === 'dark' ? 'border-white/10' : 'border-border/70 bg-card'">
                                        <div class="text-sm font-semibold" :class="theme === 'dark' ? 'text-white' : 'text-foreground'">
                                            <span x-text="job.title"></span>
                                            <span x-show="job.hub === 'cruise-ship'"><x-icon name="ship" class="ml-1.5 inline size-3.5 text-sky-500" /></span>
                                            <span x-show="job.hub === 'remote'"><x-icon name="globe" class="ml-1.5 inline size-3.5 text-indigo-500" /></span>
                                        </div>
                                        <div class="mt-0.5 text-xs text-muted-foreground" x-text="[job.location, labelize(job.employment_type)].filter(Boolean).join('  |  ')"></div>
                                    </div>
                                </template>
                            </div>
                            <div x-show="preview.meta?.branding && preview.meta?.powered_by" class="mt-3 text-right text-xs text-muted-foreground" x-text="preview.meta?.powered_by?.label"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
