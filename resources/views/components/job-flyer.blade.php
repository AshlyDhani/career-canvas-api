@props(['job'])

{{-- The flyer picture or PDF notice that came with a vacancy (see JobFlyer). --}}
@php $flyer = \App\Domains\Web\Support\JobFlyer::for($job); @endphp

@if ($flyer && $flyer['kind'] === 'image')
    <a href="{{ $flyer['url'] }}" target="_blank" rel="noopener noreferrer" class="mb-5 block overflow-hidden rounded-xl border border-border/70 bg-white" data-test="job-flyer">
        <img src="{{ $flyer['url'] }}" alt="Job flyer for {{ $job->title }}" loading="lazy" referrerpolicy="no-referrer" class="mx-auto max-h-[640px] w-auto max-w-full object-contain">
    </a>
@elseif ($flyer)
    @if ($flyer['embed'])
        @once
            @push('scripts')
                @vite('resources/js/pages/job-pdf.js')
            @endpush
        @endonce
    @endif

    <div class="mb-6 overflow-hidden rounded-xl border border-border/70 bg-muted/40" data-test="job-document">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 bg-card px-4 py-3">
            <p class="flex items-center gap-2 text-sm font-semibold text-foreground">
                <x-icon name="file-text" class="size-4 shrink-0 text-brand" />
                Vacancy notice (PDF)
            </p>
            <a href="{{ $flyer['url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted">
                <x-icon name="download" class="size-3.5" /> Open the PDF
            </a>
        </div>

        @if ($flyer['embed'])
            {{-- job-pdf.js draws the pages here once this block nears the screen. --}}
            <div data-pdf-viewer="{{ $flyer['url'] }}" data-pdf-max-pages="6" data-pdf-title="{{ $job->title }}" class="p-2 sm:p-3">
                <p data-pdf-status class="px-2 py-6 text-center text-sm text-muted-foreground">Loading the notice&hellip;</p>
                <div data-pdf-pages class="space-y-2"></div>
            </div>
        @else
            <p class="px-4 py-5 text-sm text-muted-foreground">This vacancy was published as a PDF. Open it to read the full notice.</p>
        @endif
    </div>
@endif
