<?php

namespace App\Filament\Advertiser\Resources\CampaignResource\Pages;

use App\Domains\Advertising\Services\CampaignStats;
use App\Filament\Advertiser\Resources\CampaignResource;
use App\Filament\Advertiser\Support\Mine;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListCampaigns extends ListRecords
{
    protected static string $resource = CampaignResource::class;

    public function mount(): void
    {
        parent::mount();

        // The figures in the table are read from the adverts on arrival.
        app(CampaignStats::class)->syncMany(Mine::campaigns()->whereNotNull('promotion_id')->where('ends_at', '>', now()->subDay())->get());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('book')
                ->label('Book an advert')
                ->icon('heroicon-o-plus')
                ->url('/advertise#book', shouldOpenInNewTab: true),
        ];
    }
}
