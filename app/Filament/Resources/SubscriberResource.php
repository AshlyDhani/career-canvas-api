<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Services\JobAlertSender;
use App\Domains\Shared\Services\WhatsAppSender;
use App\Domains\Shared\Support\AlertOutcome;
use App\Filament\Resources\SubscriberResource\Pages;
use App\Filament\Resources\SubscriberResource\RelationManagers\DeliveriesRelationManager;
use App\Filament\Resources\SubscriberResource\Widgets\SubscriberStats;
use App\Filament\Support\Admin;
use App\Filament\Support\EmailPreview;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The job-alert list: people who asked for alerts by email or WhatsApp
 * without an account. Here an admin adds, imports, edits, pauses and removes
 * them, looks at the newsletter a subscriber would get, and sends it by hand.
 * The manage/unsubscribe token is a credential and is never shown.
 */
class SubscriberResource extends Resource
{
    protected static ?string $model = Subscriber::class;

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationIcon = 'heroicon-o-envelope';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'contact';

    private const CHANNELS = ['email' => 'Email', 'whatsapp' => 'WhatsApp'];

    private const LISTS = ['jobs' => 'Job alerts', 'cv_builder' => 'CV builder waitlist'];

    private const FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly'];

    private const SOURCES = ['site' => 'Website form', 'admin' => 'Added by an admin', 'import' => 'Imported list'];

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Subscriber')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('channel')
                        ->options(self::CHANNELS)
                        ->default(Subscriber::EMAIL)
                        ->required()
                        ->live()
                        ->selectablePlaceholder(false),
                    Forms\Components\TextInput::make('contact')
                        ->label(fn (Forms\Get $get): string => $get('channel') === Subscriber::WHATSAPP ? 'WhatsApp number' : 'Email address')
                        ->placeholder(fn (Forms\Get $get): string => $get('channel') === Subscriber::WHATSAPP ? '+263771234567' : 'name@example.com')
                        ->helperText(fn (Forms\Get $get): ?string => $get('channel') === Subscriber::WHATSAPP ? 'A local number such as 0771234567 is saved as +263771234567.' : null)
                        ->required()
                        ->maxLength(255)
                        ->dehydrateStateUsing(fn (?string $state, Forms\Get $get): string => Subscriber::normalizeContact((string) $get('channel'), (string) $state))
                        ->rules([
                            fn (Forms\Get $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                $channel = (string) $get('channel');
                                $value = Subscriber::normalizeContact($channel, (string) $value);

                                if (! Subscriber::validContact($channel, $value)) {
                                    $fail($channel === Subscriber::WHATSAPP
                                        ? 'Enter the number in international format, for example +263771234567.'
                                        : 'Enter a valid email address.');

                                    return;
                                }

                                $taken = Subscriber::query()
                                    ->where('channel', $channel)
                                    ->where('contact', $value)
                                    ->where('topic', $get('topic') ?: Subscriber::TOPIC_JOBS)
                                    ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                                    ->exists();

                                if ($taken) {
                                    $fail('This contact is already subscribed to that list.');
                                }
                            },
                        ]),
                    Forms\Components\Select::make('topic')
                        ->label('List')
                        ->options(self::LISTS)
                        ->default(Subscriber::TOPIC_JOBS)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\Select::make('frequency')
                        ->options(self::FREQUENCIES)
                        ->default(Subscriber::WEEKLY)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\Toggle::make('is_active')
                        ->label('Active')
                        ->default(true)
                        ->helperText('Off means unsubscribed: nothing is sent.'),
                    Forms\Components\Placeholder::make('history')
                        ->label('On the list since')
                        ->visibleOn('edit')
                        ->content(fn (?Subscriber $record): string => $record === null ? '' : implode('. ', array_filter([
                            $record->created_at?->format('j M Y').' ('.(self::SOURCES[$record->source] ?? 'Website form').')',
                            $record->last_sent_at ? 'Last sent '.$record->last_sent_at->diffForHumans() : 'Nothing sent yet',
                            $record->unsubscribed_at ? 'Unsubscribed '.$record->unsubscribed_at->format('j M Y') : null,
                        ])).'.'),
                ]),

            Forms\Components\Section::make('What they want to hear about')
                ->columns(3)
                ->description('Leave a box empty for "everything". These are the same choices the subscriber makes on their own alert page.')
                ->schema([
                    Forms\Components\Select::make('hubs')->label('Job types')->multiple()->options(Admin::hubs()),
                    Forms\Components\Select::make('categories')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => self::categories()),
                    Forms\Components\Select::make('locations')
                        ->label('Cities')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'slug')->all()),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('contact')->searchable()->weight('medium')->copyable(),
                Tables\Columns\TextColumn::make('channel')
                    ->formatStateUsing(fn ($state) => self::CHANNELS[$state] ?? Admin::label($state))
                    ->badge()
                    ->icon(fn ($state): string => $state === Subscriber::WHATSAPP ? 'heroicon-m-chat-bubble-left-ellipsis' : 'heroicon-m-envelope')
                    ->color(fn ($state): string => $state === Subscriber::WHATSAPP ? 'success' : 'info'),
                Tables\Columns\TextColumn::make('wants')
                    ->label('Wants')
                    ->state(fn (Subscriber $record): string => self::wants($record))
                    ->wrap()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('frequency')->formatStateUsing(fn ($state) => Admin::label($state))->sortable(),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean()->sortable(),
                Tables\Columns\TextColumn::make('last_sent_at')->label('Last sent')->since()->placeholder('Never')->sortable()
                    ->tooltip(fn (Subscriber $record): ?string => $record->last_sent_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('created_at')->label('Subscribed')->since()->sortable()
                    ->tooltip(fn (Subscriber $record): ?string => $record->created_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('topic')->label('List')->formatStateUsing(fn ($state) => self::LISTS[$state] ?? Admin::label($state))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('source')->label('Added by')->formatStateUsing(fn ($state) => self::SOURCES[$state] ?? Admin::label($state))->placeholder('Website form')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('unsubscribed_at')->label('Unsubscribed')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('channel')->options(self::CHANNELS),
                Tables\Filters\SelectFilter::make('topic')->label('List')->options(self::LISTS),
                Tables\Filters\SelectFilter::make('frequency')->options(self::FREQUENCIES),
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
                Tables\Filters\SelectFilter::make('hub')
                    ->label('Job type')
                    ->options(Admin::hubs())
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, $slug) => $q->whereJsonContains('hubs', $slug))),
                Tables\Filters\SelectFilter::make('category')
                    ->options(fn (): array => self::categories())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, $slug) => $q->whereJsonContains('categories', $slug))),
                Tables\Filters\TernaryFilter::make('sent')
                    ->label('Has been sent an alert')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('last_sent_at'),
                        false: fn (Builder $query) => $query->whereNull('last_sent_at'),
                    ),
                Admin::dateFilter('created_at', 'Subscribed'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('preview')
                        ->label('Preview their email')
                        ->icon('heroicon-o-eye')
                        ->visible(fn (Subscriber $record): bool => $record->channel === Subscriber::EMAIL && $record->topic === Subscriber::TOPIC_JOBS)
                        ->modalHeading(fn (Subscriber $record): string => 'Newsletter for '.$record->contact)
                        ->modalContent(function (Subscriber $record) {
                            $sender = app(JobAlertSender::class);

                            return EmailPreview::content(
                                $sender->preview($sender->sample($record, $record->contact)),
                                'A preview with the jobs that match this subscriber: nothing is sent. The links to change or stop the alert are switched off here.',
                            );
                        })
                        ->modalWidth('3xl')
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Close'),
                    Tables\Actions\Action::make('send_now')
                        ->label('Send their alert now')
                        ->icon('heroicon-o-paper-airplane')
                        ->visible(fn (Subscriber $record): bool => self::canSendTo($record))
                        ->requiresConfirmation()
                        ->modalHeading(fn (Subscriber $record): string => 'Send the alert to '.$record->contact.' now?')
                        ->modalDescription('They get the jobs published since their last alert that match their choices. If nothing new matches, nothing is sent.')
                        ->action(function (Subscriber $record): void {
                            $outcome = app(JobAlertSender::class)->send($record);
                            app(AdminAudit::class)->record(auth()->user(), 'send_subscriber_alert', $record, metadata: ['outcome' => $outcome->status]);

                            match ($outcome->status) {
                                AlertOutcome::SENT => Notification::make()->title('Alert sent')->body($outcome->total === 1 ? '1 new job.' : number_format($outcome->total).' new jobs matched; the newest '.$outcome->jobs->count().' are in the message.')->success()->send(),
                                AlertOutcome::NO_MATCH => Notification::make()->title('Nothing new to send')->body('No job published since their last alert matches their choices.')->warning()->send(),
                                AlertOutcome::WAITING => Notification::make()->title('WhatsApp is not connected')->body('The number stays on the list until WhatsApp sending is set up.')->warning()->send(),
                                default => Notification::make()->title('The message was not sent')->body((string) $outcome->error)->danger()->persistent()->send(),
                            };
                        }),
                    Tables\Actions\Action::make('pause')
                        ->label('Stop sending')
                        ->icon('heroicon-o-pause-circle')
                        ->visible(fn (Subscriber $record): bool => $record->is_active)
                        ->requiresConfirmation()
                        ->modalDescription('The contact stays on the list, marked as unsubscribed, and gets nothing more.')
                        ->action(function (Subscriber $record): void {
                            self::setActive(new Collection([$record]), false);
                            Notification::make()->title('Unsubscribed')->success()->send();
                        }),
                    Tables\Actions\Action::make('resume')
                        ->label('Start sending again')
                        ->icon('heroicon-o-play-circle')
                        ->visible(fn (Subscriber $record): bool => ! $record->is_active)
                        ->requiresConfirmation()
                        ->modalDescription('Only do this for someone who asked to be put back on the list.')
                        ->action(function (Subscriber $record): void {
                            self::setActive(new Collection([$record]), true);
                            Notification::make()->title('Back on the list')->success()->send();
                        }),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('pause')
                        ->label('Stop sending')
                        ->icon('heroicon-o-pause-circle')
                        ->requiresConfirmation()
                        ->modalDescription('The selected contacts stay on the list, marked as unsubscribed, and get nothing more.')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $changed = self::setActive($records, false);
                            Notification::make()->title($changed.' unsubscribed')->success()->send();
                        }),
                    Tables\Actions\BulkAction::make('resume')
                        ->label('Start sending again')
                        ->icon('heroicon-o-play-circle')
                        ->requiresConfirmation()
                        ->modalDescription('Only do this for people who asked to be put back on the list.')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $changed = self::setActive($records, true);
                            Notification::make()->title($changed.' back on the list')->success()->send();
                        }),
                    Tables\Actions\BulkAction::make('frequency')
                        ->label('Change how often')
                        ->icon('heroicon-o-clock')
                        ->form([
                            Forms\Components\Radio::make('frequency')
                                ->label('Send the selected subscribers their alerts')
                                ->options(['daily' => 'Daily, when something new matches', 'weekly' => 'Once a week'])
                                ->required(),
                        ])
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data): void {
                            Subscriber::query()->whereKey($records->modelKeys())->update(['frequency' => $data['frequency']]);
                            app(AdminAudit::class)->record(auth()->user(), 'bulk_subscriber_frequency', metadata: ['count' => $records->count(), 'frequency' => $data['frequency']]);
                            Notification::make()->title($records->count().' updated')->success()->send();
                        }),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [DeliveriesRelationManager::class];
    }

    public static function getWidgets(): array
    {
        return [SubscriberStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscribers::route('/'),
            'create' => Pages\CreateSubscriber::route('/create'),
            'edit' => Pages\EditSubscriber::route('/{record}/edit'),
        ];
    }

    /** @return array<string, string> slug => name of the fixed job categories */
    public static function categories(): array
    {
        return collect(CategoryTaxonomy::all())->pluck('name', 'slug')->all();
    }

    /** Whether "Send their alert now" makes sense for this subscriber. */
    private static function canSendTo(Subscriber $record): bool
    {
        if (! $record->is_active || $record->topic !== Subscriber::TOPIC_JOBS) {
            return false;
        }

        return $record->channel === Subscriber::EMAIL || app(WhatsAppSender::class)->configured();
    }

    /**
     * Switch subscribers on or off, keeping the time they left. Returns how
     * many actually changed.
     *
     * @param  Collection<int, Subscriber>  $records
     */
    private static function setActive(Collection $records, bool $active): int
    {
        $changed = Subscriber::query()
            ->whereKey($records->modelKeys())
            ->where('is_active', ! $active)
            ->update(['is_active' => $active, 'unsubscribed_at' => $active ? null : now()]);

        if ($changed > 0) {
            app(AdminAudit::class)->record(
                auth()->user(),
                $active ? 'resume_subscribers' : 'pause_subscribers',
                $records->count() === 1 ? $records->first() : null,
                metadata: ['count' => $changed],
            );
        }

        return $changed;
    }

    /** A subscriber's choices on one line: "Technology, Mining · Harare", or "Everything". */
    private static function wants(Subscriber $record): string
    {
        $hubs = $record->hubs ?? ($record->hub ? [$record->hub] : []);
        $names = self::categories();

        $parts = array_filter([
            self::few(array_map(fn (string $slug) => $names[$slug] ?? $slug, $record->categories ?? [])),
            self::few(array_map(fn (string $slug) => Admin::label($slug), $record->locations ?? [])),
            self::few(array_map(fn (string $slug) => Admin::hubs()[$slug] ?? $slug, $hubs)),
        ]);

        return $parts === [] ? 'Everything' : implode(' · ', $parts);
    }

    /** @param  list<string>  $items */
    private static function few(array $items): ?string
    {
        if ($items === []) {
            return null;
        }

        return implode(', ', array_slice($items, 0, 2)).(count($items) > 2 ? ' +'.(count($items) - 2) : '');
    }
}
