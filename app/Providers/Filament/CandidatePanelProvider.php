<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Register;
use App\Filament\Candidate\Pages\Dashboard;
use App\Filament\Support\Panels;
use App\Providers\Filament\Concerns\ConfiguresPanel;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * "My account" at /account, for job seekers: their profile, the applications
 * they sent and where each one stands, saved jobs, alerts and documents.
 *
 * Every screen is limited to the signed-in person's own rows. Resources live
 * in app/Filament/Candidate.
 */
class CandidatePanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    public function panel(Panel $panel): Panel
    {
        return $this->shared($panel, Panels::CANDIDATE)
            ->id(Panels::CANDIDATE)
            ->path(Panels::PATHS[Panels::CANDIDATE])
            ->registration(Register::class)
            ->passwordReset()
            ->profile()
            ->brandName('My '.config('seo.site.name', config('app.name')))
            ->navigationGroups([
                NavigationGroup::make('Job search'),
                NavigationGroup::make('My details'),
                NavigationGroup::make('More'),
            ])
            ->navigationItems([
                NavigationItem::make('Browse jobs')
                    ->url('/jobs', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-magnifying-glass')
                    ->group('More')
                    ->sort(1),
                NavigationItem::make('CV builder')
                    ->url('/cv/builder', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-document-text')
                    ->group('More')
                    ->sort(2),
                NavigationItem::make('CV writing service')
                    ->url('/cv', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-pencil-square')
                    ->group('More')
                    ->sort(3),
            ])
            ->discoverResources(in: app_path('Filament/Candidate/Resources'), for: 'App\\Filament\\Candidate\\Resources')
            ->discoverPages(in: app_path('Filament/Candidate/Pages'), for: 'App\\Filament\\Candidate\\Pages')
            ->discoverWidgets(in: app_path('Filament/Candidate/Widgets'), for: 'App\\Filament\\Candidate\\Widgets')
            ->pages([Dashboard::class])
            ->authMiddleware([Authenticate::class]);
    }
}
