<?php

namespace App\Filament\Seo;

use App\Domains\Seo\Services\SearchConsole;
use App\Domains\Seo\Services\SearchConsoleException;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

/**
 * One ranked list from the Search Console report (searches, pages or devices),
 * or the day-by-day numbers as a table. Which one is set where the Search
 * performance page lists its widgets.
 */
class SearchBreakdown extends Widget
{
    use InteractsWithPageFilters;

    public const REPORTS = [
        'queries' => ['heading' => 'What people searched for', 'description' => 'The 25 searches that brought the most clicks. Google leaves out rare searches to protect privacy.', 'label' => 'Search'],
        'pages' => ['heading' => 'Pages found in search', 'description' => 'The 25 pages that got the most clicks from Google.', 'label' => 'Page'],
        'devices' => ['heading' => 'Devices', 'description' => 'What people searched on.', 'label' => 'Device'],
        'days' => ['heading' => 'Day by day', 'description' => 'The numbers behind the chart.', 'label' => 'Day'],
    ];

    protected static string $view = 'filament.seo.breakdown';

    protected static bool $isLazy = false;

    #[Locked]
    public string $report = 'queries';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $report = array_key_exists($this->report, self::REPORTS) ? $this->report : 'queries';

        try {
            $data = app(SearchConsole::class)->report(SearchStats::days($this->filters));
        } catch (SearchConsoleException) {
            $data = null;
        }

        if ($report === 'days') {
            // Newest day first, as a table is read.
            $rows = array_map(fn (array $day): array => [
                'label' => Carbon::parse($day['date'])->format('D j M Y'),
                'clicks' => $day['clicks'],
                'impressions' => $day['impressions'],
            ], array_reverse($data['timeline'] ?? []));
        } else {
            $rows = $data[$report] ?? [];
        }

        return [
            'kind' => $report,
            'meta' => self::REPORTS[$report],
            'rows' => $rows,
            'max' => max(1, ...array_column($rows, 'clicks'), ...[0]),
        ];
    }
}
