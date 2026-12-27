<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Domains\Admin\Services\AccountRemoval;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->modalDescription('Deletes the account with everything it owns: profile, CVs, applications, alerts and, for an employer, the company and its job posts (their listings are closed).')
                ->using(function (User $record): bool {
                    app(AccountRemoval::class)->deleteUser(auth()->user(), $record);

                    return true;
                }),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Belt and braces with the disabled field: your own role never changes here.
        if (UserResource::isSelf($this->getRecord())) {
            unset($data['role']);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();
        $verified = (bool) ($this->data['email_verified'] ?? ($record->email_verified_at !== null));

        if ($verified !== ($record->email_verified_at !== null)) {
            $record->forceFill(['email_verified_at' => $verified ? now() : null])->save();
        }

        // Never leave the typed password in the form state.
        $this->data['password'] = null;
        $this->data['password_confirmation'] = null;
    }
}
