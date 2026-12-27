{{-- The select shell: the native control plus its chevron. Pass the <select> attributes straight through. --}}
@props(['empty' => null])
<div class="relative">
    <select {{ $attributes->class([\App\Domains\Web\Support\FormUi::INPUT, 'cursor-pointer appearance-none pr-10']) }}
            @if ($empty) :class="{{ $empty }} && 'text-muted-foreground/70'" @endif>
        {{ $slot }}
    </select>
    <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-muted-foreground"><x-icon name="chevron-down" class="size-4" /></span>
</div>
