<?php

namespace App\Filament\Advertiser\Widgets;

use App\Domains\Advertising\Models\AdCampaign;
use App\Filament\Advertiser\Resources\CampaignResource;
use App\Filament\Advertiser\Support\CampaignUi;
use App\Filament\Advertiser\Support\Mine;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The latest bookings and where each stands, on the dashboard. */
class MyCampaigns extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Your adverts';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(Mine::campaigns())
            ->defaultSort('created_at', 'desc')
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (AdCampaign $record): string => CampaignResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No adverts yet')
            ->emptyStateDescription('Book your first advert and it shows here, with its figures from the day it goes live.')
            ->emptyStateIcon('heroicon-o-megaphone')
            ->emptyStateActions([
                Tables\Actions\Action::make('book')->label('Book an advert')->icon('heroicon-o-plus')->url('/advertise#book', shouldOpenInNewTab: true),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('package_name')
                    ->label('Advert')
                    ->weight('medium')
                    ->description(fn (AdCampaign $record): string => $record->reference().' · '.$record->company),
                CampaignUi::stateColumn(),
                CampaignUi::runColumn(),
                Tables\Columns\TextColumn::make('views')->label('Impressions')->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('clicks')->numeric()->alignEnd(),
                CampaignUi::rateColumn(),
            ]);
    }
}
