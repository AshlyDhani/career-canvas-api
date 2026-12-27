<?php

namespace App\Filament\Employer\Resources;

use App\Domains\Employer\Models\ApplicationInterview;
use App\Filament\Employer\Resources\InterviewResource\Pages;
use App\Filament\Employer\Support\Hiring;
use App\Filament\Support\Panels;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The interview diary: every interview booked with an applicant, upcoming
 * first. Interviews are booked from an applicant ("Schedule interview"); here
 * they are rescheduled and their outcome recorded.
 */
class InterviewResource extends Resource
{
    protected static ?string $model = ApplicationInterview::class;

    protected static ?string $navigationGroup = 'Hiring';

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Interviews';

    protected static ?string $modelLabel = 'interview';

    protected static ?string $slug = 'interviews';

    protected static ?int $navigationSort = 3;

    /** Only interviews for applications to this employer's own jobs. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forEmployer(Panels::employerProfileId());
    }

    public static function getNavigationBadge(): ?string
    {
        $upcoming = static::getEloquentQuery()
            ->where('outcome', 'scheduled')
            ->whereBetween('scheduled_at', [now(), now()->addDays(7)])
            ->count();

        return $upcoming > 0 ? (string) $upcoming : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'In the next 7 days';
    }

    public static function canCreate(): bool
    {
        return false; // booked from an applicant, so it always belongs to one
    }

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema(array_merge(Hiring::interviewForm(withInvite: false), [
            Forms\Components\Select::make('outcome')
                ->options(ApplicationInterview::OUTCOMES)
                ->required()
                ->selectablePlaceholder(false),
        ]));
    }

    public static function outcomeColor(?string $outcome): string
    {
        return match ($outcome) {
            'passed' => 'success',
            'failed', 'no_show' => 'danger',
            'cancelled' => 'gray',
            default => 'warning',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('application.jobPost'))
            ->defaultSort('scheduled_at', 'asc')
            ->emptyStateHeading('No interviews')
            ->emptyStateDescription('Open an applicant and choose "Schedule interview" to book one.')
            ->columns([
                Tables\Columns\TextColumn::make('scheduled_at')
                    ->label('When')
                    ->dateTime('D j M Y, H:i')
                    ->sortable()
                    ->description(fn (ApplicationInterview $record): string => $record->duration_minutes.' min'),
                Tables\Columns\TextColumn::make('application.applicant_name')
                    ->label('Applicant')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (ApplicationInterview $record): ?string => $record->application?->jobPost?->title)
                    ->url(fn (ApplicationInterview $record): ?string => $record->application
                        ? ApplicationResource::getUrl('view', ['record' => $record->application])
                        : null),
                Tables\Columns\TextColumn::make('mode')
                    ->label('How')
                    ->formatStateUsing(fn (ApplicationInterview $record): string => $record->modeLabel())
                    ->description(fn (ApplicationInterview $record): ?string => $record->location),
                Tables\Columns\TextColumn::make('outcome')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ApplicationInterview::OUTCOMES[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => self::outcomeColor($state)),
                Tables\Columns\TextColumn::make('notes')->limit(60)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('outcome')->options(ApplicationInterview::OUTCOMES),
                Tables\Filters\SelectFilter::make('mode')->label('How')->options(ApplicationInterview::MODES),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->modalHeading('Interview'),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInterviews::route('/'),
        ];
    }
}
