<?php

namespace App\Filament\Resources\SeoPageResource\Pages;

use App\Filament\Resources\SeoPageResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageSeoPages extends ManageRecords
{
    protected static string $resource = SeoPageResource::class;

    public function getSubheading(): ?string
    {
        return 'What one page says to search engines, when you want other words than the built-in ones. Wording for a whole kind of page (every job, every category) is set under SEO settings.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Add override')->modalWidth('2xl')->createAnother(false),
        ];
    }
}
