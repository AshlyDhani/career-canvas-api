<?php

namespace App\Filament\Candidate\Resources\AutoApplicationResource\Pages;

use App\Filament\Candidate\Pages\AutoApplySettings;
use App\Filament\Candidate\Resources\AutoApplicationResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageAutoApplications extends ManageRecords
{
    protected static string $resource = AutoApplicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('settings')
                ->label('Auto apply settings')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->url(AutoApplySettings::getUrl()),
        ];
    }
}
