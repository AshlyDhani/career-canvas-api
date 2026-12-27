<?php

namespace App\Filament\Insights;

use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

/**
 * One ranked list from the report (pages, traffic channels or countries), or
 * the day-by-day numbers as a table. Which one is set where the Insights page
 * lists its widgets.
 */
class InsightsBreakdown extends Widget
{
    use InteractsWithPageFilters;

    public const REPORTS = [
        'pages' => ['heading' => 'Most viewed pages', 'description' => 'The ten pages opened most often.', 'label' => 'Page', 'value' => 'Views'],
        'channels' => ['heading' => 'How visitors arrive', 'description' => 'Search, social media, links on other sites, or typing the address.', 'label' => 'Channel', 'value' => 'Visits'],
        'countries' => ['heading' => 'Where visitors are', 'description' => 'By country.', 'label' => 'Country', 'value' => 'Visitors'],
        'days' => ['heading' => 'Day by day', 'description' => 'The numbers behind the chart.', 'label' => 'Day', 'value' => 'Visitors'],
    ];

    protected static string $view = 'filament.insights.breakdown';

    protected static bool $isLazy = false;

    #[Locked]
    public string $report = 'pages';

    public function getColumnSpan(): int|string|array
    {
        return in_array($this->report, ['channels', 'countries'], true) ? 1 : 'full';
    }

    protected function getViewData(): array
    {
        $report = array_key_exists($this->report, self::REPORTS) ? $this->report : 'pages';

        try {
            $data = app(GoogleAnalytics::class)->report(InsightsStats::days($this->filters));
        } catch (GoogleAnalyticsException) {
            $data = null;
        }

        if ($report === 'days') {
            // Newest day first, as a table is read.
            $rows = array_map(fn (array $day): array => [
                'label' => Carbon::parse($day['date'])->format('D j M Y'),
                'value' => $day['visitors'],
                'views' => $day['views'],
            ], array_reverse($data['timeline'] ?? []));
        } else {
            $rows = $data[$report] ?? [];
        }

        return [
            'kind' => $report,
            'meta' => self::REPORTS[$report],
            'rows' => $rows,
            'max' => max(1, ...array_column($rows, 'value'), ...[0]),
        ];
    }
}
