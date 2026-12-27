<?php

namespace App\Filament\Resources\AdPackageResource\Pages;

use App\Filament\Resources\AdPackageResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAdPackage extends CreateRecord
{
    protected static string $resource = AdPackageResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return AdPackageResource::fromForm($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
