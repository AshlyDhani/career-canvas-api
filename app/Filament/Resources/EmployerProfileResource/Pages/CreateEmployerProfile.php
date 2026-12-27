<?php

namespace App\Filament\Resources\EmployerProfileResource\Pages;

use App\Filament\Resources\EmployerProfileResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployerProfile extends CreateRecord
{
    protected static string $resource = EmployerProfileResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
