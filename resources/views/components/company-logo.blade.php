@props(['company' => null, 'class' => 'size-12 rounded-xl', 'textClass' => 'text-sm'])
@php
    $name = trim((string) $company?->name);
    $logoUrl = $company?->logo_url && preg_match('#^https://#i', $company->logo_url) ? $company->logo_url : null;
    // A government or other public sector employer with no logo of its own is
    // shown with the national coat of arms instead of the initials tile.
    $logoUrl ??= \App\Domains\Jobs\Support\PublicSector::logoFor($company);
    $initials = '';
    if ($name !== '') {
        $words = preg_split('/\s+/', $name);
        $initials = $company->logo ?: mb_strtoupper(count($words) > 1 ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1) : mb_substr($name, 0, 2));
    }
@endphp
@if ($logoUrl)
    <div class="flex shrink-0 items-center justify-center overflow-hidden bg-white ring-1 ring-border {{ $class }}">
        <img src="{{ $logoUrl }}" alt="{{ $name }} logo" loading="lazy" referrerpolicy="no-referrer" class="size-full object-contain p-1"
             onerror="this.parentElement.classList.add('bg-secondary');this.remove()">
    </div>
@elseif ($initials !== '')
    <div class="flex shrink-0 items-center justify-center font-display font-bold {{ $company->logo_bordered ? 'ring-1 ring-border' : '' }} {{ $class }} {{ $textClass }}"
         style="background-color: {{ $company->logo_bg ?: '#0a1930' }}; color: {{ $company->logo_fg ?: '#ffffff' }}" aria-hidden="true">{{ $initials }}</div>
@else
    <div class="flex shrink-0 items-center justify-center bg-secondary text-muted-foreground {{ $class }}" aria-hidden="true">
        <x-icon name="building-2" class="size-1/2" />
    </div>
@endif
