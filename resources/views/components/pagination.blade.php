@props(['paginator'])
@if ($paginator->hasPages())
    @php
        $page = $paginator->currentPage();
        $last = $paginator->lastPage();
        $start = max(1, min($page - 2, $last - 4));
        $end = min($last, $start + 4);
    @endphp
    <nav class="mt-10 flex flex-wrap items-center justify-center gap-1" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="inline-flex items-center gap-1 rounded-lg border border-border px-3 py-2 text-sm font-medium text-muted-foreground opacity-40"><x-icon name="chevron-left" /> Prev</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center gap-1 rounded-lg border border-border px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:border-brand hover:text-brand"><x-icon name="chevron-left" /> Prev</a>
        @endif

        @for ($p = $start; $p <= $end; $p++)
            @if ($p === $page)
                <span aria-current="page" class="inline-flex size-9 items-center justify-center rounded-lg bg-primary text-sm font-semibold text-primary-foreground">{{ $p }}</span>
            @else
                <a href="{{ $paginator->url($p) }}" class="inline-flex size-9 items-center justify-center rounded-lg text-sm font-medium text-muted-foreground transition-colors hover:bg-surface hover:text-foreground">{{ $p }}</a>
            @endif
        @endfor

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center gap-1 rounded-lg border border-border px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:border-brand hover:text-brand">Next <x-icon name="chevron-right" /></a>
        @else
            <span class="inline-flex items-center gap-1 rounded-lg border border-border px-3 py-2 text-sm font-medium text-muted-foreground opacity-40">Next <x-icon name="chevron-right" /></span>
        @endif
    </nav>
@endif
