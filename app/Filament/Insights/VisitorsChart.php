<?php

namespace App\Filament\Insights;

use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Carbon;

/**
 * Visitors and page views, day by day. Both are plain counts on one shared
 * axis. The two colours are told apart by people with colour blindness on the
 * light and the dark panel alike; the "Day by day" table under the page holds
 * the same numbers as text.
 */
class VisitorsChart extends ChartWidget
{
    use InteractsWithPageFilters;

    private const VISITORS = '#257de0';

    private const VIEWS = '#f47230';

    protected static ?string $heading = 'Visitors and page views by day';

    protected static ?string $maxHeight = '320px';

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        try {
            $timeline = app(GoogleAnalytics::class)->report(InsightsStats::days($this->filters))['timeline'];
        } catch (GoogleAnalyticsException) {
            $timeline = [];
        }

        $line = fn (string $label, string $key, string $colour): array => [
            'label' => $label,
            'data' => array_column($timeline, $key),
            'borderColor' => $colour,
            'backgroundColor' => $colour,
            'borderWidth' => 2,
            'pointRadius' => 0,
            'pointHoverRadius' => 5,
            'pointHitRadius' => 12,
            'tension' => 0.25,
            'fill' => false,
        ];

        return [
            'datasets' => [
                $line('Visitors', 'visitors', self::VISITORS),
                $line('Page views', 'views', self::VIEWS),
            ],
            'labels' => array_map(fn (array $day): string => Carbon::parse($day['date'])->format('j M'), $timeline),
        ];
    }

    protected function getOptions(): array
    {
        return [
            // Hovering anywhere over a day shows both numbers for that day.
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => [
                'legend' => ['display' => true, 'position' => 'bottom', 'labels' => ['usePointStyle' => true, 'boxHeight' => 8]],
            ],
            'scales' => [
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0, 'maxTicksLimit' => 6]],
                'x' => ['grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 10, 'maxRotation' => 0, 'autoSkip' => true]],
            ],
        ];
    }
}
