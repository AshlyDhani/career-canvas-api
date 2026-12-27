<?php

namespace App\Filament\Resources\NotFoundResource\Pages;

use App\Domains\Seo\Models\NotFoundHit;
use App\Filament\Resources\NotFoundResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageNotFound extends ManageRecords
{
    protected static string $resource = NotFoundResource::class;

    public function getSubheading(): ?string
    {
        return 'Addresses visitors and search engines asked for that do not exist. Redirect the ones worth keeping to a live page; the rest drop off after two months without a visit.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('clear')
                ->label('Clear the list')
                ->icon('heroicon-o-trash')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Every address is removed. The list starts again from the next dead link someone follows.')
                ->visible(fn (): bool => NotFoundHit::query()->exists())
                ->action(function (): void {
                    NotFoundHit::query()->delete();

                    Notification::make()->title('List cleared')->success()->send();
                }),
        ];
    }
}
