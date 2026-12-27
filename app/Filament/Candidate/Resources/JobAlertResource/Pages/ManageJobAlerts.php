<?php

namespace App\Filament\Candidate\Resources\JobAlertResource\Pages;

use App\Filament\Candidate\Resources\JobAlertResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageJobAlerts extends ManageRecords
{
    protected static string $resource = JobAlertResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('New alert')
                ->mutateFormDataUsing(function (array $data): array {
                    $data['user_id'] = auth()->id();
                    $data['filters'] = array_filter((array) ($data['filters'] ?? [])) ?: null;

                    return $data;
                }),
        ];
    }
}
