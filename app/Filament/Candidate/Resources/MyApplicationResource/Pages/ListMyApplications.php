<?php

namespace App\Filament\Candidate\Resources\MyApplicationResource\Pages;

use App\Filament\Candidate\Resources\MyApplicationResource;
use Filament\Resources\Pages\ListRecords;

class ListMyApplications extends ListRecords
{
    protected static string $resource = MyApplicationResource::class;

    public function getSubheading(): ?string
    {
        return 'When you apply, the employer sees your name, email, phone, profile and CV. Nobody else does.';
    }
}
