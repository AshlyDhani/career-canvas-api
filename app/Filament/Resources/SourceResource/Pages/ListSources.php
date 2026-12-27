<?php

namespace App\Filament\Resources\SourceResource\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\SourceReport;
use App\Filament\Resources\SourceResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSources extends ListRecords
{
    protected static string $resource = SourceResource::class;

    /** Said once, above everything, while the collector itself is stopped. */
    public function getSubheading(): ?string
    {
        return app(SourceReport::class)->collectorNotice();
    }

    protected function getHeaderWidgets(): array
    {
        return [SourceResource\Widgets\SourceStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('check_all')
                ->label('Check all now')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Check every source at the next run')
                ->modalDescription('Each switched-on source is collected at the next run (the collector runs every 15 minutes), whatever its usual frequency. With many sources that run takes a while.')
                ->modalSubmitActionLabel('Check all')
                ->action(function (): void {
                    $count = Source::query()->crawlable()->where('adapter', '!=', 'manual')->update(['last_run_at' => null]);
                    app(AdminAudit::class)->record(auth()->user(), 'request_source_check', metadata: ['sources' => $count]);

                    Notification::make()
                        ->title($count.' '.str('source')->plural($count).' will be checked at the next run')
                        ->body(app(SourceReport::class)->collector()['stalled']
                            ? 'The collector is not running at the moment, so they wait until it is.'
                            : 'Results show here and under Collection runs.')
                        ->success()
                        ->send();
                }),
            Actions\CreateAction::make()->label('Add source'),
        ];
    }

    /** One tab per state, so "which one is failing" is a click away. */
    public function getTabs(): array
    {
        $report = app(SourceReport::class);
        $counts = $report->counts();
        $tabs = ['all' => Tab::make('All')->badge(array_sum($counts) ?: null)];

        foreach (SourceReport::STATES as $state => [$label, $color]) {
            // "Not run yet" only takes a tab while something is in it.
            if ($state === SourceReport::WAITING && $counts[$state] === 0) {
                continue;
            }

            $tabs[$state] = Tab::make($label)
                ->badge($counts[$state] ?: null)
                ->badgeColor($color)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('id', $report->ids($state) ?: [0]));
        }

        return $tabs;
    }
}
