<?php

namespace App\Filament\Support;

use App\Domains\Seo\Models\SeoPage;
use App\Domains\Seo\Services\PageOverrides;
use App\Domains\Seo\Support\Hubs;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Illuminate\Database\Eloquent\Model;

/**
 * The "Search appearance" button on a list row: set the title, description,
 * sharing image and visibility of that record's public page without leaving
 * the list. It writes the same seo_pages row the Page overrides screen shows.
 *
 * A category or a town has one page per hub (/zimbabwe/category/x,
 * /remote/category/x), so those rows ask which hub first.
 */
final class SeoAction
{
    /**
     * @param  Closure  $path  the record's page address: fn (Model $record): string,
     *                         or fn (Model $record, string $hub): string when $perHub
     */
    public static function make(Closure $path, bool $perHub = false): Action
    {
        $resolve = fn (Model $record, ?string $hub = null): string => SeoPage::keyFor(
            $perHub ? $path($record, $hub ?: Hubs::ZIMBABWE) : $path($record)
        );

        $overridden = function (Model $record) use ($resolve, $perHub): bool {
            $overrides = app(PageOverrides::class);

            foreach ($perHub ? Hubs::slugs() : [null] as $hub) {
                if ($overrides->for($resolve($record, $hub)) !== null) {
                    return true;
                }
            }

            return false;
        };

        return Action::make('seo')
            ->label('Search appearance')
            ->icon('heroicon-o-magnifying-glass')
            ->iconButton()
            ->tooltip(fn (Model $record): string => $overridden($record) ? 'Search appearance (customised)' : 'Search appearance')
            ->color(fn (Model $record): string => $overridden($record) ? 'primary' : 'gray')
            ->modalHeading('Search appearance')
            ->modalDescription('How this page shows in Google and when it is shared. Leave a field blank to keep what the page says by itself.')
            ->modalSubmitActionLabel('Save')
            ->modalWidth('2xl')
            ->fillForm(fn (Model $record): array => ['hub' => Hubs::ZIMBABWE] + SeoFields::stored($resolve($record)))
            ->form(fn (): array => [
                ...($perHub ? [
                    Select::make('hub')
                        ->label('Hub')
                        ->options(Admin::hubs())
                        ->selectablePlaceholder(false)
                        ->native(false)
                        ->live()
                        ->helperText('Each hub has its own page for this, with its own settings.')
                        // Another hub is another page: show what is saved for that one.
                        ->afterStateUpdated(function (Set $set, ?string $state, Model $record) use ($resolve): void {
                            foreach (SeoFields::stored($resolve($record, $state)) as $field => $value) {
                                $set($field, $value);
                            }
                        }),
                ] : []),
                ...SeoFields::overrides(fn (Get $get, ?Model $record): string => $record !== null ? $resolve($record, $get('hub')) : '/'),
            ])
            ->action(function (array $data, Model $record) use ($resolve): void {
                $page = SeoFields::save($resolve($record, $data['hub'] ?? null), $data);

                Notification::make()
                    ->title($page !== null ? 'Search appearance saved' : 'Back to the page\'s own wording')
                    ->body('The public page cache was cleared, so the site shows the change now.')
                    ->success()
                    ->send();
            });
    }
}
