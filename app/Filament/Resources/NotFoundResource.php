<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Seo\Models\NotFoundHit;
use App\Domains\Seo\Models\SeoRedirect;
use App\Filament\Resources\NotFoundResource\Pages;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

/**
 * Broken links: addresses people and search engines asked for that do not
 * exist, most visited first. From here a dead address is turned into a
 * redirect in one step, or dismissed.
 *
 * The list fills itself (NotFoundLog); nothing is added by hand.
 */
class NotFoundResource extends Resource
{
    protected static ?string $model = NotFoundHit::class;

    protected static ?string $navigationGroup = 'SEO';

    protected static ?string $navigationIcon = 'heroicon-o-link-slash';

    protected static ?string $navigationLabel = 'Broken links';

    protected static ?string $modelLabel = 'broken link';

    protected static ?string $slug = 'seo/broken-links';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    /** Dead addresses visited in the last week, as a number beside the menu item. */
    public static function getNavigationBadge(): ?string
    {
        try {
            $count = NotFoundHit::query()->where('last_seen_at', '>=', now()->subDays(7))->count();
        } catch (Throwable) {
            return null;
        }

        return $count > 0 ? number_format($count) : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Dead addresses visited in the last 7 days';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('hits', 'desc')
            ->emptyStateHeading('No broken links')
            ->emptyStateDescription('Nobody has asked for a page that does not exist. Dead addresses show here as soon as someone does.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                Tables\Columns\TextColumn::make('path')
                    ->label('Address asked for')
                    ->searchable()
                    ->copyable()
                    ->weight('medium')
                    ->wrap(),
                Tables\Columns\TextColumn::make('hits')->label('Visits')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('last_seen_at')->label('Last visit')->since()->sortable(),
                Tables\Columns\TextColumn::make('referrer')
                    ->label('First came from')
                    ->placeholder('Not known')
                    ->limit(50)
                    ->tooltip(fn (NotFoundHit $record): ?string => $record->referrer)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')->label('First seen')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('recent')
                    ->label('Visited in the last 7 days')
                    ->query(fn ($query) => $query->where('last_seen_at', '>=', now()->subDays(7))),
                Tables\Filters\Filter::make('jobs')
                    ->label('Old job pages')
                    ->query(fn ($query) => $query->where('path', 'like', '/jobs/%')),
            ])
            ->actions([
                Tables\Actions\Action::make('redirect')
                    ->label('Redirect')
                    ->icon('heroicon-o-arrow-uturn-right')
                    ->color('primary')
                    ->modalHeading(fn (NotFoundHit $record): string => 'Redirect '.$record->path)
                    ->modalDescription('Visitors and search engines asking for this address are sent on to the new one from now on.')
                    ->modalSubmitActionLabel('Create redirect')
                    ->form(SeoRedirectResource::fields(withFrom: false))
                    ->fillForm(['status_code' => 301, 'is_active' => true])
                    ->action(function (array $data, NotFoundHit $record): void {
                        $redirect = SeoRedirect::updateOrCreate(
                            ['from_path' => SeoRedirect::keyFor($record->path)],
                            [
                                'to_url' => $data['to_url'] ?? null,
                                'status_code' => (int) ($data['status_code'] ?? 301),
                                'is_active' => (bool) ($data['is_active'] ?? true),
                                'note' => $data['note'] ?? null,
                            ],
                        );
                        $record->delete();

                        app(AdminAudit::class)->record(auth()->user(), 'create_seo_redirect', $redirect, metadata: ['from' => $redirect->from_path, 'to' => $redirect->to_url]);

                        Notification::make()->title('Redirect created')->body($redirect->from_path.' now '.($redirect->isGone() ? 'answers "removed".' : 'forwards to '.$redirect->to_url.'.'))->success()->send();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->label('Dismiss')
                    ->tooltip('Dismiss')
                    ->modalHeading('Dismiss this address')
                    ->modalDescription('It leaves the list. If someone asks for it again it comes back.'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()->label('Dismiss selected'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageNotFound::route('/'),
        ];
    }
}
