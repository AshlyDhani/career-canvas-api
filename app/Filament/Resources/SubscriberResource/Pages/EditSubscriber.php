<?php

namespace App\Filament\Resources\SubscriberResource\Pages;

use App\Filament\Resources\SubscriberResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSubscriber extends EditRecord
{
    protected static string $resource = SubscriberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    /** The manage/unsubscribe token is a credential: keep it out of the page state. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['token']);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = CreateSubscriber::normalise($data);

        // Keep the original opt-out time when the subscriber was already off.
        if (($data['is_active'] ?? true) === false && $this->getRecord()->unsubscribed_at !== null) {
            $data['unsubscribed_at'] = $this->getRecord()->unsubscribed_at;
        }

        return $data;
    }
}
