<?php

namespace App\Filament\Candidate\Widgets;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Filament\Candidate\Resources\MyApplicationResource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The most recent applications and where each stands. */
class MyLatestApplications extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Your latest applications';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(MyApplicationResource::getEloquentQuery()->with('jobPost.employerProfile'))
            ->defaultSort('applied_at', 'desc')
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (Application $record): string => MyApplicationResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No applications yet')
            ->emptyStateDescription('Find a job you like and apply: it will show here with its progress.')
            ->emptyStateIcon('heroicon-o-paper-airplane')
            ->emptyStateActions([
                Tables\Actions\Action::make('browse')->label('Browse jobs')->url('/jobs', shouldOpenInNewTab: true),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('jobPost.title')
                    ->label('Job')
                    ->weight('medium')
                    ->placeholder('Job removed')
                    ->description(fn (Application $record): ?string => $record->jobPost?->employerProfile?->company_name),
                Tables\Columns\TextColumn::make('status')
                    ->label('Where it stands')
                    ->badge()
                    ->formatStateUsing(fn (ApplicationStatus $state): string => MyApplicationResource::stageLabel($state))
                    ->color(fn (ApplicationStatus $state): string => $state->color()),
                Tables\Columns\TextColumn::make('applied_at')->label('Applied')->since()->alignEnd(),
            ]);
    }
}
