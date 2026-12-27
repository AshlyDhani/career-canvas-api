{{--
    A booking's performance report (App\Domains\Advertising\Services\CampaignReport),
    drawn by dompdf: tables and blocks only, no flex or grid.

    The two charts are table rows of bottom-aligned bars. Impressions and
    clicks differ a hundredfold, so each has its own chart and its own scale
    instead of sharing one with two axes. The table underneath carries the
    same numbers as text.
--}}
@php
    /** @var \App\Domains\Advertising\Models\AdCampaign $campaign */
    use App\Domains\Advertising\Models\AdCampaign;
    use Illuminate\Support\Carbon;

    $date = fn ($value) => $value ? $value->copy()->timezone($zone)->format('j M Y') : null;
    $ctr = $campaign->ctr();
    $state = $campaign->state();
    $plotWidth = 444; // points, the room the bars have inside a panel
    $plotHeight = 96;
    $count = count($series);
    $cell = $count > 0 ? $plotWidth / $count : $plotWidth;
    $bar = max(1.5, min(18, $cell - 2));
    $stateColours = [
        AdCampaign::LIVE => ['#e6f4ea', '#0b6b1d'],
        AdCampaign::SCHEDULED => ['#e8f1fd', '#1657a8'],
        AdCampaign::ENDED => ['#eef0f3', '#4b5563'],
    ];
    [$stateBg, $stateInk] = $stateColours[$state] ?? ['#fdf3e1', '#8a5a00'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Advert report {{ $campaign->reference() }}: {{ $campaign->company }}</title>
    <style>
        @page { margin: 38pt 40pt 54pt; }
        * { box-sizing: border-box; }
        body { font-family: Helvetica, Arial, sans-serif; color: #191919; font-size: 9.5pt; line-height: 1.45; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .muted { color: #666666; }
        .eyebrow { font-size: 7.5pt; letter-spacing: 1.4px; text-transform: uppercase; color: #666666; font-weight: bold; }

        .head td { vertical-align: middle; padding: 0; }
        .head .title { text-align: right; }
        .head .site { font-size: 17pt; font-weight: bold; color: #0a1930; }
        .rule { height: 3px; background: #0a1930; margin: 12pt 0 18pt; }
        .rule span { display: block; height: 3px; width: 64pt; background: #b6f23c; }

        h1 { font-size: 21pt; line-height: 1.15; margin: 4pt 0 2pt; color: #0a1930; }
        h2 { font-size: 11.5pt; margin: 0 0 8pt; color: #0a1930; }
        .badge { display: inline-block; padding: 2pt 8pt; border-radius: 9pt; font-size: 8pt; font-weight: bold; }

        .facts td { padding: 0 14pt 0 0; vertical-align: top; }
        .facts .value { font-size: 10pt; font-weight: bold; color: #191919; }

        .tiles { margin: 18pt 0 6pt; }
        .tiles td { width: 25%; padding: 0 5pt; vertical-align: top; }
        .tiles td.first { padding-left: 0; }
        .tiles td.last { padding-right: 0; }
        .tile { border: 1px solid #e3e6ea; border-radius: 7pt; padding: 10pt 11pt 9pt; }
        .tile .figure { font-size: 20pt; font-weight: bold; color: #0a1930; line-height: 1.15; margin-top: 2pt; }
        .tile .note { font-size: 7.5pt; color: #666666; margin-top: 1pt; }

        .panel { border: 1px solid #e3e6ea; border-radius: 7pt; padding: 12pt 13pt 10pt; margin-top: 12pt; page-break-inside: avoid; }
        .panel .caption td { padding: 0 0 8pt; vertical-align: bottom; }
        .panel .caption .peak { text-align: right; font-size: 8pt; color: #666666; }
        .key { display: inline-block; width: 7pt; height: 7pt; border-radius: 2pt; margin-right: 4pt; }
        .axis { width: 34pt; font-size: 7pt; color: #666666; text-align: right; padding: 0 6pt 0 0; vertical-align: top; }
        .axis.zero { vertical-align: bottom; }
        .plot { border-top: 1px dashed #d5d9de; border-bottom: 1px solid #b9bfc7; }
        .bars td { vertical-align: bottom; padding: 0; text-align: center; }
        .ticks td { font-size: 7pt; color: #666666; padding: 3pt 0 0; }

        .days { margin-top: 6pt; }
        .days th { text-align: right; font-size: 7.5pt; letter-spacing: 0.8px; text-transform: uppercase; color: #666666; padding: 6pt 8pt; border-bottom: 1px solid #b9bfc7; }
        .days td { text-align: right; padding: 5pt 8pt; border-bottom: 1px solid #eceef1; }
        .days th.day, .days td.day { text-align: left; padding-left: 0; }
        .days tr.total td { font-weight: bold; border-top: 1px solid #b9bfc7; border-bottom: 0; }

        .notes { margin-top: 16pt; font-size: 8pt; color: #666666; page-break-inside: avoid; }
        .notes p { margin: 0 0 4pt; }

        .foot { position: fixed; bottom: -34pt; left: 0; right: 0; font-size: 7.5pt; color: #666666; border-top: 1px solid #e3e6ea; padding-top: 6pt; }
        .foot td { padding: 0; }
        .foot .page { text-align: right; }
        .foot .page:after { content: "Page " counter(page); }
    </style>
</head>
<body>
    <div class="foot">
        <table><tr>
            <td>{{ $site }} · {{ preg_replace('#^https?://#', '', rtrim($siteUrl, '/')) }} · Advert report {{ $campaign->reference() }}, made {{ $generatedAt->format('j M Y, H:i') }}</td>
            <td class="page"></td>
        </tr></table>
    </div>

    <table class="head"><tr>
        <td>
            @if ($logo)
                <img src="{{ $logo }}" alt="{{ $site }}" style="height: 26pt;">
            @else
                <span class="site">{{ $site }}</span>
            @endif
        </td>
        <td class="title">
            <div class="eyebrow">Advert performance report</div>
            <div class="muted">{{ $generatedAt->format('j F Y') }}</div>
        </td>
    </tr></table>
    <div class="rule"><span></span></div>

    <div class="eyebrow">{{ $campaign->reference() }} · {{ $campaign->package_name }}</div>
    <h1>{{ $campaign->company }}</h1>
    <p style="margin: 0 0 12pt;">
        <span class="badge" style="background: {{ $stateBg }}; color: {{ $stateInk }};">{{ $campaign->stateLabel() }}</span>
        <span class="muted">&nbsp; Links to {{ \Illuminate\Support\Str::limit(preg_replace('#^https?://#', '', $campaign->target_url), 70) }}</span>
    </p>

    <table class="facts"><tr>
        <td>
            <div class="eyebrow">Run</div>
            <div class="value">{{ $campaign->starts_at ? $date($campaign->starts_at).' to '.$date($campaign->ends_at) : 'Not started yet' }}</div>
        </td>
        <td>
            <div class="eyebrow">Length</div>
            <div class="value">{{ $campaign->days }} days</div>
        </td>
        <td>
            <div class="eyebrow">Shown</div>
            <div class="value">{{ ['leaderboard' => 'Top banner spaces', 'sidebar' => 'Sidebar', 'native' => 'In the job feed'][$campaign->shape] ?? 'Across the site' }}</div>
        </td>
        <td>
            <div class="eyebrow">Paid</div>
            <div class="value">{{ $campaign->isPaid() ? $campaign->money() : 'Awaiting payment' }}</div>
        </td>
    </tr></table>

    <table class="tiles"><tr>
        <td class="first"><div class="tile">
            <div class="eyebrow">Impressions</div>
            <div class="figure">{{ number_format($campaign->views) }}</div>
            <div class="note">{{ $daysRun > 0 ? 'About '.number_format($averageViews).' a day' : 'Counted once it is live' }}</div>
        </div></td>
        <td><div class="tile">
            <div class="eyebrow">Clicks</div>
            <div class="figure">{{ number_format($campaign->clicks) }}</div>
            <div class="note">Visits to your link</div>
        </div></td>
        <td><div class="tile">
            <div class="eyebrow">Click rate</div>
            <div class="figure">{{ $ctr === null ? 'n/a' : number_format($ctr, 2).'%' }}</div>
            <div class="note">Clicks per 100 impressions</div>
        </div></td>
        <td class="last"><div class="tile">
            <div class="eyebrow">{{ $state === AdCampaign::LIVE ? 'Day of the run' : 'Days run' }}</div>
            <div class="figure">{{ $dayOfRun }} <span style="font-size: 10pt; color: #666666; font-weight: normal;">of {{ $campaign->days }}</span></div>
            <div class="note">{{ $state === AdCampaign::LIVE ? 'Ends '.$date($campaign->ends_at) : ($state === AdCampaign::ENDED ? 'Run complete' : $campaign->stateLabel()) }}</div>
        </div></td>
    </tr></table>

    @if ($count > 0)
        @foreach ($charts as $chart)
            @php
                $columns = $chart['columns'];
                $peak = $columns['peak'] !== null ? $series[$columns['peak']] : null;
                $ticks = array_values(array_filter(array_column($columns['items'], 'label')));
            @endphp
            <div class="panel">
                <table class="caption"><tr>
                    <td><h2 style="margin: 0;"><span class="key" style="background: {{ $chart['colour'] }};"></span>{{ $chart['title'] }}</h2></td>
                    <td class="peak">
                        @if ($peak)
                            Highest day: {{ number_format($columns['max']) }} on {{ Carbon::parse($peak['day'])->format('j M') }}
                        @else
                            Nothing counted yet
                        @endif
                    </td>
                </tr></table>
                <table style="width: {{ $plotWidth + 34 }}pt;"><tr>
                    <td class="axis" style="height: {{ $plotHeight / 2 }}pt;">{{ number_format($columns['max']) }}</td>
                    <td rowspan="2" class="plot">
                        <table class="bars" style="width: {{ $plotWidth }}pt;"><tr>
                            @foreach ($columns['items'] as $item)
                                <td style="height: {{ $plotHeight }}pt; width: {{ round($cell, 2) }}pt;">
                                    @if ($item['value'] > 0)
                                        {{-- Rounded at the top, square on the baseline. --}}
                                        <div style="margin: 0 auto; width: {{ round($bar, 2) }}pt; height: {{ max(1.5, round($item['height'] * $plotHeight / 100, 1)) }}pt; background: {{ $chart['colour'] }}; border-radius: {{ min(3, round($bar / 2, 1)) }}pt {{ min(3, round($bar / 2, 1)) }}pt 0 0;"></div>
                                    @endif
                                </td>
                            @endforeach
                        </tr></table>
                    </td>
                </tr><tr>
                    <td class="axis zero" style="height: {{ $plotHeight / 2 }}pt;">0</td>
                </tr></table>
                @if (count($ticks) === $count)
                    {{-- A short run: a date under every bar. --}}
                    <table class="ticks" style="width: {{ $plotWidth + 34 }}pt;"><tr>
                        <td style="width: 34pt;"></td>
                        @foreach ($ticks as $tick)
                            <td style="width: {{ round($cell, 2) }}pt; text-align: center;">{{ $tick }}</td>
                        @endforeach
                    </tr></table>
                @else
                    <table class="ticks" style="width: {{ $plotWidth + 34 }}pt;"><tr>
                        <td style="width: 34pt;"></td>
                        @foreach ($ticks as $index => $tick)
                            <td style="text-align: {{ count($ticks) === 1 || $index === 0 ? 'left' : ($index === count($ticks) - 1 ? 'right' : 'center') }};">{{ $tick }}</td>
                        @endforeach
                    </tr></table>
                @endif
            </div>
        @endforeach
    @else
        <div class="panel">
            <h2>No figures yet</h2>
            <p class="muted" style="margin: 0;">Impressions and clicks are counted from the moment the advert goes live. This report fills in day by day after that.</p>
        </div>
    @endif

    @if ($artwork)
        <div class="panel">
            <h2>The advert</h2>
            <img src="{{ $artwork['src'] }}" alt="" style="width: {{ $artwork['width'] }}pt; height: {{ $artwork['height'] }}pt; border: 1px solid #e3e6ea;">
        </div>
    @elseif ($campaign->headline)
        <div class="panel">
            <h2>The advert</h2>
            <div style="font-size: 11pt; font-weight: bold;">{{ $campaign->headline }}</div>
            @if ($campaign->body)<div class="muted">{{ $campaign->body }}</div>@endif
        </div>
    @endif

    @if ($count > 0)
        <h2 style="margin-top: 20pt;">Day by day</h2>
        <table class="days">
            <thead><tr>
                <th class="day">Day</th><th>Impressions</th><th>Clicks</th><th>Click rate</th>
            </tr></thead>
            <tbody>
                @foreach ($series as $day)
                    <tr>
                        <td class="day">{{ Carbon::parse($day['day'])->format('D, j M Y') }}</td>
                        <td>{{ number_format($day['views']) }}</td>
                        <td>{{ number_format($day['clicks']) }}</td>
                        <td>{{ $day['views'] > 0 ? number_format($day['clicks'] / $day['views'] * 100, 2).'%' : 'n/a' }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td class="day">Total</td>
                    <td>{{ number_format($campaign->views) }}</td>
                    <td>{{ number_format($campaign->clicks) }}</td>
                    <td>{{ $ctr === null ? 'n/a' : number_format($ctr, 2).'%' }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <div class="notes">
        <p><strong>How these are counted.</strong> An impression is counted when at least half of the advert has been on a visitor's screen for one second. A click is counted each time someone opens the advert's link. Known bots and crawlers are left out of both.</p>
        <p>Days are in {{ str_replace('_', ' ', $zone) }} time. Today's figures keep rising until midnight.</p>
    </div>
</body>
</html>
