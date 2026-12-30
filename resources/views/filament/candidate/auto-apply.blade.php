<x-filament-panels::page>
    <x-filament::section>
        <div class="text-sm leading-6 text-gray-600 dark:text-gray-300">
            <p>
                When a job you could apply for is listed, your cover letter and CV are reworded for it, turned into PDFs and emailed to the address in the advert, with a copy to you.
                Nothing is ever added that is not in your own documents.
            </p>
            <p class="mt-2">
                What was written, and what was sent, is under
                <a class="font-semibold text-primary-600 underline" href="{{ \App\Filament\Candidate\Resources\AutoApplicationResource::getUrl() }}">Auto applications</a>.
            </p>
        </div>
    </x-filament::section>

    <x-filament-panels::form wire:submit="save">
        {{ $this->form }}

        <x-filament-panels::form.actions :actions="$this->getFormActions()" />
    </x-filament-panels::form>
</x-filament-panels::page>
