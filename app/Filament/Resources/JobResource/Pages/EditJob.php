<?php

namespace App\Filament\Resources\JobResource\Pages;

use App\Domains\Jobs\Enums\JobStatus;
use App\Filament\Resources\JobResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditJob extends EditRecord
{
    use FinalisesListing;

    protected static string $resource = JobResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view_on_site')
                ->label('View on site')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): string => route('jobs.show', $this->getRecord()->slug), shouldOpenInNewTab: true)
                ->visible(fn (): bool => in_array($this->getRecord()->status, [JobStatus::Published, JobStatus::Expired], true)),
            Actions\DeleteAction::make(),
        ];
    }

    /** System columns never reach the browser, not even inside the page state. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['search_document'], $data['search_vector'], $data['it_alert_sent_at']);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->finaliseListing($this->getRecord());
        $this->refreshFormData(['slug', 'category_locked']);
    }
}
