@props(['title', 'description' => null, 'descriptionX' => null])
<fieldset {{ $attributes->class('rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6') }}>
    <legend class="sr-only">{{ $title }}</legend>
    <div class="mb-4">
        <h3 class="font-display text-base font-semibold text-foreground">{{ $title }}</h3>
        @if ($description || $descriptionX)
            <p class="mt-0.5 text-xs text-muted-foreground" @if ($descriptionX) x-text="{{ $descriptionX }}" @endif>{{ $description }}</p>
        @endif
    </div>
    <div class="grid gap-4 sm:grid-cols-2">{{ $slot }}</div>
</fieldset>
