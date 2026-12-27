{{--
    The admin Search performance page (App\Filament\Pages\SearchPerformance).
    Layout is inline styles on purpose: the panel ships Filament's stylesheet
    only, so utility classes it does not already use would do nothing.
--}}
@php
    $status = $this->status();
    $settings = \App\Filament\Pages\ManageSeo::getUrl(['tab' => 'seo-crawling-and-indexing-tab']);
    $console = app(\App\Domains\Seo\Services\SearchConsole::class);
    $list = 'list-style: decimal; padding-left: 1.25rem; display: grid; gap: 0.5rem;';
    $link = 'color: rgb(var(--primary-600)); font-weight: 500;';
    $cell = 'padding: 0.5rem 0; vertical-align: middle;';
    $number = $cell.' text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; padding-left: 1rem;';
@endphp

<x-filament-panels::page class="fi-dashboard-page">
    @if ($status['state'] === 'ready')
        {{ $this->filtersForm }}

        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ \Illuminate\Support\Carbon::parse($status['report']['from'])->format('j M Y') }}
            to {{ \Illuminate\Support\Carbon::parse($status['report']['to'])->format('j M Y') }},
            for the property {{ $console->property() }}.
        </p>

        <x-filament-widgets::widgets
            :columns="$this->getColumns()"
            :data="['filters' => $this->filters, ...$this->getWidgetData()]"
            :widgets="$this->getVisibleWidgets()"
        />

        <x-filament::section heading="Sitemaps Google has" description="What was submitted in Search Console and what Google made of it. Submit the site's sitemap.xml there once; Google reads the rest from it.">
            @if ($status['sitemaps'] === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    None submitted yet. In Search Console open Sitemaps and add
                    <a href="{{ url('/sitemap.xml') }}" target="_blank" rel="noopener" style="{{ $link }}">{{ url('/sitemap.xml') }}</a>.
                </p>
            @else
                <table class="text-sm text-gray-950 dark:text-white" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr class="text-gray-500 dark:text-gray-400" style="text-align: left;">
                            <th scope="col" style="{{ $cell }} font-weight: 500;">Sitemap</th>
                            <th scope="col" style="{{ $cell }} font-weight: 500;">Last read by Google</th>
                            <th scope="col" style="{{ $number }} font-weight: 500;">Pages listed</th>
                            <th scope="col" style="{{ $number }} font-weight: 500;">Errors</th>
                            <th scope="col" style="{{ $number }} font-weight: 500;">Warnings</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($status['sitemaps'] as $sitemap)
                            <tr style="border-top: 1px solid rgba(var(--gray-500), 0.18);">
                                <td style="{{ $cell }} overflow-wrap: anywhere;">{{ $sitemap['path'] }}</td>
                                <td style="{{ $cell }}">
                                    @if ($sitemap['pending'])
                                        Waiting to be read
                                    @elseif ($sitemap['last_read'])
                                        {{ \Illuminate\Support\Carbon::parse($sitemap['last_read'])->diffForHumans() }}
                                    @else
                                        Not yet
                                    @endif
                                </td>
                                <td style="{{ $number }}">{{ number_format($sitemap['submitted']) }}</td>
                                <td style="{{ $number }}">
                                    @if ($sitemap['errors'] > 0)
                                        <x-filament::badge color="danger" icon="heroicon-m-x-circle">{{ number_format($sitemap['errors']) }}</x-filament::badge>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td style="{{ $number }}">
                                    @if ($sitemap['warnings'] > 0)
                                        <x-filament::badge color="warning" icon="heroicon-m-exclamation-triangle">{{ number_format($sitemap['warnings']) }}</x-filament::badge>
                                    @else
                                        0
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @elseif ($status['state'] === 'error')
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger" heading="Search Console did not answer">
            <div class="text-sm text-gray-950 dark:text-white" style="display: grid; gap: 0.75rem;">
                <p>{{ $status['message'] }}</p>
                <p class="text-gray-500 dark:text-gray-400">
                    Fix it, then press "Refresh now". The connection details are under
                    <a href="{{ $settings }}" style="{{ $link }}">SEO settings</a>, Crawling and indexing.
                </p>
            </div>
        </x-filament::section>
    @else
        <x-filament::section icon="heroicon-o-arrow-trending-up" heading="Connect Google Search Console" description="A one-time setup, about ten minutes. After that the searches and clicks show here without signing in to Google.">
            <div class="text-sm text-gray-950 dark:text-white" style="display: grid; gap: 1rem;">
                <ol style="{{ $list }}">
                    <li>
                        In <strong>Google Search Console</strong> (search.google.com/search-console), add the site as a
                        property if it is not there yet. The "HTML tag" code it gives you goes under
                        SEO settings, Verification.
                    </li>
                    <li>
                        In <strong>Google Cloud</strong> (console.cloud.google.com), pick or create a project, open
                        APIs and services, Library, find <strong>Google Search Console API</strong> and press Enable.
                    </li>
                    <li>
                        Still in Google Cloud, open IAM and admin, Service accounts, and create a service account
                        (any name, no roles needed). Open it, go to Keys, Add key, Create new key, choose
                        <strong>JSON</strong>. A key file downloads. If Google Analytics is already connected
                        on the Insights page, skip this step: the same key is used.
                    </li>
                    <li>
                        Back in Search Console, open Settings, Users and permissions, Add user, and add the
                        service account's email address (it ends in <em>.iam.gserviceaccount.com</em>).
                        "Restricted" is enough to read the numbers; choose "Owner" if you also want job pages
                        sent to Google for indexing.
                    </li>
                    <li>
                        Here, open <a href="{{ $settings }}" style="{{ $link }}">SEO settings</a>, Crawling and indexing,
                        upload the key file and save.
                    </li>
                </ol>
                <p class="text-gray-500 dark:text-gray-400">
                    The key only lets this site read reports. It is stored encrypted and is never shown again.
                </p>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
