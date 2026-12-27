<?php

namespace App\Filament\Resources\JobResource\Pages;

use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Services\CategoryAssigner;
use App\Filament\Resources\JobResource;
use Filament\Resources\Pages\CreateRecord;

class CreateJob extends CreateRecord
{
    use FinalisesListing;

    protected static string $resource = JobResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // No category picked: file it the way a collected job is filed.
        if (blank($data['category_id'] ?? null)) {
            $data['category_id'] = app(CategoryAssigner::class)->classify(
                (string) $data['title'],
                null,
                $data['description'] ?? null,
                Hub::find($data['hub_id'])?->slug,
            )->id;
            $data['category_locked'] = false;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->finaliseListing($this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
