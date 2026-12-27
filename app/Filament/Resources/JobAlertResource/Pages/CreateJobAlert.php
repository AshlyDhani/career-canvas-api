<?php

namespace App\Filament\Resources\JobAlertResource\Pages;

use App\Filament\Resources\JobAlertResource;
use Filament\Resources\Pages\CreateRecord;

class CreateJobAlert extends CreateRecord
{
    protected static string $resource = JobAlertResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
