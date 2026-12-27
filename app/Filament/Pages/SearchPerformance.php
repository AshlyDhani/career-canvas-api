<?php

namespace App\Filament\Pages;

use App\Domains\Seo\Services\SearchConsole;
use App\Domains\Seo\Services\SearchConsoleException;
use App\Filament\Seo\SearchBreakdown;
use App\Filament\Seo\SearchChart;
use App\Filament\Seo\SearchStats;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

/**
 * How the site does in Google Search, inside the admin: clicks, how often it
 * is shown, its position, and the searches and pages behind those numbers
 * (Google Search Console).
 *
 * Until Search Console is connected (SEO settings) the page shows how to
 * connect it; if Google refuses, it shows what Google said and what to do.
 */
class SearchPerformance extends BaseDashboard
{
    use HasFiltersForm;

    protected static string $routePath = '/search-performance';

    protected static ?string $slug = 'search-performance';

    protected static ?string $title = 'Search performance';

    protected static ?string $navigationGroup = 'SEO';

    protected static ?string $navigationLabel = 'Search performance';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.search-performance';

    public function filtersForm(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('days')
                ->label('Period')
                ->options(SearchConsole::PERIODS)
                ->default(28)
                ->selectablePlaceholder(false)
                ->native(false),
        ]);
    }

    /**
     * Where things stand: 'setup' (no key), 'error' (Google said no) or
     * 'ready'. Fetching here also means the widgets under the page all read
     * the same cached report instead of each asking Google.
     *
     * @return array{state: string, message?: string, report?: array<string, mixed>, sitemaps?: list<array<string, mixed>>}
     */
    public function status(): array
    {
        $console = app(SearchConsole::class);

        if (! $console->configured()) {
            return ['state' => 'setup'];
        }

        try {
            $report = $console->report(SearchStats::days($this->filters));
        } catch (SearchConsoleException $e) {
            return ['state' => 'error', 'message' => $e->getMessage()];
        }

        try {
            $sitemaps = $console->sitemaps();
        } catch (SearchConsoleException) {
            $sitemaps = [];
        }

        return ['state' => 'ready', 'report' => $report, 'sitemaps' => $sitemaps];
    }

    public function getWidgets(): array
    {
        return [
            SearchStats::class,
            SearchChart::class,
            SearchBreakdown::make(['report' => 'queries']),
            SearchBreakdown::make(['report' => 'pages']),
            SearchBreakdown::make(['report' => 'devices']),
            SearchBreakdown::make(['report' => 'days']),
        ];
    }

    public function getColumns(): int|string|array
    {
        return 1;
    }

    public function getSubheading(): ?string
    {
        return 'From Google Search Console. Google\'s numbers run about two days behind; refreshed here every hour.';
    }

    protected function getHeaderActions(): array
    {
        $console = app(SearchConsole::class);

        return [
            Action::make('refresh')
                ->label('Refresh now')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible($console->configured())
                ->action(function () use ($console): void {
                    $console->flush();

                    Notification::make()->title('Numbers refreshed from Search Console')->success()->send();

                    // A fresh page load: the widgets only redraw themselves
                    // when the period changes.
                    $this->redirect(static::getUrl());
                }),
            Action::make('open')
                ->label('Open Search Console')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url('https://search.google.com/search-console?resource_id='.rawurlencode($console->property()), shouldOpenInNewTab: true),
            Action::make('settings')
                ->label($console->configured() ? 'Settings' : 'Connect Search Console')
                ->icon('heroicon-o-cog-6-tooth')
                ->color($console->configured() ? 'gray' : 'primary')
                ->url(ManageSeo::getUrl(['tab' => 'seo-crawling-and-indexing-tab'])),
        ];
    }
}
