{{--
    A ranked list (or the day-by-day table) on the admin Search performance page.
    Bar length is the clicks; the number itself is always printed beside it.
    Layout is inline styles on purpose: the panel ships Filament's stylesheet
    only, so utility classes it does not already use would do nothing.
--}}
@php
    $cell = 'padding: 0.5rem 0; vertical-align: middle;';
    $number = $cell.' text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; padding-left: 1rem;';
    $clip = 'overflow: hidden; text-overflow: ellipsis; white-space: nowrap;';
    $ranked = $kind !== 'days';
@endphp

<x-filament-widgets::widget>
    <x-filament::section
        :heading="$meta['heading']"
        :description="$meta['description']"
        :collapsible="$kind === 'days'"
        :collapsed="$kind === 'days'"
    >
        @if ($rows === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">Google has nothing for this period yet.</p>
        @else
            <table class="text-sm text-gray-950 dark:text-white" style="width: 100%; table-layout: fixed; border-collapse: collapse;">
                <thead>
                    <tr class="text-gray-500 dark:text-gray-400" style="text-align: left;">
                        <th scope="col" style="{{ $cell }} font-weight: 500;">{{ $meta['label'] }}</th>
                        @if ($ranked)
                            <th scope="col" style="{{ $cell }} width: 18%;"><span class="sr-only">Share of clicks</span></th>
                        @endif
                        <th scope="col" style="{{ $number }} font-weight: 500; width: 5.5rem;">Clicks</th>
                        <th scope="col" style="{{ $number }} font-weight: 500; width: 6.5rem;">Shown</th>
                        @if ($ranked)
                            <th scope="col" style="{{ $number }} font-weight: 500; width: 5.5rem;">Click rate</th>
                            <th scope="col" style="{{ $number }} font-weight: 500; width: 5.5rem;">Position</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-top: 1px solid rgba(var(--gray-500), 0.18);">
                            <td style="{{ $cell }} {{ $clip }}">
                                @if ($kind === 'pages' && str_starts_with($row['label'], '/') && ! str_starts_with($row['label'], '//'))
                                    <a href="{{ url($row['label']) }}" target="_blank" rel="noopener" class="font-medium" style="color: rgb(var(--primary-600));" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                                @else
                                    <span title="{{ $row['label'] }}">{{ $row['label'] !== '' ? $row['label'] : 'Unknown' }}</span>
                                @endif
                            </td>
                            @if ($ranked)
                                <td style="{{ $cell }} padding-left: 1rem;" aria-hidden="true">
                                    <div style="height: 8px; border-radius: 4px; background: rgb(var(--primary-500)); width: {{ max(1, round($row['clicks'] / $max * 100)) }}%;"></div>
                                </td>
                            @endif
                            <td style="{{ $number }}">{{ number_format($row['clicks']) }}</td>
                            <td style="{{ $number }}">{{ number_format($row['impressions']) }}</td>
                            @if ($ranked)
                                <td style="{{ $number }}">{{ number_format($row['ctr'] * 100, 1) }}%</td>
                                <td style="{{ $number }}">{{ number_format($row['position'], 1) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
