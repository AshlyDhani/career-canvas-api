{{-- Sidebar card pointing job seekers at the CV builder and the CV writing service. --}}
<div class="card-lift group relative flex flex-col overflow-hidden rounded-2xl border border-border/70 bg-card shadow-card">
    <div class="relative overflow-hidden bg-ink px-5 pb-5 pt-5">
        <div class="pointer-events-none absolute -left-14 -top-14 size-52 rounded-full bg-[#1d6fe0]/35 blur-2xl"></div>
        <div class="pointer-events-none absolute -right-10 bottom-0 size-40 rounded-full bg-lime/25 blur-2xl"></div>
        <span class="relative inline-flex items-center gap-1.5 rounded-full border border-lime/40 bg-lime/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-widest text-lime">
            <x-icon name="file-text" class="size-3.5" /> Your CV
        </span>
        <h3 class="relative mt-3 font-display text-lg font-semibold leading-tight tracking-tight text-white">Get a hire-ready CV</h3>
        <div class="relative mt-4 rounded-xl bg-white/[0.06] p-3 ring-1 ring-white/10" aria-hidden="true">
            <div class="flex items-center gap-2">
                <span class="size-6 rounded-full bg-lime/80"></span>
                <div class="flex-1 space-y-1">
                    <span class="block h-1.5 w-16 rounded-full bg-white/80"></span>
                    <span class="block h-1 w-10 rounded-full bg-white/40"></span>
                </div>
            </div>
            <div class="mt-3 space-y-1.5">
                <span class="block h-1 w-full rounded-full bg-white/25"></span>
                <span class="block h-1 w-11/12 rounded-full bg-white/25"></span>
                <span class="block h-1 w-8/12 rounded-full bg-white/25"></span>
            </div>
        </div>
    </div>
    <div class="flex flex-col p-5">
        <p class="text-sm leading-relaxed text-muted-foreground">Build a free CV in minutes, or let our writers craft one that gets you shortlisted.</p>
        <a href="/cv/builder" class="mt-4 inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-5 py-3 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
            Build my CV free <x-icon name="arrow-right" class="size-4 transition-transform group-hover:translate-x-0.5" />
        </a>
        <a href="/cv" class="mt-2 inline-flex items-center justify-center gap-2 rounded-xl border border-border px-5 py-2.5 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">
            Professional CV writing
        </a>
    </div>
</div>
