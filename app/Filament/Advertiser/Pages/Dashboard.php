<?php

namespace App\Filament\Advertiser\Pages;

use App\Domains\Advertising\Services\CampaignStats;
use App\Filament\Advertiser\Resources\CampaignResource;
use App\Filament\Advertiser\Support\Mine;
use App\Filament\Advertiser\Widgets\ClicksChart;
use App\Filament\Advertiser\Widgets\ImpressionsChart;
use App\Filament\Advertiser\Widgets\MyCampaigns;
use App\Filament\Advertiser\Widgets\PerformanceStats;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;

/** Advertising home: how the adverts did over the last days, and each booking. */
class Dashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $title = 'Advertising dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    public function mount(): void
    {
        // Figures are read from the adverts on arrival, so the page is right
        // to the minute and not to the last scheduled run.
        app(CampaignStats::class)->syncMany(Mine::campaigns()->whereNotNull('promotion_id')->where('ends_at', '>', now()->subDay())->get());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('campaigns')
                ->label('My adverts')
                ->icon('heroicon-o-megaphone')
                ->color('gray')
                ->url(CampaignResource::getUrl('index')),
            Action::make('book')
                ->label('Book an advert')
                ->icon('heroicon-o-plus')
                ->url('/advertise#book', shouldOpenInNewTab: true),
        ];
    }

    /** Named one by one: the day-by-day table belongs to one advert's page, not here. */
    public function getWidgets(): array
    {
        return [
            PerformanceStats::class,
            ImpressionsChart::class,
            ClicksChart::class,
            MyCampaigns::class,
        ];
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }
}
