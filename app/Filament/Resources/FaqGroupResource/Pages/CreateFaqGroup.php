<?php

namespace App\Filament\Resources\FaqGroupResource\Pages;

use App\Filament\Resources\FaqGroupResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFaqGroup extends CreateRecord
{
    protected static string $resource = FaqGroupResource::class;

    protected function getRedirectUrl(): string
    {
        return self::getResource()::getUrl('index');
    }
}
