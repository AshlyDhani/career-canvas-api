<?php

namespace App\Filament\Resources\SeoRedirectResource\Pages;

use App\Filament\Resources\SeoRedirectResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageSeoRedirects extends ManageRecords
{
    protected static string $resource = SeoRedirectResource::class;

    public function getSubheading(): ?string
    {
        return 'Old addresses that forward to new ones. A redirect here wins over the page at that address, and takes effect straight away.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Add redirect'),
        ];
    }
}
