{{--
    Section heading used across the CV and candidate pages.
    $eyebrow, $title (may contain an <em> accent, so it is trusted markup written
    in the view, never user data), $subtitle, optional $id.
--}}
<div class="max-w-2xl">
    <span class="inline-flex items-center gap-2 rounded-full border border-border/70 bg-background px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-brand">
        <span class="size-1.5 rounded-full bg-brand"></span>
        {{ $eyebrow }}
    </span>
    <h2 @isset($id) id="{{ $id }}" @endisset class="mt-4 font-display text-4xl font-semibold tracking-tight text-foreground md:text-5xl">{!! $title !!}</h2>
    <p class="mt-4 text-lg text-muted-foreground">{{ $subtitle }}</p>
</div>
