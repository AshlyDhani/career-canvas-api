<?php

namespace App\Filament\Seo;

use App\Domains\Seo\Services\SearchConsole;
use App\Domains\Seo\Services\SearchConsoleException;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Carbon;

/**
 * Clicks from Google, day by day. One series on purpose: impressions run tens
 * of times higher and would flatten the clicks line on a shared axis. They are
 * in the headline numbers and in the "Day by day" table under the page.
 */
class SearchChart extends ChartWidget
{
    use InteractsWithPageFilters;

    private const CLICKS = '#257de0';

    protected static ?string $heading = 'Clicks from Google by day';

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
            $timeline = app(SearchConsole::class)->report(SearchStats::days($this->filters))['timeline'];
        } catch (SearchConsoleException) {
            $timeline = [];
        }

        return [
            'datasets' => [[
                'label' => 'Clicks',
                'data' => array_column($timeline, 'clicks'),
                'borderColor' => self::CLICKS,
                'backgroundColor' => self::CLICKS,
                'borderWidth' => 2,
                'pointRadius' => 0,
                'pointHoverRadius' => 5,
                'pointHitRadius' => 12,
                'tension' => 0.25,
                'fill' => false,
            ]],
            'labels' => array_map(fn (array $day): string => Carbon::parse($day['date'])->format('j M'), $timeline),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => [
                // One line, named in the heading: a legend would only repeat it.
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0, 'maxTicksLimit' => 6]],
                'x' => ['grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 10, 'maxRotation' => 0, 'autoSkip' => true]],
            ],
        ];
    }
}
