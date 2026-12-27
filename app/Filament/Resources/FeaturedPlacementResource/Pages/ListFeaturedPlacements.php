<?php

namespace App\Filament\Resources\FeaturedPlacementResource\Pages;

use App\Filament\Resources\FeaturedPlacementResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListFeaturedPlacements extends ListRecords
{
    protected static string $resource = FeaturedPlacementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Grant placement'),
        ];
    }
}
