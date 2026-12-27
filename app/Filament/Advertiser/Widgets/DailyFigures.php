<?php

namespace App\Filament\Advertiser\Widgets;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Models\AdCampaignDay;
use App\Filament\Advertiser\Support\Mine;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One advert's figures as a table, newest day first: the same numbers the two
 * charts draw, for reading exactly and for anyone who cannot read a chart.
 * Only shown on an advert's own page.
 */
class DailyFigures extends TableWidget
{
    public ?Model $record = null;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Day by day';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        $ids = $this->record instanceof AdCampaign ? Mine::ids($this->record) : [];

        return $table
            ->query(AdCampaignDay::query()->whereIn('ad_campaign_id', $ids === [] ? [0] : $ids))
            ->defaultSort('day', 'desc')
            ->paginated([10, 31, 100])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading('No figures yet')
            ->emptyStateDescription('Impressions and clicks are counted from the moment the advert goes live.')
            ->emptyStateIcon('heroicon-o-chart-bar')
            ->columns([
                Tables\Columns\TextColumn::make('day')
                    ->formatStateUsing(fn (string $state): string => Carbon::parse($state)->format('D, j M Y'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('views')->label('Impressions')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('clicks')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('click_rate')
                    ->label('Click rate')
                    ->alignEnd()
                    ->getStateUsing(fn (AdCampaignDay $record): string => ($rate = $record->ctr()) === null ? 'n/a' : number_format($rate, 2).'%'),
            ]);
    }
}
