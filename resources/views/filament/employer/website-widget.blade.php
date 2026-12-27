<x-filament-panels::page>
    @php $token = $this->getToken(); @endphp

    <x-filament::section>
        <x-slot name="heading">1. Choose how it looks</x-slot>
        <x-slot name="description">Applies to every page the widget is on, a few minutes after you save.</x-slot>

        <x-filament-panels::form wire:submit="saveSettings">
            {{ $this->form }}

            <div>
                <x-filament::button type="submit" color="gray">Save settings</x-filament::button>
            </div>
        </x-filament-panels::form>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">2. Paste the snippet into your website</x-slot>
        <x-slot name="description">
            {{ $token
                ? 'Put it where the list of jobs should appear. It always shows your live jobs: nothing to update by hand.'
                : 'You do not have a code yet. Use "Create my code" at the top of this page to get your snippet.' }}
        </x-slot>

        @if ($token)
            @foreach ([['Recommended: script', $this->getScriptSnippet()], ['Or an iframe, if your site blocks scripts', $this->getIframeSnippet()]] as [$label, $snippet])
                <div x-data="{ copied: false }" style="margin-bottom: 1.25rem;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: .5rem;">
                        <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $label }}</span>
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-clipboard"
                            x-on:click="navigator.clipboard.writeText($refs.code.textContent).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                            <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                        </x-filament::button>
                    </div>
                    <pre x-ref="code" class="text-sm text-gray-950 dark:text-white"
                         style="white-space: pre-wrap; word-break: break-all; padding: .875rem 1rem; border-radius: .5rem; background: rgba(120, 120, 120, .12); font-family: ui-monospace, SFMono-Regular, Menlo, monospace;">{{ $snippet }}</pre>
                </div>
            @endforeach

            <p class="text-sm text-gray-500 dark:text-gray-400">
                Keep the code to your own website: anyone who has it can list your live jobs.
            </p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
