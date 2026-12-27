<?php

namespace App\Filament\Candidate\Resources\MyApplicationResource\Pages;

use App\Filament\Candidate\Resources\MyApplicationResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMyApplication extends ViewRecord
{
    protected static string $resource = MyApplicationResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->jobPost?->title ?? 'Application';
    }
}
