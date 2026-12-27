<?php

namespace App\Filament\Resources\FaqGroupResource\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Web\Support\Faqs;
use App\Filament\Resources\FaqGroupResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditFaqGroup extends EditRecord
{
    protected static string $resource = FaqGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view')
                ->label('View on site')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): string => url(Faqs::PATH).'#'.$this->getRecord()->slug, shouldOpenInNewTab: true),
            Actions\DeleteAction::make()
                ->modalDescription('The topic and every question under it are removed from the page.'),
        ];
    }

    protected function afterSave(): void
    {
        app(AdminAudit::class)->record(auth()->user(), 'update_faqs', $this->getRecord(), metadata: [
            'topic' => $this->getRecord()->title,
            'questions' => $this->getRecord()->faqs()->count(),
        ]);
    }
}
