<?php

namespace App\Filament\Resources\CandidateProfileResource\Pages;

use App\Filament\Resources\CandidateProfileResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCandidateProfile extends EditRecord
{
    protected static string $resource = CandidateProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->modalDescription('Removes the profile from the talent pool. The sign-in account and CVs are kept.'),
        ];
    }

    /**
     * The contact fields are hidden on the model (so the API never leaks
     * them), which also keeps them out of the form. Put them back for the
     * admin, or saving would blank them.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (['contact_name', 'contact_email', 'contact_phone', 'contact_whatsapp'] as $field) {
            $data[$field] = $this->getRecord()->getAttribute($field);
        }

        return $data;
    }
}
