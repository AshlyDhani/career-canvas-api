{{--
    A ranked list (or the day-by-day table) on the admin Insights page.
    Bar length is the number; the number itself is always printed beside it.
    Layout is inline styles on purpose: the panel ships Filament's stylesheet
    only, so utility classes it does not already use would do nothing.
--}}
@php
    $cell = 'padding: 0.5rem 0; vertical-align: middle;';
    $number = $cell.' text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; padding-left: 1rem;';
    $clip = 'overflow: hidden; text-overflow: ellipsis; white-space: nowrap;';
@endphp

<x-filament-widgets::widget>
    <x-filament::section
        :heading="$meta['heading']"
        :description="$meta['description']"
        :collapsible="$kind === 'days'"
        :collapsed="$kind === 'days'"
    >
        @if ($rows === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">No visits recorded in this period.</p>
        @else
            <table class="text-sm text-gray-950 dark:text-white" style="width: 100%; table-layout: fixed; border-collapse: collapse;">
                <thead>
                    <tr class="text-gray-500 dark:text-gray-400" style="text-align: left;">
                        <th scope="col" style="{{ $cell }} font-weight: 500;">{{ $meta['label'] }}</th>
                        @if ($kind !== 'days')
                            <th scope="col" style="{{ $cell }} width: 30%;"><span class="sr-only">Share</span></th>
                        @endif
                        <th scope="col" style="{{ $number }} font-weight: 500; width: 6.5rem;">{{ $meta['value'] }}</th>
                        @if ($kind === 'days')
                            <th scope="col" style="{{ $number }} font-weight: 500; width: 6.5rem;">Page views</th>
                        @elseif ($kind === 'pages')
                            <th scope="col" style="{{ $number }} font-weight: 500; width: 6.5rem;">Visitors</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-top: 1px solid rgba(var(--gray-500), 0.18);">
                            <td style="{{ $cell }} {{ $clip }}">
                                @if ($kind === 'pages')
                                    @php
                                        // Only a path on this site becomes a link.
                                        $local = str_starts_with($row['label'], '/') && ! str_starts_with($row['label'], '//');
                                    @endphp
                                    @if ($local)
                                        <a href="{{ url($row['label']) }}" target="_blank" rel="noopener" class="font-medium" style="color: rgb(var(--primary-600));" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                                    @else
                                        <span class="font-medium" title="{{ $row['label'] }}">{{ $row['label'] ?: 'Unknown' }}</span>
                                    @endif
                                    @if ($row['title'] !== '' && $row['title'] !== '(not set)')
                                        <div class="text-gray-500 dark:text-gray-400" style="{{ $clip }} font-size: 0.75rem;">{{ $row['title'] }}</div>
                                    @endif
                                @else
                                    <span title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                                @endif
                            </td>
                            @if ($kind !== 'days')
                                <td style="{{ $cell }} padding-left: 1rem;" aria-hidden="true">
                                    <div style="height: 8px; border-radius: 4px; background: rgb(var(--primary-500)); width: {{ max(1, round($row['value'] / $max * 100)) }}%;"></div>
                                </td>
                            @endif
                            <td style="{{ $number }}">{{ number_format($row['value']) }}</td>
                            @if ($kind === 'days')
                                <td style="{{ $number }}">{{ number_format($row['views']) }}</td>
                            @elseif ($kind === 'pages')
                                <td style="{{ $number }}">{{ number_format($row['visitors']) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
