@php
    $status = $this->status();
    $settings = \App\Filament\Pages\ManageSiteSettings::getUrl();
    $list = 'list-style: decimal; padding-left: 1.25rem; display: grid; gap: 0.5rem;';
@endphp

<x-filament-panels::page class="fi-dashboard-page">
    @if ($status['state'] === 'ready')
        {{ $this->filtersForm }}

        <x-filament-widgets::widgets
            :columns="$this->getColumns()"
            :data="['filters' => $this->filters, ...$this->getWidgetData()]"
            :widgets="$this->getVisibleWidgets()"
        />
    @elseif ($status['state'] === 'error')
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger" heading="Google Analytics did not answer">
            <div class="text-sm text-gray-950 dark:text-white" style="display: grid; gap: 0.75rem;">
                <p>{{ $status['message'] }}</p>
                <p class="text-gray-500 dark:text-gray-400">
                    Fix it, then press "Refresh now". The connection details are under
                    <a href="{{ $settings }}" style="color: rgb(var(--primary-600)); font-weight: 500;">Site settings</a>,
                    where "Test Google Analytics" checks them.
                </p>
            </div>
        </x-filament::section>
    @else
        <x-filament::section icon="heroicon-o-chart-bar" heading="Connect Google Analytics" description="A one-time setup, about ten minutes. After that the numbers show here without signing in to Google.">
            <div class="text-sm text-gray-950 dark:text-white" style="display: grid; gap: 1rem;">
                <ol style="{{ $list }}">
                    <li>
                        In <strong>Google Analytics</strong>, open Admin, then Property details, and copy the
                        <strong>Property ID</strong> (a number such as 123456789).
                    </li>
                    <li>
                        In <strong>Google Cloud</strong> (console.cloud.google.com), pick or create a project, open
                        APIs and services, Library, find <strong>Google Analytics Data API</strong> and press Enable.
                    </li>
                    <li>
                        Still in Google Cloud, open IAM and admin, Service accounts, and create a service account
                        (any name, no roles needed). Open it, go to Keys, Add key, Create new key, choose
                        <strong>JSON</strong>. A key file downloads.
                    </li>
                    <li>
                        Back in Google Analytics, open Admin, Property access management, press the plus, and add the
                        service account's email address (it ends in <em>.iam.gserviceaccount.com</em>) with the
                        <strong>Viewer</strong> role.
                    </li>
                    <li>
                        Here, open <a href="{{ $settings }}" style="color: rgb(var(--primary-600)); font-weight: 500;">Site settings</a>,
                        enter the Property ID, upload the key file, save, and press "Test Google Analytics".
                    </li>
                </ol>
                <p class="text-gray-500 dark:text-gray-400">
                    The key only lets this site read reports. It is stored encrypted and is never shown again.
                </p>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
