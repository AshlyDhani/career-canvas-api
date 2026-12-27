<?php

namespace App\Filament\Candidate\Resources\CvResource\Pages;

use App\Filament\Candidate\Resources\CvResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageCvs extends ManageRecords
{
    protected static string $resource = CvResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('build')
                ->label('Open the CV builder')
                ->icon('heroicon-o-pencil-square')
                ->url('/cv/builder', shouldOpenInNewTab: true),
        ];
    }
}
