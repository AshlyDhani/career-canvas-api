<?php

namespace App\Filament\Resources\SourceResource\Widgets;

use App\Domains\Aggregation\Support\SourceReport;
use App\Filament\Resources\SourceResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The numbers above the Sources list: how many are collecting, how many are in trouble, how many jobs they bring. */
class SourceStats extends StatsOverviewWidget
{
    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $report = app(SourceReport::class);
        $counts = $report->counts();
        $all = $report->all();
        $collector = $report->collector();

        $collecting = $counts[SourceReport::OK] + $counts[SourceReport::FAILING] + $counts[SourceReport::EMPTY] + $counts[SourceReport::WAITING];
        $tab = fn (string $state): string => SourceResource::getUrl('index', ['activeTab' => $state]);

        return [
            $collector['stalled']
                ? Stat::make('Collector', 'Not running')
                    ->description($collector['overdue'].' '.str('source')->plural($collector['overdue']).' waiting to be collected')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('danger')
                : Stat::make('Sources being collected', number_format($collecting))
                    ->description(($counts[SourceReport::OFF] > 0 ? number_format($counts[SourceReport::OFF]).' switched off' : 'All switched on')
                        .($collector['last'] ? ', last run '.$collector['last']->diffForHumans() : ''))
                    ->icon('heroicon-o-rss'),
            Stat::make('Failing', number_format($counts[SourceReport::FAILING]))
                ->description($counts[SourceReport::FAILING] > 0 ? 'Open the Failing tab to see why' : 'Every source ran without errors')
                ->icon($counts[SourceReport::FAILING] > 0 ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle')
                ->color($counts[SourceReport::FAILING] > 0 ? 'danger' : 'success')
                ->url($counts[SourceReport::FAILING] > 0 ? $tab(SourceReport::FAILING) : null),
            Stat::make('Working but no live jobs', number_format($counts[SourceReport::EMPTY]))
                ->description($counts[SourceReport::EMPTY] > 0 ? 'May need its reader updated' : 'None')
                ->icon('heroicon-o-exclamation-triangle')
                ->color($counts[SourceReport::EMPTY] > 0 ? 'warning' : 'gray')
                ->url($counts[SourceReport::EMPTY] > 0 ? $tab(SourceReport::EMPTY) : null),
            Stat::make('Live jobs from sources', number_format($report->liveJobs()))
                ->description(number_format(array_sum(array_column($all, 'new_week'))).' added in the last 7 days')
                ->icon('heroicon-o-briefcase'),
        ];
    }
}
