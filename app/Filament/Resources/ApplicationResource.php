<?php

namespace App\Filament\Resources;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Filament\Resources\ApplicationResource\Pages;
use App\Filament\Support\Admin;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Applications candidates sent to employer job posts. What a candidate wrote is
 * theirs and the decision is the employer's, so this is read only: an admin can
 * look at an application or remove it (spam, a request to be forgotten).
 */
class ApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static ?string $navigationGroup = 'Candidates';

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Application')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('jobPost.title')->label('Job')->columnSpan(2),
                    Infolists\Components\TextEntry::make('status')
                        ->badge()
                        ->formatStateUsing(fn ($state) => Admin::label($state))
                        ->color(fn ($state) => Admin::statusColor($state)),
                    Infolists\Components\TextEntry::make('jobPost.employerProfile.company_name')->label('Employer'),
                    // Kept on the application itself, so people an employer added
                    // or imported (who have no account) show up too.
                    Infolists\Components\TextEntry::make('applicant_name')->label('Candidate')->placeholder('No name'),
                    Infolists\Components\TextEntry::make('applicant_email')->label('Email')->copyable()->placeholder('None'),
                    Infolists\Components\TextEntry::make('applied_at')->dateTime('j M Y H:i'),
                ]),
            Infolists\Components\Section::make('Cover letter')
                ->schema([
                    Infolists\Components\TextEntry::make('cover_letter')->hiddenLabel()->placeholder('No cover letter.')->prose(),
                ]),
            Infolists\Components\Section::make('Screening answers')
                ->schema([
                    Infolists\Components\KeyValueEntry::make('answers_readable')
                        ->hiddenLabel()
                        ->keyLabel('Question')
                        ->valueLabel('Answer')
                        ->state(fn (Application $record): array => self::readableAnswers($record)),
                ])
                ->visible(fn (Application $record): bool => filled($record->answers)),
        ]);
    }

    /**
     * Answers are stored by question id. Show the question text instead.
     *
     * @return array<string, string>
     */
    public static function readableAnswers(Application $application): array
    {
        $questions = $application->jobPost?->screeningQuestions()->pluck('question', 'id') ?? collect();
        $out = [];

        foreach ((array) $application->answers as $questionId => $answer) {
            $label = (string) ($questions[$questionId] ?? 'Question '.$questionId);
            $out[$label] = match (true) {
                is_bool($answer) => $answer ? 'Yes' : 'No',
                is_array($answer) => implode(', ', array_map('strval', $answer)),
                default => (string) $answer,
            };
        }

        return $out;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['jobPost.employerProfile', 'candidate']))
            ->defaultSort('applied_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('applicant_name')
                    ->label('Candidate')
                    ->searchable()
                    ->weight('medium')
                    ->placeholder('No name')
                    ->description(fn (Application $record): ?string => $record->applicant_email),
                Tables\Columns\TextColumn::make('jobPost.title')
                    ->label('Job')
                    ->searchable()
                    ->limit(50)
                    ->description(fn (Application $record): ?string => $record->jobPost?->employerProfile?->company_name),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('applied_at')->label('Applied')->since()->sortable()
                    ->tooltip(fn (Application $record): ?string => $record->applied_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('applicant_email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('source')
                    ->formatStateUsing(fn (?string $state): string => Application::SOURCES[$state] ?? (string) $state)
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Admin::enum(ApplicationStatus::class)),
                Tables\Filters\SelectFilter::make('job')->relationship('jobPost', 'title')->searchable()->preload(),
                Admin::dateFilter('applied_at', 'Applied'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApplications::route('/'),
        ];
    }
}
