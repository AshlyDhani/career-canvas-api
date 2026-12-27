{{--
    The Newsletter page: where the job alerts stand right now, then the settings.
    Layout is inline styles on purpose: the panel ships Filament's stylesheet
    only, so utility classes it does not already use would do nothing.
--}}
<x-filament-panels::page>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 1rem;">
        @foreach ($this->getStatus() as $item)
            @php
                $colour = match ($item['tone']) {
                    'success' => 'color: rgb(var(--success-600));',
                    'warning' => 'color: rgb(var(--warning-600));',
                    'danger' => 'color: rgb(var(--danger-600));',
                    default => '',
                };
                $tag = filled($item['url'] ?? null) ? 'a' : 'div';
            @endphp
            <{{ $tag }} @if ($tag === 'a') href="{{ $item['url'] }}" @endif
                class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
                style="display: block; padding: 1.25rem;">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $item['label'] }}</p>
                <p class="text-gray-950 dark:text-white" style="margin-top: 0.25rem; font-size: 1.5rem; line-height: 2rem; font-weight: 600; letter-spacing: -0.01em; {{ $colour }}">{{ $item['value'] }}</p>
                <p class="text-gray-500 dark:text-gray-400" style="margin-top: 0.25rem; font-size: 0.75rem; line-height: 1.25rem;">{{ $item['note'] }}</p>
            </{{ $tag }}>
        @endforeach
    </div>

    <x-filament-panels::form wire:submit="save">
        {{ $this->form }}

        <x-filament-panels::form.actions :actions="$this->getFormActions()" />
    </x-filament-panels::form>
</x-filament-panels::page>
