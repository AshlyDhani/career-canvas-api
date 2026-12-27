<?php

namespace App\Filament\Resources;

use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Services\SocialPlanner;
use App\Domains\Social\Services\SocialPoster;
use App\Filament\Resources\SocialPostResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * The social media queue and its history: which job goes out where and when,
 * with its flyer. Jobs are chosen every morning (social:plan); an admin can
 * also push any job, send a post straight away, skip one or bring one back.
 */
class SocialPostResource extends Resource
{
    protected static ?string $model = SocialPost::class;

    protected static ?string $navigationGroup = 'Content';

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Social posts';

    protected static ?string $modelLabel = 'social post';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false; // posts are queued from a job ("Queue a job"), never typed in from nothing
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['job.company']);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Textarea::make('caption')
                ->rows(10)
                ->required()
                ->maxLength(2800)
                ->helperText('The words that go with the flyer. Keep the link.'),
            Forms\Components\DateTimePicker::make('scheduled_for')
                ->label('Goes out at')
                ->seconds(false)
                ->timezone(self::timezone())
                ->required()
                ->helperText('Time in '.self::timezone().'. Posts only go out during the posting hours.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_for', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('flyer')
                    ->label('Flyer')
                    ->state(fn (SocialPost $record): ?string => self::flyerUrl($record))
                    ->height(80)
                    ->width(64)
                    ->extraImgAttributes(['loading' => 'lazy', 'style' => 'object-fit: cover; border-radius: 6px;'])
                    ->url(fn (SocialPost $record): ?string => self::flyerUrl($record), shouldOpenInNewTab: true),
                Tables\Columns\TextColumn::make('job.title')
                    ->label('Job')
                    ->description(fn (SocialPost $record): ?string => $record->job?->company?->name)
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->limit(60)
                    ->tooltip(fn (SocialPost $record): ?string => $record->job?->title)
                    ->url(fn (SocialPost $record): ?string => $record->job ? SiteUrl::job($record->job->slug) : null, shouldOpenInNewTab: true),
                Tables\Columns\TextColumn::make('platform')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => SocialPost::platformLabel($state))
                    ->color(fn (string $state): string => $state === SocialPost::LINKEDIN ? 'info' : 'primary'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        SocialPost::POSTED => 'success',
                        SocialPost::FAILED => 'danger',
                        SocialPost::QUEUED => 'warning',
                        default => 'gray',
                    })
                    ->description(fn (SocialPost $record): ?string => $record->status === SocialPost::POSTED || blank($record->error) ? null : str($record->error)->limit(34)->toString())
                    ->tooltip(fn (SocialPost $record): ?string => $record->error),
                Tables\Columns\TextColumn::make('scheduled_for')
                    ->label('Scheduled')
                    ->dateTime('D j M, H:i', self::timezone())
                    ->description(fn (SocialPost $record): ?string => $record->posted_at ? 'Posted '.$record->posted_at->copy()->timezone(self::timezone())->format('D j M, H:i') : null)
                    ->sortable(),
                Tables\Columns\TextColumn::make('posted_at')
                    ->label('Posted')
                    ->dateTime('D j M, H:i', self::timezone())
                    ->placeholder('Not yet')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('flyer_original')
                    ->label('Own flyer')
                    ->boolean()
                    ->tooltip(fn (SocialPost $record): string => $record->flyer_original ? 'The flyer the job arrived with' : 'Our template'.($record->template ? ": {$record->template}" : '')),
                Tables\Columns\IconColumn::make('pinned')->label('By hand')->boolean()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('attempts')->label('Tries')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('caption')->limit(80)->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('platform')
                    ->options(collect(SocialPost::PLATFORMS)->mapWithKeys(fn (string $platform) => [$platform => SocialPost::platformLabel($platform)])->all()),
                Tables\Filters\SelectFilter::make('status')
                    ->options(collect(SocialPost::STATUSES)->mapWithKeys(fn (string $status) => [$status => ucfirst($status)])->all()),
                Tables\Filters\TernaryFilter::make('flyer_original')->label('Own flyer'),
            ])
            ->actions([
                Tables\Actions\Action::make('view_post')
                    ->label('View post')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('View the live post')
                    ->url(fn (SocialPost $record): ?string => $record->external_url, shouldOpenInNewTab: true)
                    ->visible(fn (SocialPost $record): bool => filled($record->external_url)),
                Tables\Actions\Action::make('post_now')
                    ->label('Post now')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->iconButton()
                    ->tooltip('Post now')
                    ->requiresConfirmation()
                    ->modalDescription(fn (SocialPost $record): string => 'This publishes the flyer on '.SocialPost::platformLabel($record->platform).' straight away.')
                    ->visible(fn (SocialPost $record): bool => in_array($record->status, [SocialPost::QUEUED, SocialPost::FAILED], true))
                    ->action(fn (SocialPost $record) => self::postNow($record)),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make()
                        ->modalHeading('Edit post')
                        ->visible(fn (SocialPost $record): bool => $record->status === SocialPost::QUEUED),
                    Tables\Actions\Action::make('skip')
                        ->label('Skip')
                        ->icon('heroicon-o-forward')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->modalDescription('The job will not be posted on this platform unless you requeue it.')
                        ->visible(fn (SocialPost $record): bool => $record->status === SocialPost::QUEUED)
                        ->action(function (SocialPost $record): void {
                            $record->update(['status' => SocialPost::SKIPPED, 'error' => 'Skipped by an admin.']);
                            Notification::make()->title('Post skipped')->success()->send();
                        }),
                    Tables\Actions\Action::make('requeue')
                        ->label('Requeue')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->visible(fn (SocialPost $record): bool => in_array($record->status, [SocialPost::FAILED, SocialPost::SKIPPED], true) && $record->job !== null)
                        ->action(function (SocialPost $record): void {
                            try {
                                $post = app(SocialPlanner::class)->queue($record->job, $record->platform);
                            } catch (Throwable $e) {
                                Notification::make()->title('Could not requeue')->body($e->getMessage())->danger()->send();

                                return;
                            }
                            Notification::make()->title('Back in the queue')
                                ->body('Goes out '.$post->scheduled_for?->timezone(self::timezone())->format('D j M \a\t H:i').'.')->success()->send();
                        }),
                    Tables\Actions\DeleteAction::make()
                        ->label('Remove')
                        ->modalDescription('Removing a post lets the daily plan choose the job again.')
                        ->visible(fn (SocialPost $record): bool => $record->status !== SocialPost::POSTED),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSocialPosts::route('/'),
        ];
    }

    /** "Post now": send it and tell the admin plainly what happened. */
    public static function postNow(SocialPost $record): void
    {
        $label = SocialPost::platformLabel($record->platform);
        if ($record->status === SocialPost::FAILED) {
            $record->update(['status' => SocialPost::QUEUED, 'attempts' => 0]);
        }

        $outcome = app(SocialPoster::class)->send($record);
        $record->refresh();

        match ($outcome) {
            SocialPoster::POSTED => Notification::make()->title("Posted on {$label}")->success()->send(),
            SocialPoster::NOT_CONFIGURED => Notification::make()->title("{$label} is not connected yet")
                ->body('Add its page id and access token to the server settings first. The post stays in the queue.')->warning()->send(),
            SocialPoster::SKIPPED => Notification::make()->title('Not posted')->body((string) $record->error)->warning()->send(),
            default => Notification::make()->title("{$label} did not accept the post")->body((string) $record->error)->danger()->send(),
        };
    }

    /** Where the admin's browser can load the flyer from. */
    public static function flyerUrl(SocialPost $record): ?string
    {
        if (filled($record->flyer_path)) {
            // Relative to the address the admin is on, not APP_URL.
            return url('storage/'.ltrim($record->flyer_path, '/'));
        }

        return $record->flyer_url ?: null;
    }

    public static function timezone(): string
    {
        return (string) config('social.timezone', 'UTC');
    }
}
