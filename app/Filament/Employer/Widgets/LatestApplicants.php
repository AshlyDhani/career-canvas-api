<?php

namespace App\Filament\Employer\Widgets;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Filament\Employer\Resources\ApplicationResource;
use App\Filament\Employer\Support\Hiring;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The newest applicants still waiting for a first look. */
class LatestApplicants extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    protected static ?string $heading = 'Waiting for a first look';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                ApplicationResource::getEloquentQuery()
                    ->with('jobPost')
                    ->where('status', ApplicationStatus::New->value)
            )
            ->defaultSort('applied_at', 'desc')
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (Application $record): string => ApplicationResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nobody is waiting')
            ->emptyStateDescription('New applicants show here until you review them.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                Tables\Columns\TextColumn::make('applicant_name')
                    ->label('Applicant')
                    ->weight('medium')
                    ->state(fn (Application $record): string => $record->displayName())
                    ->description(fn (Application $record): ?string => $record->jobPost?->title),
                Tables\Columns\TextColumn::make('rating')
                    ->formatStateUsing(fn (?int $state): ?string => Hiring::stars($state))
                    ->color('warning')
                    ->placeholder(''),
                Tables\Columns\TextColumn::make('applied_at')->label('Applied')->since()->alignEnd(),
            ]);
    }
}
