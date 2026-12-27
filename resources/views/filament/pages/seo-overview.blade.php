{{--
    The admin SEO overview (App\Filament\Pages\SeoOverview).
    Layout is inline styles on purpose: the panel ships Filament's stylesheet
    only, so utility classes it does not already use would do nothing.
    A state is never told by colour alone: each row carries its word too.
--}}
@php
    use App\Domains\Seo\Services\SeoAudit;

    $states = [
        SeoAudit::OK => ['label' => 'Good', 'color' => 'success', 'icon' => 'heroicon-m-check-circle'],
        SeoAudit::WARN => ['label' => 'Needs attention', 'color' => 'warning', 'icon' => 'heroicon-m-exclamation-triangle'],
        SeoAudit::BAD => ['label' => 'Fix first', 'color' => 'danger', 'icon' => 'heroicon-m-x-circle'],
        SeoAudit::INFO => ['label' => 'For your information', 'color' => 'gray', 'icon' => 'heroicon-m-information-circle'],
    ];
    $row = 'display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0.25rem 1rem; align-items: start; padding: 0.875rem 0;';
    $rule = 'border-top: 1px solid rgba(var(--gray-500), 0.18);';
    $link = 'color: rgb(var(--primary-600)); font-weight: 500;';
    $number = 'text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums;';
@endphp

<x-filament-panels::page>
    <div style="display: grid; gap: 1.5rem;">
        <x-filament::section heading="Content to fix" :description="$problems === [] ? null : 'Worst first. Each count is how many pages are affected.'">
            @if ($problems === [])
                <p class="text-sm text-gray-950 dark:text-white" style="display: flex; gap: 0.5rem; align-items: center;">
                    <x-filament::icon icon="heroicon-m-check-circle" style="width: 1.25rem; height: 1.25rem; color: rgb(var(--success-600));" />
                    Nothing to fix. Every content check passed.
                </p>
            @else
                <div class="text-sm text-gray-950 dark:text-white">
                    @foreach ($problems as $check)
                        <div style="{{ $row }} {{ $loop->first ? 'padding-top: 0;' : $rule }}">
                            <div style="display: grid; gap: 0.25rem;">
                                <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
                                    <span class="font-medium">{{ $check['label'] }}</span>
                                    <x-filament::badge :color="$states[$check['state']]['color']" :icon="$states[$check['state']]['icon']">
                                        {{ $states[$check['state']]['label'] }}
                                    </x-filament::badge>
                                </div>
                                <p class="text-gray-500 dark:text-gray-400">{{ $check['detail'] }}</p>
                            </div>
                            <div style="display: grid; gap: 0.25rem; justify-items: end;">
                                <span class="font-semibold" style="{{ $number }} font-size: 1.125rem;">{{ number_format($check['count']) }}</span>
                                @if (isset($where[$check['where']]))
                                    <a href="{{ $where[$check['where']] }}" style="{{ $link }} white-space: nowrap;">Open the list</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($passed !== [])
                <details class="text-sm text-gray-500 dark:text-gray-400" style="margin-top: 1rem;">
                    <summary style="cursor: pointer;">{{ count($passed) }} {{ \Illuminate\Support\Str::plural('check', count($passed)) }} passed</summary>
                    <ul style="margin-top: 0.5rem; display: grid; gap: 0.25rem; padding-left: 1.25rem; list-style: disc;">
                        @foreach ($passed as $check)
                            <li>{{ $check['label'] }}: none</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </x-filament::section>

        <x-filament::section heading="Setup" description="What a search engine needs from the site itself. All of it is set under SEO settings.">
            <div class="text-sm text-gray-950 dark:text-white">
                @foreach ($setup as $item)
                    <div style="{{ $row }} {{ $loop->first ? 'padding-top: 0;' : $rule }}">
                        <div style="display: grid; gap: 0.25rem;">
                            <span class="font-medium">{{ $item['label'] }}</span>
                            <p class="text-gray-500 dark:text-gray-400">{{ $item['detail'] }}</p>
                        </div>
                        <x-filament::badge :color="$states[$item['state']]['color']" :icon="$states[$item['state']]['icon']">
                            {{ $item['state'] === SeoAudit::OK ? 'On' : ($item['state'] === SeoAudit::INFO ? 'Waiting' : 'Not set') }}
                        </x-filament::badge>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="What search engines are given" description="The sitemaps list every page that should be indexed. Pages you hide under Page overrides are left out.">
            <table class="text-sm text-gray-950 dark:text-white" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr class="text-gray-500 dark:text-gray-400" style="text-align: left;">
                        <th scope="col" style="padding: 0.5rem 0; font-weight: 500;">Sitemap</th>
                        <th scope="col" style="padding: 0.5rem 0; font-weight: 500; {{ $number }}">Pages listed</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sitemaps as $sitemap)
                        <tr style="{{ $rule }}">
                            <td style="padding: 0.5rem 0;">
                                <a href="{{ $sitemap['url'] }}" target="_blank" rel="noopener" style="{{ $link }}">{{ $sitemap['name'] }}</a>
                            </td>
                            <td style="padding: 0.5rem 0; {{ $number }}">{{ $sitemap['count'] === null ? 'Could not be built' : number_format($sitemap['count']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p class="text-sm text-gray-500 dark:text-gray-400" style="margin-top: 1rem;">
                Also served to crawlers:
                @foreach ($files as $name => $href)
                    <a href="{{ $href }}" target="_blank" rel="noopener" style="{{ $link }}">{{ $name }}</a>@if (! $loop->last), @endif
                @endforeach
            </p>
        </x-filament::section>
    </div>
</x-filament-panels::page>
