<?php

namespace App\Filament\Candidate\Pages;

use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;

/** A job seeker's home: where their applications stand and what to do next. */
class Dashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?string $title = 'My account';

    protected static ?string $navigationLabel = 'Overview';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cv')
                ->label('Build my CV')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->url('/cv/builder', shouldOpenInNewTab: true),
            Action::make('jobs')
                ->label('Browse jobs')
                ->icon('heroicon-o-magnifying-glass')
                ->url('/jobs', shouldOpenInNewTab: true),
        ];
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }
}
