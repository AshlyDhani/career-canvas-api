<?php

namespace App\Filament\Resources\AdPlacementResource\Pages;

use App\Filament\Resources\AdPlacementResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAdPlacement extends CreateRecord
{
    protected static string $resource = AdPlacementResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
