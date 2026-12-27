<?php

namespace App\Filament\Widgets;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\SourceReport;
use App\Filament\Resources\SourceResource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * On the dashboard, only while something is wrong: the job sources that are
 * failing or have gone empty, each with the reason, and a line when the
 * collector itself has stopped.
 */
class SourcesNeedingAttention extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Job sources needing attention';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $report = app(SourceReport::class);
        $counts = $report->counts();

        return $counts[SourceReport::FAILING] + $counts[SourceReport::EMPTY] > 0 || $report->collector()['stalled'];
    }

    public function table(Table $table): Table
    {
        $report = app(SourceReport::class);
        $failing = $report->ids(SourceReport::FAILING);
        $ids = [...$failing, ...$report->ids(SourceReport::EMPTY)];

        return $table
            ->query(Source::query()->whereIn('id', $ids ?: [0]))
            ->description($report->collectorNotice())
            ->emptyStateHeading('No source is failing')
            ->emptyStateDescription('Each source worked the last time it was collected.')
            ->emptyStateIcon('heroicon-o-check-circle')
            // Failing before empty, then by name.
            ->defaultSort(fn ($query) => ($failing !== []
                ? $query->orderByRaw('case when id in ('.implode(',', array_map('intval', $failing)).') then 0 else 1 end')
                : $query)->orderBy('name'))
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->columns([
                Tables\Columns\TextColumn::make('name')->weight('medium')
                    ->description(fn (Source $record): ?string => $record->feed_url ? str((string) preg_replace('#^https?://(www\.)?#', '', $record->feed_url))->limit(60)->toString() : null),
                Tables\Columns\TextColumn::make('health')
                    ->label('Status')
                    ->state(fn (Source $record): string => SourceReport::STATES[$report->for($record)['state']][0])
                    ->badge()
                    ->color(fn (Source $record): string => SourceReport::STATES[$report->for($record)['state']][1]),
                Tables\Columns\TextColumn::make('reason')
                    ->label('What is happening')
                    ->state(fn (Source $record): string => $report->for($record)['reason'])
                    ->wrap()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('last_success_at')->label('Last worked')->since()->placeholder('Never'),
            ])
            ->recordUrl(fn (Source $record): string => SourceResource::getUrl('edit', ['record' => $record]))
            ->headerActions([
                Tables\Actions\Action::make('all')
                    ->label('All sources')
                    ->link()
                    ->url(SourceResource::getUrl('index')),
            ]);
    }
}
