<?php

namespace App\Filament\Resources\AdPackageResource\Pages;

use App\Filament\Resources\AdPackageResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAdPackage extends EditRecord
{
    protected static string $resource = AdPackageResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return AdPackageResource::forForm($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return AdPackageResource::fromForm($data, $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
