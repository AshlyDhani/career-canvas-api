<?php

namespace App\Filament\Pages;

use App\Domains\Admin\Services\PageCache;
use App\Domains\Admin\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;

/** Admin home: the numbers that matter today and the review queue. */
class Dashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('clear_page_cache')
                ->label('Clear page cache')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Clear the public page cache')
                ->modalDescription('Public pages are stored for a few minutes so they load fast. Clearing makes every page rebuild on its next visit, so a change you just made shows straight away.')
                ->modalSubmitActionLabel('Clear cache')
                ->action(function (): void {
                    app(SiteSettings::class)->forget();

                    app(PageCache::class)->flush()
                        ? Notification::make()->title('Page cache cleared')->success()->send()
                        : Notification::make()->title('The page cache could not be cleared')->body('Check that storage/framework/cache is writable.')->danger()->send();
                }),
        ];
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }
}
