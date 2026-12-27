<?php

namespace App\Filament\Employer\Resources;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ApplicationInterview;
use App\Domains\Employer\Services\ApplicantSheet;
use App\Domains\Employer\Services\Recruitment;
use App\Filament\Employer\Resources\ApplicationResource\Pages;
use App\Filament\Employer\Support\Hiring;
use App\Filament\Employer\Support\SheetActions;
use App\Filament\Resources\ApplicationResource as AdminApplicationResource;
use App\Filament\Support\Admin;
use App\Filament\Support\Panels;
use App\Support\Spreadsheet;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The applicant pipeline: everyone who applied to one of the employer's jobs,
 * on the site or added and imported by the employer, from first look to hire.
 */
class ApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static ?string $navigationGroup = 'Hiring';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Applicants';

    protected static ?string $modelLabel = 'applicant';

    protected static ?string $pluralModelLabel = 'applicants';

    protected static ?string $slug = 'applicants';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'applicant_name';

    /** Only applications to this employer's own jobs. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forEmployer(Panels::employerProfileId());
    }

    public static function getNavigationBadge(): ?string
    {
        $new = static::getEloquentQuery()->where('status', ApplicationStatus::New->value)->count();

        return $new > 0 ? (string) $new : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'New applicants';
    }

    /** Someone who applied with their own account keeps their own details. */
    public static function canEdit(Model $record): bool
    {
        return $record instanceof Application && ! $record->isFromSite();
    }

    public static function form(Form $form): Form
    {
        return $form->schema(Hiring::applicantForm())->columns(1);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Applicant')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('applicant_name')->label('Name')->weight('medium')
                        ->state(fn (Application $record): string => $record->displayName()),
                    Infolists\Components\TextEntry::make('applicant_email')->label('Email')->copyable()->placeholder('None given')
                        ->url(fn (?string $state): ?string => $state ? 'mailto:'.$state : null),
                    Infolists\Components\TextEntry::make('applicant_phone')->label('Phone')->copyable()->placeholder('None given')
                        ->url(fn (?string $state): ?string => $state ? 'tel:'.preg_replace('/[^0-9+]/', '', $state) : null),
                    Infolists\Components\TextEntry::make('status')->label('Stage')->badge()
                        ->formatStateUsing(fn (ApplicationStatus $state): string => $state->label())
                        ->color(fn (ApplicationStatus $state): string => $state->color()),
                    Infolists\Components\TextEntry::make('rating')->placeholder('Not rated')
                        ->formatStateUsing(fn (?int $state): ?string => Hiring::stars($state))
                        ->color('warning'),
                    Infolists\Components\TextEntry::make('tags')->badge()->color('gray')->placeholder('No tags'),
                    Infolists\Components\TextEntry::make('jobPost.title')->label('Job'),
                    Infolists\Components\TextEntry::make('applied_at')->label('Applied')->dateTime('j M Y, H:i'),
                    Infolists\Components\TextEntry::make('source')->label('How they applied')
                        ->formatStateUsing(fn (?string $state): string => Application::SOURCES[$state] ?? Admin::label($state)),
                ]),

            Infolists\Components\Section::make('Cover letter')
                ->schema([
                    Infolists\Components\TextEntry::make('cover_letter')->hiddenLabel()->placeholder('No cover letter.')
                        ->formatStateUsing(fn (?string $state): string => nl2br(e((string) $state)))->html()->prose(),
                ]),

            Infolists\Components\Section::make('Screening answers')
                ->schema([
                    Infolists\Components\KeyValueEntry::make('answers_readable')
                        ->hiddenLabel()
                        ->keyLabel('Question')
                        ->valueLabel('Answer')
                        ->state(fn (Application $record): array => AdminApplicationResource::readableAnswers($record)),
                ])
                ->visible(fn (Application $record): bool => filled($record->answers)),

            Infolists\Components\Section::make('Profile')
                ->description('From the profile this person keeps on the site.')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('candidateProfile.headline')->label('Headline')->placeholder('Not set')->columnSpan(2),
                    Infolists\Components\TextEntry::make('candidateProfile.location')->label('Location')->placeholder('Not set'),
                    Infolists\Components\TextEntry::make('candidateProfile.years_experience')->label('Years of experience')->placeholder('Not set'),
                    Infolists\Components\TextEntry::make('candidateProfile.education')->label('Education')->placeholder('Not set'),
                    Infolists\Components\TextEntry::make('candidateProfile.availability')->label('Availability')->placeholder('Not set'),
                    Infolists\Components\TextEntry::make('candidateProfile.skills')->label('Skills')->badge()->color('gray')->placeholder('None listed')->columnSpanFull(),
                    Infolists\Components\TextEntry::make('candidateProfile.summary')->label('Summary')->placeholder('None written')->columnSpanFull(),
                ])
                ->visible(fn (Application $record): bool => $record->candidateProfile !== null),

            Infolists\Components\Section::make('Interviews')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('interviews')
                        ->hiddenLabel()
                        ->columns(4)
                        ->schema([
                            Infolists\Components\TextEntry::make('scheduled_at')->label('When')->dateTime('D j M Y, H:i'),
                            Infolists\Components\TextEntry::make('mode')->label('How')
                                ->formatStateUsing(fn (?string $state): string => ApplicationInterview::MODES[$state] ?? (string) $state),
                            Infolists\Components\TextEntry::make('location')->label('Where')->placeholder('Not set'),
                            Infolists\Components\TextEntry::make('outcome')->badge()
                                ->formatStateUsing(fn (?string $state): string => ApplicationInterview::OUTCOMES[$state] ?? (string) $state)
                                ->color(fn (?string $state): string => InterviewResource::outcomeColor($state)),
                            Infolists\Components\TextEntry::make('notes')->label('Private notes')->placeholder('None')->columnSpanFull(),
                        ]),
                ])
                ->visible(fn (Application $record): bool => $record->interviews->isNotEmpty()),

            Infolists\Components\Section::make('Notes')
                ->description('Private to your company.')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('notes')
                        ->hiddenLabel()
                        ->schema([
                            Infolists\Components\TextEntry::make('body')->hiddenLabel()
                                ->formatStateUsing(fn (?string $state): string => nl2br(e((string) $state)))->html(),
                            Infolists\Components\TextEntry::make('created_at')->hiddenLabel()->color('gray')
                                ->formatStateUsing(fn ($state, $record): string => trim(($record->author?->name ?? '').' · '.$state?->format('j M Y, H:i'), ' ·')),
                        ]),
                ])
                ->visible(fn (Application $record): bool => $record->notes->isNotEmpty()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('jobPost')->withCount('notes'))
            ->defaultSort('applied_at', 'desc')
            ->recordUrl(fn (Application $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No applicants here yet')
            ->emptyStateDescription('People who apply to your live jobs show up here. You can also add applicants by hand or import them from Excel.')
            ->columns([
                Tables\Columns\TextColumn::make('applicant_name')
                    ->label('Applicant')
                    ->searchable(['applicant_name', 'applicant_email', 'applicant_phone'])
                    ->sortable()
                    ->weight('medium')
                    ->state(fn (Application $record): string => $record->displayName())
                    ->description(fn (Application $record): ?string => $record->applicant_email ?: $record->applicant_phone),
                Tables\Columns\TextColumn::make('jobPost.title')->label('Job')->limit(40),
                Tables\Columns\TextColumn::make('status')
                    ->label('Stage')
                    ->badge()
                    ->formatStateUsing(fn (ApplicationStatus $state): string => $state->label())
                    ->color(fn (ApplicationStatus $state): string => $state->color())
                    ->sortable(),
                Tables\Columns\TextColumn::make('rating')
                    ->formatStateUsing(fn (?int $state): ?string => Hiring::stars($state))
                    ->color('warning')
                    ->placeholder('Not rated')
                    ->sortable(),
                Tables\Columns\TextColumn::make('tags')->badge()->color('gray')->limitList(3)->toggleable(),
                Tables\Columns\TextColumn::make('applied_at')->label('Applied')->since()->sortable()
                    ->tooltip(fn (Application $record): ?string => $record->applied_at?->format('j M Y, H:i')),
                Tables\Columns\TextColumn::make('notes_count')->label('Notes')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('source')
                    ->formatStateUsing(fn (?string $state): string => Application::SOURCES[$state] ?? Admin::label($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('applicant_phone')->label('Phone')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('job_post_id')->label('Job')->options(fn (): array => Hiring::jobOptions())->searchable(),
                Tables\Filters\SelectFilter::make('status')->label('Stage')->options(ApplicationStatus::options())->multiple(),
                Tables\Filters\SelectFilter::make('rating')
                    ->label('Rated at least')
                    ->options([5 => '5 stars', 4 => '4 stars', 3 => '3 stars', 2 => '2 stars'])
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, $min) => $q->where('rating', '>=', (int) $min))),
                Tables\Filters\SelectFilter::make('source')->label('How they applied')->options(Application::SOURCES),
                Admin::dateFilter('applied_at', 'Applied'),
            ])
            ->actions([
                Tables\Actions\Action::make('shortlist')
                    ->label('Shortlist')
                    ->icon('heroicon-o-star')
                    ->color('warning')
                    ->iconButton()
                    ->tooltip('Shortlist')
                    ->visible(fn (Application $record): bool => in_array($record->status, [ApplicationStatus::New, ApplicationStatus::Reviewed], true))
                    ->action(function (Application $record): void {
                        app(Recruitment::class)->move($record, ApplicationStatus::Shortlisted);
                        Notification::make()->title($record->displayName().' shortlisted')->success()->send();
                    }),
                Tables\Actions\Action::make('move')
                    ->label('Move stage')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Move stage')
                    ->modalHeading(fn (Application $record): string => 'Move '.$record->displayName())
                    ->modalWidth('md')
                    ->form(fn (Application $record): array => Hiring::stageForm($record->status))
                    ->action(function (Application $record, array $data): void {
                        app(Recruitment::class)->move($record, ApplicationStatus::from($data['status']), (bool) ($data['notify'] ?? false));
                        Notification::make()->title('Moved to '.$record->status->label())->success()->send();
                    }),
                Tables\Actions\ViewAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('interview')
                        ->label('Schedule interview')
                        ->icon('heroicon-o-calendar-days')
                        ->form(Hiring::interviewForm())
                        ->action(function (Application $record, array $data): void {
                            app(Recruitment::class)->scheduleInterview($record, auth()->user(), $data, (bool) ($data['notify'] ?? false), $data['message'] ?? null);
                            Notification::make()->title('Interview scheduled')->success()->send();
                        }),
                    Tables\Actions\Action::make('note')
                        ->label('Add note')
                        ->icon('heroicon-o-pencil-square')
                        ->form(Hiring::noteForm())
                        ->action(function (Application $record, array $data): void {
                            app(Recruitment::class)->note($record, auth()->user(), $data['body']);
                            Notification::make()->title('Note added')->success()->send();
                        }),
                    Tables\Actions\Action::make('cv')
                        ->label('Download CV')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->action(function (Application $record) {
                            $download = Hiring::cv($record);

                            if ($download === null) {
                                Notification::make()->title('No CV on file for this applicant')->warning()->send();
                            }

                            return $download;
                        }),
                    Tables\Actions\EditAction::make()->label('Edit details')->iconButton(false),
                    Tables\Actions\DeleteAction::make()->iconButton(false),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('move')
                        ->label('Move stage')
                        ->icon('heroicon-o-arrows-right-left')
                        ->form(Hiring::stageForm())
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data): void {
                            $to = ApplicationStatus::from($data['status']);
                            $moved = $records->filter(fn (Application $application) => app(Recruitment::class)->move($application, $to, (bool) ($data['notify'] ?? false)))->count();
                            Notification::make()->title($moved.' moved to '.$to->label())->success()->send();
                        }),
                    Tables\Actions\BulkAction::make('export')
                        ->label('Export selected')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->form([SheetActions::format()])
                        ->action(fn (Collection $records, array $data) => Spreadsheet::download(
                            'applicants',
                            ApplicantSheet::HEADINGS,
                            app(ApplicantSheet::class)->rows(static::getEloquentQuery()->whereKey($records->modelKeys())->latest('applied_at')),
                            $data['format'],
                        )),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApplications::route('/'),
            'view' => Pages\ViewApplication::route('/{record}'),
        ];
    }
}
