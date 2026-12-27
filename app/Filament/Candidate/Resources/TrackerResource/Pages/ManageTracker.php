<?php

namespace App\Filament\Candidate\Resources\TrackerResource\Pages;

use App\Filament\Candidate\Resources\TrackerResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageTracker extends ManageRecords
{
    protected static string $resource = TrackerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Track a job')
                ->mutateFormDataUsing(fn (array $data): array => $data + ['user_id' => auth()->id()]),
        ];
    }
}
