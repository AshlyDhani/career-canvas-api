<?php

namespace App\Filament\Widgets;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\JobPost;
use App\Filament\Resources\JobPostResource;
use App\Filament\Support\Admin;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The review queue on the dashboard: pending employer posts, oldest first. */
class AwaitingReview extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Awaiting review';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                JobPost::query()
                    ->with('employerProfile')
                    ->where('status', JobPostStatus::Pending->value)
            )
            ->defaultSort('created_at', 'asc')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Nothing to review')
            ->emptyStateDescription('New employer job posts will show here for approval.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->limit(60)
                    ->weight('medium')
                    ->description(fn (JobPost $record): string => $record->employerProfile?->company_name ?? 'No employer'),
                Admin::hubColumn(),
                Tables\Columns\TextColumn::make('category')->placeholder('Auto'),
                Tables\Columns\TextColumn::make('employerProfile.verification_status')
                    ->label('Employer')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Admin::label($state))
                    ->color(fn ($state) => Admin::statusColor($state)),
                Tables\Columns\TextColumn::make('created_at')->label('Submitted')->since()->sortable(),
            ])
            ->actions([
                JobPostResource::approveAction(),
                JobPostResource::rejectAction(),
                Tables\Actions\Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->url(fn (JobPost $record): string => JobPostResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
