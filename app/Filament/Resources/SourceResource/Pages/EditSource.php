<?php

namespace App\Filament\Resources\SourceResource\Pages;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\SourceReport;
use App\Filament\Resources\SourceResource;
use App\Filament\Resources\SourceRunResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;

class EditSource extends EditRecord
{
    protected static string $resource = SourceResource::class;

    /** The name before this save: jobs carry their source's name. */
    private ?string $nameBefore = null;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('check')
                ->label('Check now')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn (Source $record): bool => $record->is_enabled && $record->robots_allowed && $record->adapter !== 'manual')
                ->action(function (Source $record): void {
                    SourceResource::requestCheck($record);

                    Notification::make()
                        ->title($record->name.' will be checked at the next run')
                        ->body('The collector runs every 15 minutes. Save first if you changed the link.')
                        ->success()
                        ->send();
                }),
            Actions\Action::make('runs')
                ->label('Run history')
                ->icon('heroicon-o-queue-list')
                ->color('gray')
                ->url(fn (Source $record): string => SourceRunResource::getUrl('index', ['tableFilters' => ['source' => ['value' => $record->id]]])),
            Actions\DeleteAction::make(),
        ];
    }

    protected function beforeSave(): void
    {
        $this->nameBefore = $this->getRecord()->getOriginal('name');
    }

    /**
     * Jobs are tied to their source by its name, so a renamed source takes its
     * jobs along. Without this they would count as nobody's and the source
     * would look empty.
     */
    protected function afterSave(): void
    {
        $name = $this->getRecord()->name;

        if (filled($this->nameBefore) && $this->nameBefore !== $name) {
            DB::table('job_listings')->where('source_name', $this->nameBefore)->update(['source_name' => $name]);
        }

        app(SourceReport::class)->refresh();
    }
}
