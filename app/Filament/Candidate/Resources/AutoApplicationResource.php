<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Mail\JobApplicationMail;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Filament\Candidate\Resources\AutoApplicationResource\Pages;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The applications auto apply has written for a job seeker: the ones waiting
 * for their Send, the ones sent, the adverts it read and left alone, and the
 * ones the person set aside as not interested. A row is not deleted from
 * here: it is also the record that keeps the same advert from being answered
 * twice.
 */
class AutoApplicationResource extends Resource
{
    protected static ?string $model = AutoApplication::class;

    protected static ?string $navigationGroup = 'Job search';

    protected static ?string $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $navigationLabel = 'Auto applications';

    protected static ?string $modelLabel = 'application';

    protected static ?string $slug = 'auto-applications';

    protected static ?int $navigationSort = 6;

    public static function canAccess(): bool
    {
        return (bool) config('auto_apply.enabled');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id() ?? 0);
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = AutoApplication::query()->where('user_id', auth()->id() ?? 0)->where('status', ApplicationState::Review->value)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        $waiting = fn (AutoApplication $record): bool => $record->isWaiting();

        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Nothing written yet')
            ->emptyStateDescription('Applications appear here as soon as auto apply finds a job for you.')
            ->emptyStateIcon('heroicon-o-inbox-stack')
            ->columns([
                Tables\Columns\TextColumn::make('job_title')
                    ->label('Job')
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (AutoApplication $record): ?string => $record->company_name),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ApplicationState $state): string => $state->label())
                    ->color(fn (ApplicationState $state): string => $state->color()),
                Tables\Columns\TextColumn::make('to_email')->label('To')->placeholder('None')->toggleable(),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('sent_at')->label('Sent')->dateTime('j M Y, H:i')->placeholder('Not sent')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(collect(ApplicationState::cases())->mapWithKeys(fn (ApplicationState $state) => [$state->value => $state->label()])->all()),
            ])
            ->actions([
                Tables\Actions\Action::make('send')
                    ->label('Send')
                    ->icon('heroicon-o-paper-airplane')
                    ->button()
                    ->visible($waiting)
                    ->requiresConfirmation()
                    ->modalHeading('Send this application?')
                    ->modalDescription(fn (AutoApplication $record): string => "It is emailed to {$record->to_email} from your name, with a copy to you.")
                    ->modalSubmitActionLabel('Send it')
                    ->action(function (AutoApplication $record): void {
                        try {
                            app(AutoApply::class)->send($record);
                            Notification::make()->title('Sent. A copy is on its way to you.')->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title('Not sent')->body($e->getMessage())->danger()->persistent()->send();
                        }
                    }),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('read')
                        ->label('Read it')
                        ->icon('heroicon-o-eye')
                        ->modalHeading(fn (AutoApplication $record): string => $record->job_title)
                        ->modalContent(fn (AutoApplication $record) => view('filament.candidate.auto-application', ['application' => $record]))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Close'),
                    self::download('cover_path', 'Cover letter (PDF)', 'Cover Letter'),
                    self::download('cv_path', 'CV (PDF)', 'CV'),
                    Tables\Actions\Action::make('edit_email')
                        ->label('Edit the email')
                        ->icon('heroicon-o-pencil-square')
                        ->visible($waiting)
                        ->modalWidth('2xl')
                        ->fillForm(fn (AutoApplication $record): array => $record->only(['to_email', 'subject', 'body']))
                        ->form([
                            Forms\Components\TextInput::make('to_email')->label('To')->email()->required()->maxLength(190),
                            Forms\Components\TextInput::make('subject')->required()->maxLength(300),
                            Forms\Components\Textarea::make('body')->label('Message')->rows(10)->required()->maxLength(5000),
                        ])
                        ->action(function (AutoApplication $record, array $data): void {
                            $record->update(['to_email' => strtolower(trim($data['to_email'])), 'subject' => $data['subject'], 'body' => $data['body']]);
                            Notification::make()->title('Email updated')->success()->send();
                        }),
                    Tables\Actions\Action::make('again')
                        ->label(fn (AutoApplication $record): string => $record->status === ApplicationState::NotRelevant ? 'Apply anyway' : 'Write it again')
                        ->icon('heroicon-o-arrow-path')
                        ->visible(fn (AutoApplication $record): bool => $record->job_listing_id !== null
                            && in_array($record->status, [ApplicationState::Review, ApplicationState::Failed, ApplicationState::NotRelevant, ApplicationState::Skipped], true))
                        ->modalDescription('It is written again within the next quarter of an hour, and waits here for you to send.')
                        ->form([
                            Forms\Components\Textarea::make('note')
                                ->label('Anything to do differently?')
                                ->rows(3)
                                ->maxLength(1000)
                                ->placeholder('Shorter. Say more about my networking experience.'),
                        ])
                        ->action(function (AutoApplication $record, array $data): void {
                            $note = trim((string) ($data['note'] ?? ''));

                            if ($record->status === ApplicationState::NotRelevant) {
                                $note = trim('I want to apply for this job regardless of fit. '.$note);
                            }

                            app(AutoApply::class)->queue($record, $note);
                            Notification::make()->title('It will be written again shortly')->success()->send();
                        }),
                    Tables\Actions\Action::make('skip')
                        ->label('Do not send')
                        ->icon('heroicon-o-x-mark')
                        ->color('gray')
                        ->visible($waiting)
                        ->requiresConfirmation()
                        ->action(fn (AutoApplication $record) => app(AutoApply::class)->skip($record)),
                ]),
            ])
            ->bulkActions([]);
    }

    private static function download(string $column, string $label, string $name): Tables\Actions\Action
    {
        return Tables\Actions\Action::make("download_{$column}")
            ->label($label)
            ->icon('heroicon-o-arrow-down-tray')
            ->visible(fn (AutoApplication $record): bool => $record->hasDocuments())
            ->action(fn (AutoApplication $record) => Storage::disk(AutoApplyProfile::DISK)
                ->download($record->{$column}, JobApplicationMail::fileName("{$name} - {$record->job_title}").'.pdf'));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAutoApplications::route('/'),
        ];
    }
}
