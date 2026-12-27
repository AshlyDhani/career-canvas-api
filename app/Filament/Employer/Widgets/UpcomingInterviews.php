<?php

namespace App\Filament\Employer\Widgets;

use App\Domains\Employer\Models\ApplicationInterview;
use App\Filament\Employer\Resources\ApplicationResource;
use App\Filament\Employer\Resources\InterviewResource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The next interviews in the diary. */
class UpcomingInterviews extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 1;

    protected static ?string $heading = 'Upcoming interviews';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                InterviewResource::getEloquentQuery()
                    ->with('application.jobPost')
                    ->where('outcome', 'scheduled')
                    ->where('scheduled_at', '>=', now()->startOfDay())
            )
            ->defaultSort('scheduled_at', 'asc')
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (ApplicationInterview $record): ?string => $record->application
                ? ApplicationResource::getUrl('view', ['record' => $record->application])
                : null)
            ->emptyStateHeading('No interviews booked')
            ->emptyStateDescription('Open an applicant and choose "Schedule interview".')
            ->emptyStateIcon('heroicon-o-calendar-days')
            ->columns([
                Tables\Columns\TextColumn::make('scheduled_at')
                    ->label('When')
                    ->dateTime('D j M, H:i')
                    ->weight('medium')
                    ->description(fn (ApplicationInterview $record): string => $record->modeLabel()),
                Tables\Columns\TextColumn::make('application.applicant_name')
                    ->label('Applicant')
                    ->description(fn (ApplicationInterview $record): ?string => $record->application?->jobPost?->title),
            ]);
    }
}
