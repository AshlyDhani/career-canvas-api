<?php

namespace App\Filament\Resources\FaqGroupResource\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Admin\Services\PageCache;
use App\Domains\Web\Support\FaqDefaults;
use App\Domains\Web\Support\Faqs;
use App\Filament\Resources\FaqGroupResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListFaqGroups extends ListRecords
{
    protected static string $resource = FaqGroupResource::class;

    public function getSubheading(): ?string
    {
        return 'The questions on the FAQs page, by topic. Open a topic to write, reorder or hide its questions. Changes show on the site straight away.';
    }

    /** Reordering writes straight to the table, so the cached page is cleared here. */
    public function reorderTable(array $order): void
    {
        parent::reorderTable($order);

        app(PageCache::class)->flush();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view')
                ->label('View the page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(url(Faqs::PATH), shouldOpenInNewTab: true),
            Actions\Action::make('restore')
                ->label('Restore the originals')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Restore the original questions?')
                ->modalDescription('Every topic and question is replaced with the set the site started with. Anything added or changed here since then is lost.')
                ->modalSubmitActionLabel('Restore')
                ->action(function (): void {
                    FaqDefaults::restore();
                    app(PageCache::class)->flush();
                    app(AdminAudit::class)->record(auth()->user(), 'restore_faqs');

                    Notification::make()->title('The original questions are back')->success()->send();
                }),
            Actions\CreateAction::make()->label('Add topic'),
        ];
    }
}
