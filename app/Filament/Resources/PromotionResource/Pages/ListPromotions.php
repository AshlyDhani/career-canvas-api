<?php

namespace App\Filament\Resources\PromotionResource\Pages;

use App\Domains\Admin\Support\StarterPromotions;
use App\Filament\Pages\ManageAds;
use App\Filament\Resources\PromotionResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPromotions extends ListRecords
{
    protected static string $resource = PromotionResource::class;

    public function getSubheading(): ?string
    {
        return 'Our own sites, affiliate offers and banners booked by clients, shown in the ad positions alongside AdSense. A banner is placed by its size, and a page mixes the topics. How often a partner takes a position from AdSense is set under Advertising.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('advertising')
                ->label('Advertising settings')
                ->icon('heroicon-o-rectangle-group')
                ->color('gray')
                ->url(ManageAds::getUrl()),
            Actions\Action::make('starter')
                ->label('Restore starter set')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Adds back any of the promotions the site started with (scholarship site, Unicaf, InterServer, Trip.com) that have been deleted. The ones still here are not changed.')
                ->action(function (): void {
                    $added = StarterPromotions::install();

                    Notification::make()
                        ->title($added === 0 ? 'Nothing to add' : "Added {$added} promotions")
                        ->body($added === 0 ? 'Every starter promotion is already here.' : null)
                        ->success()
                        ->send();
                }),
            Actions\CreateAction::make(),
        ];
    }
}
