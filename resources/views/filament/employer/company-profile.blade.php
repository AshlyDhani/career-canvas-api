<x-filament-panels::page>
    {{-- Where the link to an already listed company stands (CompanyClaims). --}}
    @if ($claim = $this->claimNotice())
        <x-filament::section :icon="$claim['icon']" :icon-color="$claim['color']">
            <x-slot name="heading">{{ $claim['heading'] }}</x-slot>

            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $claim['body'] }}</p>

            @if ($claim['url'])
                <p class="mt-3">
                    <x-filament::link :href="$claim['url']" target="_blank">See the company page</x-filament::link>
                </p>
            @endif
        </x-filament::section>
    @endif

    <x-filament-panels::form wire:submit="save">
        {{ $this->form }}

        <x-filament-panels::form.actions :actions="$this->getFormActions()" />
    </x-filament-panels::form>
</x-filament-panels::page>
