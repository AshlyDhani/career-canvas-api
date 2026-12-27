{{--
    Hub switcher for a listing. Local (Zimbabwe) jobs come first and are the
    default; Remote and Cruise Ship are one click away. `active` is a hub slug,
    or 'all' for the everything view (`allUrl`, shown last when given).
    `counts` (hub id => number) replaces each hub's live total, for a listing
    that is already filtered. `tone="dark"` is for use on the ink hero.
--}}
@props(['hubs', 'active' => null, 'allUrl' => null, 'urlFor' => null, 'counts' => null, 'tone' => 'light'])
@php
    $icons = ['zimbabwe' => 'flag', 'cruise-ship' => 'ship', 'remote' => 'globe'];
    $order = ['zimbabwe' => 0, 'remote' => 1, 'cruise-ship' => 2];
    $sorted = $hubs->sortBy(fn ($h) => $order[$h->slug] ?? 9)->values();
    $dark = $tone === 'dark';
    $tab = 'inline-flex items-center gap-2 whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold tracking-tight transition-all';
    $on = $dark ? 'bg-white text-ink shadow-lg' : 'bg-card text-foreground shadow-[var(--shadow-lift)] ring-1 ring-border/60';
    $off = $dark ? 'text-white/65 hover:bg-white/[0.06] hover:text-white' : 'text-muted-foreground hover:text-foreground';
    $badgeOn = $dark ? 'bg-ink/10 text-ink' : 'bg-brand-soft text-brand';
    $badgeOff = $dark ? 'bg-white/10 text-white/70' : 'bg-background/70 text-muted-foreground';
    $iconOn = $dark ? 'text-brand' : 'text-brand';
    $number = fn ($hub) => $counts === null ? (int) $hub->jobs_count : (int) ($counts[$hub->id] ?? 0);
    $total = $counts === null ? (int) $hubs->sum('jobs_count') : array_sum($counts);
    $allOn = $active === 'all';
@endphp
<nav aria-label="Filter jobs by hub" {{ $attributes->class(['inline-flex items-center gap-1 rounded-full border p-1', $dark ? 'border-white/10 bg-white/[0.05] backdrop-blur' : 'flex-wrap rounded-3xl border-border/70 bg-surface']) }}>
    @foreach ($sorted as $hub)
        @php $isOn = $active === $hub->slug; @endphp
        <a href="{{ $urlFor ? $urlFor($hub) : '/'.$hub->slug }}" @if ($isOn) aria-current="true" @endif class="{{ $tab }} {{ $isOn ? $on : $off }}">
            <x-icon :name="$icons[$hub->slug] ?? 'layout-grid'" class="size-4 {{ $isOn ? $iconOn : '' }}" />
            {{ $hub->name }}
            <span class="rounded-full px-1.5 py-0.5 font-mono text-[10px] font-bold {{ $isOn ? $badgeOn : $badgeOff }}">{{ number_format($number($hub)) }}</span>
        </a>
    @endforeach
    @if ($allUrl)
        <a href="{{ $allUrl }}" @if ($allOn) aria-current="true" @endif rel="nofollow" class="{{ $tab }} {{ $allOn ? $on : $off }}">
            <x-icon name="layout-grid" class="size-4 {{ $allOn ? $iconOn : '' }}" />
            All jobs
            <span class="rounded-full px-1.5 py-0.5 font-mono text-[10px] font-bold {{ $allOn ? $badgeOn : $badgeOff }}">{{ number_format($total) }}</span>
        </a>
    @endif
</nav>
