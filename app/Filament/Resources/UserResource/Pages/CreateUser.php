<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        // email_verified_at is not mass assignable, so it is set here.
        $this->getRecord()->forceFill([
            'email_verified_at' => ($this->data['email_verified'] ?? true) ? now() : null,
        ])->save();
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
