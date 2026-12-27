<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Aggregation\Enums\SourceAdapter;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\SourceReport;
use App\Filament\Resources\SourceResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The job boards and careers sites jobs are collected from: the link each one
 * is read from, how many of its jobs are on the site, and whether it is
 * working (SourceReport), with the reason in plain words when it is not.
 */
class SourceResource extends Resource
{
    protected static ?string $model = Source::class;

    protected static ?string $navigationGroup = 'Job sources';

    protected static ?string $navigationIcon = 'heroicon-o-rss';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    /** The number of failing sources, on the menu item, so it is seen without opening the page. */
    public static function getNavigationBadge(): ?string
    {
        $badge = app(SourceReport::class)->badge();

        return match (true) {
            $badge['failing'] > 0 => (string) $badge['failing'],
            $badge['stalled'] => '!',
            default => null,
        };
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $badge = app(SourceReport::class)->badge();

        return $badge['failing'] > 0 ? 'Sources that are failing' : 'The collector is not running';
    }

    /**
     * Ask for a source to be collected at the next run. The collector (every
     * 15 minutes) takes any source with no "last run" time, whatever its usual
     * frequency. Its run history is untouched.
     */
    public static function requestCheck(Source $source): void
    {
        $source->forceFill(['last_run_at' => null])->save();
        app(AdminAudit::class)->record(auth()->user(), 'request_source_check', $source);
    }

    public static function getWidgets(): array
    {
        return [SourceResource\Widgets\SourceStats::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('How it is doing')
                ->visibleOn('edit')
                ->columns(4)
                ->schema([
                    Forms\Components\Placeholder::make('health_state')
                        ->label('Status')
                        ->content(fn (?Source $record): string => $record ? SourceReport::STATES[app(SourceReport::class)->for($record)['state']][0] : ''),
                    Forms\Components\Placeholder::make('health_live')
                        ->label('Jobs on the site now')
                        ->content(fn (?Source $record): string => $record ? number_format(app(SourceReport::class)->for($record)['live']) : ''),
                    Forms\Components\Placeholder::make('health_week')
                        ->label('Added in the last 7 days')
                        ->content(fn (?Source $record): string => $record ? number_format(app(SourceReport::class)->for($record)['new_week']) : ''),
                    Forms\Components\Placeholder::make('health_success')
                        ->label('Last worked')
                        ->content(fn (?Source $record): string => $record?->last_success_at?->diffForHumans() ?? 'Never'),
                    Forms\Components\Placeholder::make('health_reason')
                        ->label('What is happening')
                        ->content(fn (?Source $record): string => $record ? app(SourceReport::class)->for($record)['reason'] : '')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Source')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->required()->maxLength(255),
                    Admin::slug('name', Source::class),
                    Forms\Components\Select::make('hub_slug')
                        ->label('Hub')
                        ->options(Admin::hubs())
                        ->default('zimbabwe')
                        ->required()
                        ->selectablePlaceholder(false)
                        ->helperText('Every job from this source is filed in this hub.'),
                    Forms\Components\Select::make('adapter')
                        ->label('How it is read')
                        ->options(['rss' => 'RSS feed', 'api' => 'API', 'html' => 'Web pages', 'manual' => 'Manual'])
                        ->default(SourceAdapter::Rss->value)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\TextInput::make('feed_url')
                        ->label('Link the jobs are read from')
                        ->maxLength(255)
                        ->helperText('The feed, API or jobs page address. A change is used from the next run.')
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('website_url')->label('Website')->url()->maxLength(255),
                    Forms\Components\TextInput::make('default_currency')->label('Default currency')->maxLength(3)->placeholder('USD'),
                ]),

            Forms\Components\Section::make('Collection')
                ->columns(3)
                ->schema([
                    Forms\Components\Toggle::make('is_enabled')->label('Enabled')->default(true)->inline(false)
                        ->helperText('Off: this source is skipped.'),
                    Forms\Components\Toggle::make('robots_allowed')->label('Allowed by robots.txt')->default(true)->inline(false)
                        ->helperText('Off: never collected, even when enabled.'),
                    Forms\Components\TextInput::make('fetch_frequency_minutes')
                        ->label('Check every (minutes)')
                        ->numeric()
                        ->minValue(15)
                        ->default(360)
                        ->required(),
                    Forms\Components\Textarea::make('robots_notes')->label('Robots notes')->rows(2)->columnSpanFull(),
                    Forms\Components\Textarea::make('tos_notes')->label('Terms of use notes')->rows(2)->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Reader settings')
                ->collapsed()
                ->description('Technical options for the reader (selectors, page limits, driver), as JSON. Change only if you know the reader for this source.')
                ->schema([
                    Forms\Components\Textarea::make('config')
                        ->hiddenLabel()
                        ->rows(8)
                        ->extraInputAttributes(['class' => 'font-mono text-sm', 'spellcheck' => 'false'])
                        ->formatStateUsing(fn ($state): ?string => blank($state) ? null : (is_string($state) ? $state : json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
                        ->rules(['nullable', 'json'])
                        ->validationMessages(['json' => 'This is not valid JSON.'])
                        ->dehydrateStateUsing(fn (?string $state): ?array => blank($state) ? null : (array) json_decode($state, true)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $report = fn (Source $record): array => app(SourceReport::class)->for($record);
        $collectable = fn (Source $record): bool => $record->is_enabled && $record->robots_allowed && $record->adapter !== 'manual';

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('runs'))
            // What needs attention first: failing, then empty, then the rest by name.
            ->defaultSort(function (Builder $query): Builder {
                $rank = [SourceReport::FAILING => 0, SourceReport::EMPTY => 1, SourceReport::WAITING => 2, SourceReport::OK => 3, SourceReport::OFF => 4];
                $cases = '';
                foreach ($rank as $state => $position) {
                    $ids = app(SourceReport::class)->ids($state);
                    if ($ids !== []) {
                        $cases .= ' when id in ('.implode(',', array_map('intval', $ids)).') then '.$position;
                    }
                }

                return ($cases !== '' ? $query->orderByRaw('case'.$cases.' else 5 end') : $query)->orderBy('name');
            })
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable(['name', 'feed_url', 'website_url'])
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (Source $record): ?string => filled($record->feed_url) ? Str::limit((string) preg_replace('#^https?://(www\.)?#', '', $record->feed_url), 60) : 'No link set')
                    ->tooltip(fn (Source $record): ?string => $record->feed_url),
                Tables\Columns\TextColumn::make('health')
                    ->label('Status')
                    ->state(fn (Source $record): string => SourceReport::STATES[$report($record)['state']][0])
                    ->badge()
                    ->color(fn (Source $record): string => SourceReport::STATES[$report($record)['state']][1])
                    ->icon(fn (Source $record): string => SourceReport::STATES[$report($record)['state']][2]),
                Tables\Columns\TextColumn::make('reason')
                    ->label('What is happening')
                    ->state(fn (Source $record): string => $report($record)['reason'])
                    ->wrap()
                    ->size(Tables\Columns\TextColumn\TextColumnSize::ExtraSmall)
                    ->color('gray')
                    ->extraAttributes(['style' => 'min-width: 16rem; max-width: 26rem;']),
                Tables\Columns\TextColumn::make('live')
                    ->label('Live jobs')
                    ->state(fn (Source $record): int => $report($record)['live'])
                    ->numeric()
                    ->alignEnd()
                    ->weight('medium')
                    ->tooltip('On the site now. Click to see them.')
                    ->url(fn (Source $record): string => JobResource::getUrl('index', ['tableFilters' => ['source_name' => ['value' => $record->name], 'status' => ['value' => 'published']]])),
                Tables\Columns\TextColumn::make('new_week')
                    ->label('New, 7 days')
                    ->state(fn (Source $record): int => $report($record)['new_week'])
                    ->numeric()
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('last_checked')
                    ->label('Last run')
                    ->state(fn (Source $record) => $report($record)['last_run']?->started_at)
                    ->since()
                    ->placeholder('Never')
                    ->description(fn (Source $record): ?string => ($run = $report($record)['last_run']) !== null && $run->status->value === 'success'
                        ? number_format($run->listings_found).' found'
                        : null),
                Admin::hubColumn('hub_slug')->toggleable(),
                Tables\Columns\TextColumn::make('adapter')->label('Reader')->formatStateUsing(fn ($state) => strtoupper((string) (is_object($state) ? $state->value : $state)))->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_enabled')->label('Enabled')->boolean()->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('total')
                    ->label('All stored jobs')
                    ->state(fn (Source $record): int => $report($record)['total'])
                    ->numeric()
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('last_success_at')->label('Last worked')->since()->placeholder('Never')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('robots_allowed')->label('Robots OK')->boolean()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('fetch_frequency_minutes')->label('Every (min)')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('runs_count')->label('Runs')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('website_url')->label('Website')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('slug')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_enabled')->label('Enabled'),
                Tables\Filters\SelectFilter::make('hub_slug')->label('Hub')->options(Admin::hubs()),
                Tables\Filters\SelectFilter::make('adapter')->label('Reader')->options(Admin::enum(SourceAdapter::class)),
                Tables\Filters\TernaryFilter::make('robots_allowed')->label('Allowed by robots.txt'),
            ])
            ->actions([
                Tables\Actions\Action::make('check')
                    ->label('Check now')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible($collectable)
                    ->action(function (Source $record): void {
                        // The collector (every 15 minutes) takes any source with no "last run" first.
                        SourceResource::requestCheck($record);

                        Notification::make()
                            ->title($record->name.' will be checked at the next run')
                            ->body(app(SourceReport::class)->collector()['stalled']
                                ? 'The collector is not running at the moment, so it waits until it is.'
                                : 'The collector runs every 15 minutes. The result shows here and under Collection runs.')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('open')
                        ->label('Open the link')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->visible(fn (Source $record): bool => (bool) preg_match('#^https?://#i', (string) $record->feed_url))
                        ->url(fn (Source $record): string => (string) $record->feed_url, shouldOpenInNewTab: true),
                    Tables\Actions\Action::make('runs')
                        ->label('Run history')
                        ->icon('heroicon-o-queue-list')
                        ->url(fn (Source $record): string => SourceRunResource::getUrl('index', ['tableFilters' => ['source' => ['value' => $record->id]]])),
                    Tables\Actions\Action::make('toggle')
                        ->label(fn (Source $record): string => $record->is_enabled ? 'Switch off' : 'Switch on')
                        ->icon(fn (Source $record): string => $record->is_enabled ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                        ->color(fn (Source $record): string => $record->is_enabled ? 'warning' : 'success')
                        ->requiresConfirmation()
                        ->modalDescription(fn (Source $record): string => $record->is_enabled
                            ? 'Collection from '.$record->name.' stops. Jobs already collected stay on the site until they expire.'
                            : 'Collection from '.$record->name.' starts again at the next scheduled run.')
                        ->action(function (Source $record): void {
                            $record->update(['is_enabled' => ! $record->is_enabled]);
                            app(SourceReport::class)->refresh();
                            app(AdminAudit::class)->record(auth()->user(), $record->is_enabled ? 'enable_source' : 'disable_source', $record);
                            Notification::make()->title($record->name.($record->is_enabled ? ' switched on' : ' switched off'))->success()->send();
                        }),
                    Tables\Actions\DeleteAction::make()
                        ->label('Delete')
                        ->modalDescription('Removes the source with its run history and raw collected items. Jobs already published from it stay on the site.'),
                ]),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSources::route('/'),
            'create' => Pages\CreateSource::route('/create'),
            'edit' => Pages\EditSource::route('/{record}/edit'),
        ];
    }
}
