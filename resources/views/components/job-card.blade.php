@props(['job', 'delay' => 0])
@php
    $closed = $job->isClosed();
    $location = $job->location_label ?: ($job->is_remote ? 'Remote' : 'Zimbabwe');
    $salary = $job->salary_display ?: ($job->salary_is_competitive ? 'Competitive' : null);
    $url = route('jobs.show', $job->slug);

    // Application deadline. The last three days are called out so nobody misses one.
    $deadline = $job->deadline_at;
    $deadlineDate = $deadline?->format($deadline->isCurrentYear() ? 'j M' : 'j M Y');
    $daysLeft = $deadline && ! $closed ? (int) now()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false) : null;
    $urgent = $daysLeft !== null && $daysLeft <= 3;
    $deadlineLabel = match (true) {
        $deadline === null => null,
        $closed => 'Closed '.$deadlineDate,
        $daysLeft <= 0 => 'Closes today',
        $daysLeft === 1 => 'Closes tomorrow',
        $urgent => $daysLeft.' days left',
        default => 'Deadline '.$deadlineDate,
    };
@endphp
<article class="card-lift animate-fade-up group relative flex flex-col rounded-2xl border bg-card p-5 shadow-card {{ $job->is_featured && ! $closed ? 'border-lime ring-1 ring-lime/40' : 'border-border/70' }} {{ $closed ? 'opacity-75' : '' }}"
         style="animation-delay: {{ (int) $delay }}ms">
    <div class="flex items-start gap-3">
        <x-company-logo :company="$job->company" />
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-1.5">
                <h3 class="text-[15px] font-semibold leading-snug text-foreground transition-colors group-hover:text-brand">
                    <a href="{{ $url }}" class="before:absolute before:inset-0">{{ $job->title }}</a>
                </h3>
                @if ($closed)
                    <span class="rounded-full bg-destructive/10 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider text-destructive">Closed</span>
                @elseif ($job->is_remote)
                    <span class="rounded-full bg-brand-soft px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider text-brand">Remote</span>
                @endif
            </div>
            @if ($job->company?->name)
                <p class="mt-0.5 truncate text-sm text-muted-foreground">{{ $job->company->name }}</p>
            @endif
        </div>
    </div>

    <div class="mt-4 flex items-center justify-between gap-2 text-xs text-muted-foreground">
        <span class="inline-flex min-w-0 items-center gap-1.5">
            <x-icon name="map-pin" class="size-3.5 shrink-0" />
            <span class="truncate">{{ $location }}@if ($job->employment_type) <span aria-hidden="true">·</span> {{ $job->employment_type }}@endif</span>
        </span>
        @if ($job->published_at)
            {{-- The date itself, as the source gave it: "1d ago" stays "1d" for two days and goes stale in a cached page. --}}
            <time datetime="{{ $job->published_at->toDateString() }}" class="whitespace-nowrap">Posted {{ $job->published_at->format('j M Y') }}</time>
        @endif
    </div>

    @if ($salary || $deadlineLabel)
        <div class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            @if ($salary)
                <p class="text-sm font-semibold text-emerald-600">{{ $salary }}</p>
            @endif
            @if ($deadlineLabel)
                <p class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $urgent ? 'bg-amber-100 text-amber-800' : 'bg-surface text-muted-foreground' }}">
                    <x-icon name="calendar" class="size-3 shrink-0" />
                    <time datetime="{{ $deadline->toDateString() }}">{{ $deadlineLabel }}</time>
                </p>
            @endif
        </div>
    @endif

    <div class="mt-auto">
    <div class="mt-4 flex items-center justify-between gap-3 border-t border-border/60 pt-4">
        <div class="flex min-w-0 flex-wrap gap-1.5">
            @if ($job->category)
                <span class="rounded-md bg-secondary px-2 py-0.5 text-[11px] font-medium text-secondary-foreground">{{ $job->category->name }}</span>
            @endif
            @foreach ($job->tags->take(2) as $tag)
                <span class="rounded-md bg-secondary px-2 py-0.5 text-[11px] font-medium text-secondary-foreground">{{ $tag->label }}</span>
            @endforeach
        </div>
        <span class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-border bg-background px-3.5 py-1.5 text-xs font-semibold text-foreground transition-colors group-hover:border-brand group-hover:text-brand">
            View Job
            <x-icon name="arrow-right" class="size-3.5" />
        </span>
    </div>
    </div>
</article>
