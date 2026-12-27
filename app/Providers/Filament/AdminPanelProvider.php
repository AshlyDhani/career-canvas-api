<?php

namespace App\Providers\Filament;

use App\Filament\Support\Panels;
use App\Providers\Filament\Concerns\ConfiguresPanel;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;

/**
 * The admin panel at /admin: list, create, edit and delete for everything on
 * the site. It has its own sign-in (a normal session, admins only, see
 * User::canAccessPanel); the public pages stay session free.
 *
 * Resources live in app/Filament/Resources, one per model.
 */
class AdminPanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    /**
     * Row actions as icon buttons with a tooltip, in every table: three
     * labelled buttons per row pushed the columns an admin scans off screen.
     */
    public function boot(): void
    {
        EditAction::configureUsing(fn (EditAction $action) => $action->iconButton()->tooltip('Edit'));
        ViewAction::configureUsing(fn (ViewAction $action) => $action->iconButton()->tooltip('View'));
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->iconButton()->tooltip('Delete'));
    }

    public function panel(Panel $panel): Panel
    {
        return $this->shared($panel, Panels::ADMIN)
            ->default()
            ->id(Panels::ADMIN)
            ->path(Panels::PATHS[Panels::ADMIN])
            ->brandName(config('seo.site.name', config('app.name')).' Admin')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->navigationGroups([
                NavigationGroup::make('Jobs'),
                NavigationGroup::make('Employers'),
                NavigationGroup::make('Candidates'),
                NavigationGroup::make('Content'),
                NavigationGroup::make('SEO'),
                NavigationGroup::make('Sales'),
                NavigationGroup::make('Job sources'),
                NavigationGroup::make('People'),
                NavigationGroup::make('Settings'),
            ])
            ->navigationItems([
                NavigationItem::make('View website')
                    ->url('/', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->sort(100),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                \App\Filament\Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            // The Insights page's own widgets: registered so Livewire can find
            // them, but kept out of the list the dashboard shows.
            ->livewireComponents([
                \App\Filament\Insights\InsightsStats::class,
                \App\Filament\Insights\VisitorsChart::class,
                \App\Filament\Insights\InsightsBreakdown::class,
                // And the Search performance page's.
                \App\Filament\Seo\SearchStats::class,
                \App\Filament\Seo\SearchChart::class,
                \App\Filament\Seo\SearchBreakdown::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
