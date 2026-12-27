<?php

namespace App\Filament\Resources\AdPackageResource\Pages;

use App\Filament\Resources\AdPackageResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAdPackages extends ListRecords
{
    protected static string $resource = AdPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('page')
                ->label('See the Advertise page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url('/advertise#packages', shouldOpenInNewTab: true),
            Actions\CreateAction::make()->label('New package'),
        ];
    }
}
