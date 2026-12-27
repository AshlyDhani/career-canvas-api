<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ApplicationInterview;
use App\Domains\Jobs\Models\Job;
use App\Filament\Candidate\Resources\MyApplicationResource\Pages;
use App\Filament\Resources\ApplicationResource as AdminApplicationResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The applications a job seeker sent to employers on the site, and where each
 * one stands. Read only, apart from withdrawing. The employer's private side
 * (notes, rating, tags) is never shown here.
 */
class MyApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static ?string $navigationGroup = 'Job search';

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'My applications';

    protected static ?string $modelLabel = 'application';

    protected static ?string $slug = 'applications';

    protected static ?int $navigationSort = 1;

    /** Only the signed-in person's own applications. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('candidate_user_id', auth()->id() ?? 0);
    }

    public static function canCreate(): bool
    {
        return false; // applying happens on the job's page
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** What a stage means to the person who applied. */
    public static function stageLabel(ApplicationStatus $status): string
    {
        return match ($status) {
            ApplicationStatus::New => 'Sent',
            ApplicationStatus::Reviewed => 'Being reviewed',
            ApplicationStatus::Shortlisted => 'Shortlisted',
            ApplicationStatus::Interview => 'Interview',
            ApplicationStatus::Offer => 'Offer',
            ApplicationStatus::Hired => 'Hired',
            ApplicationStatus::Rejected => 'Not selected',
            ApplicationStatus::Withdrawn => 'Withdrawn',
        };
    }

    /** The public page of the job applied for, while it is still on the site. */
    public static function jobUrl(Application $application): ?string
    {
        $slug = Job::where('job_post_id', $application->job_post_id)->value('slug');

        return $slug ? route('jobs.show', $slug) : null;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Application')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('jobPost.title')->label('Job')->weight('medium')->columnSpan(2)
                        ->url(fn (Application $record): ?string => self::jobUrl($record), shouldOpenInNewTab: true),
                    Infolists\Components\TextEntry::make('status')->label('Where it stands')->badge()
                        ->formatStateUsing(fn (ApplicationStatus $state): string => self::stageLabel($state))
                        ->color(fn (ApplicationStatus $state): string => $state->color()),
                    Infolists\Components\TextEntry::make('jobPost.employerProfile.company_name')->label('Employer'),
                    Infolists\Components\TextEntry::make('jobPost.location')->label('Location')->placeholder('Not given'),
                    Infolists\Components\TextEntry::make('applied_at')->label('Applied')->dateTime('j M Y, H:i'),
                ]),

            Infolists\Components\Section::make('Your interviews')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('interviews')
                        ->hiddenLabel()
                        ->state(fn (Application $record) => $record->interviews->where('outcome', '!=', 'cancelled')->values())
                        ->columns(3)
                        ->schema([
                            Infolists\Components\TextEntry::make('scheduled_at')->label('When')->dateTime('l j F Y, H:i'),
                            Infolists\Components\TextEntry::make('mode')->label('How')
                                ->formatStateUsing(fn (?string $state): string => ApplicationInterview::MODES[$state] ?? (string) $state),
                            Infolists\Components\TextEntry::make('location')->label('Where')->placeholder('The employer will confirm'),
                        ]),
                ])
                ->visible(fn (Application $record): bool => $record->interviews->where('outcome', '!=', 'cancelled')->isNotEmpty()),

            Infolists\Components\Section::make('Your cover letter')
                ->schema([
                    Infolists\Components\TextEntry::make('cover_letter')->hiddenLabel()->placeholder('You did not add a cover letter.')
                        ->formatStateUsing(fn (?string $state): string => nl2br(e((string) $state)))->html()->prose(),
                ]),

            Infolists\Components\Section::make('Your answers')
                ->schema([
                    Infolists\Components\KeyValueEntry::make('answers_readable')
                        ->hiddenLabel()
                        ->keyLabel('Question')
                        ->valueLabel('Answer')
                        ->state(fn (Application $record): array => AdminApplicationResource::readableAnswers($record)),
                ])
                ->visible(fn (Application $record): bool => filled($record->answers)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['jobPost.employerProfile', 'interviews']))
            ->defaultSort('applied_at', 'desc')
            ->emptyStateHeading('No applications yet')
            ->emptyStateDescription('When you apply to a job on the site, it shows here with its progress.')
            ->emptyStateIcon('heroicon-o-paper-airplane')
            ->columns([
                Tables\Columns\TextColumn::make('jobPost.title')
                    ->label('Job')
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->placeholder('Job removed')
                    ->description(fn (Application $record): ?string => $record->jobPost?->employerProfile?->company_name),
                Tables\Columns\TextColumn::make('status')
                    ->label('Where it stands')
                    ->badge()
                    ->formatStateUsing(fn (ApplicationStatus $state): string => self::stageLabel($state))
                    ->color(fn (ApplicationStatus $state): string => $state->color()),
                Tables\Columns\TextColumn::make('next_interview')
                    ->label('Next interview')
                    ->state(fn (Application $record): ?string => $record->interviews
                        ->first(fn (ApplicationInterview $interview) => $interview->outcome === 'scheduled' && $interview->scheduled_at->isFuture())
                        ?->scheduled_at->format('D j M, H:i'))
                    ->placeholder('None'),
                Tables\Columns\TextColumn::make('applied_at')->label('Applied')->date('j M Y')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Where it stands')
                    ->options(collect(ApplicationStatus::cases())->mapWithKeys(fn (ApplicationStatus $s) => [$s->value => self::stageLabel($s)])->all()),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('withdraw')
                    ->label('Withdraw')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip('Withdraw')
                    ->requiresConfirmation()
                    ->modalHeading('Withdraw this application')
                    ->modalDescription('The employer sees that you are no longer interested. This cannot be undone.')
                    ->visible(fn (Application $record): bool => $record->status->isOpen())
                    ->action(function (Application $record): void {
                        $record->update(['status' => ApplicationStatus::Withdrawn->value]);
                        Notification::make()->title('Application withdrawn')->success()->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMyApplications::route('/'),
            'view' => Pages\ViewMyApplication::route('/{record}'),
        ];
    }
}
