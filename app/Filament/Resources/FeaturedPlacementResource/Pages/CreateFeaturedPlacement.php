<?php

namespace App\Filament\Resources\FeaturedPlacementResource\Pages;

use App\Domains\Admin\Services\FeaturedPlacementManager;
use App\Filament\Resources\FeaturedPlacementResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateFeaturedPlacement extends CreateRecord
{
    protected static string $resource = FeaturedPlacementResource::class;

    protected static ?string $title = 'Grant placement';

    protected static bool $canCreateAnother = false;

    /** Same path as the admin API: starts now, flags the post, writes the audit entry. */
    protected function handleRecordCreation(array $data): Model
    {
        $data['placeable_id'] = (int) $data['placeable_id'];

        return app(FeaturedPlacementManager::class)->grant(auth()->user(), $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
