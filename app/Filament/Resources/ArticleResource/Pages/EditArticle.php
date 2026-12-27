<?php

namespace App\Filament\Resources\ArticleResource\Pages;

use App\Filament\Resources\ArticleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view_on_site')
                ->label('View on site')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): string => route('blog.show', $this->getRecord()->slug), shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->getRecord()->status === 'published'
                    && ($this->getRecord()->published_at === null || $this->getRecord()->published_at->isPast())),
            Actions\DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $this->refreshFormData(['slug']);
    }
}
