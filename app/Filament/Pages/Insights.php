<?php

namespace App\Filament\Pages;

use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use App\Filament\Insights\InsightsBreakdown;
use App\Filament\Insights\InsightsStats;
use App\Filament\Insights\VisitorsChart;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

/**
 * Visitor insights from Google Analytics, inside the admin: how many people
 * came, what they read, and where they came from.
 *
 * Until Analytics is connected (Site settings) the page shows how to connect
 * it; if Google refuses, it shows what Google said and what to do about it.
 */
class Insights extends BaseDashboard
{
    use HasFiltersForm;

    protected static string $routePath = '/insights';

    protected static ?string $slug = 'insights';

    protected static ?string $title = 'Insights';

    protected static ?string $navigationLabel = 'Insights';

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = -1;

    protected static string $view = 'filament.pages.insights';

    public function filtersForm(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('days')
                ->label('Period')
                ->options(GoogleAnalytics::PERIODS)
                ->default(28)
                ->selectablePlaceholder(false)
                ->native(false),
        ]);
    }

    /**
     * Where things stand: 'setup' (not connected), 'error' (Google said no)
     * or 'ready'. Fetching here also means the widgets under the page all read
     * the same cached report instead of each asking Google.
     *
     * @return array{state: string, message?: string}
     */
    public function status(): array
    {
        $analytics = app(GoogleAnalytics::class);

        if (! $analytics->configured()) {
            return ['state' => 'setup'];
        }

        try {
            $analytics->report(InsightsStats::days($this->filters));
        } catch (GoogleAnalyticsException $e) {
            return ['state' => 'error', 'message' => $e->getMessage()];
        }

        return ['state' => 'ready'];
    }

    public function getWidgets(): array
    {
        return [
            InsightsStats::class,
            VisitorsChart::class,
            InsightsBreakdown::make(['report' => 'pages']),
            InsightsBreakdown::make(['report' => 'channels']),
            InsightsBreakdown::make(['report' => 'countries']),
            InsightsBreakdown::make(['report' => 'days']),
        ];
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }

    public function getSubheading(): ?string
    {
        return 'Visitor numbers from Google Analytics. Refreshed every 15 minutes.';
    }

    protected function getHeaderActions(): array
    {
        $analytics = app(GoogleAnalytics::class);

        return [
            Action::make('refresh')
                ->label('Refresh now')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible($analytics->configured())
                ->action(function () use ($analytics): void {
                    $analytics->flush();

                    Notification::make()->title('Numbers refreshed from Google Analytics')->success()->send();

                    // A fresh page load: the widgets only redraw themselves
                    // when the period changes.
                    $this->redirect(static::getUrl());
                }),
            Action::make('open')
                ->label('Open Google Analytics')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->visible($analytics->configured())
                ->url('https://analytics.google.com/analytics/web/#/p'.$analytics->propertyId().'/reports/intelligenthome', shouldOpenInNewTab: true),
            Action::make('settings')
                ->label($analytics->configured() ? 'Settings' : 'Connect Google Analytics')
                ->icon('heroicon-o-cog-6-tooth')
                ->color($analytics->configured() ? 'gray' : 'primary')
                ->url(ManageSiteSettings::getUrl()),
        ];
    }
}
