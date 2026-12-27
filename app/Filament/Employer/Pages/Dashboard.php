<?php

namespace App\Filament\Employer\Pages;

use App\Filament\Employer\Resources\ApplicationResource;
use App\Filament\Employer\Resources\JobPostResource;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;

/** Recruitment home: where hiring stands today and what needs a decision. */
class Dashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?string $title = 'Recruitment dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('applicants')
                ->label('Review applicants')
                ->icon('heroicon-o-users')
                ->color('gray')
                ->url(ApplicationResource::getUrl('index')),
            Action::make('post_job')
                ->label('Post a job')
                ->icon('heroicon-o-plus')
                ->url(JobPostResource::getUrl('create')),
        ];
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }
}
