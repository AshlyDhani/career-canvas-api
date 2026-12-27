<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Register;
use App\Filament\Employer\Http\EnsureCompanyProfile;
use App\Filament\Employer\Pages\Dashboard;
use App\Filament\Support\Panels;
use App\Providers\Filament\Concerns\ConfiguresPanel;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * The recruitment workspace at /recruit, for employer accounts: their company,
 * their jobs, and the applicants to those jobs from first look to hire.
 *
 * Built like the admin panel, but every screen is limited to the signed-in
 * employer's own company (see Panels::employerProfileId and the resources'
 * getEloquentQuery). Resources live in app/Filament/Employer.
 */
class EmployerPanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    public function panel(Panel $panel): Panel
    {
        return $this->shared($panel, Panels::EMPLOYER)
            ->id(Panels::EMPLOYER)
            ->path(Panels::PATHS[Panels::EMPLOYER])
            ->registration(Register::class)
            ->passwordReset()
            ->profile()
            ->brandName(config('seo.site.name', config('app.name')).' Recruitment')
            ->navigationGroups([
                NavigationGroup::make('Hiring'),
                NavigationGroup::make('Company'),
                NavigationGroup::make('More'),
            ])
            ->navigationItems([
                NavigationItem::make('Find candidates')
                    ->url('/talent', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-magnifying-glass')
                    ->group('More')
                    ->sort(1),
                NavigationItem::make('Boost a job')
                    ->url('/employer/dashboard', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-rocket-launch')
                    ->group('More')
                    ->sort(2),
                NavigationItem::make('View website')
                    ->url('/', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->group('More')
                    ->sort(3),
            ])
            ->discoverResources(in: app_path('Filament/Employer/Resources'), for: 'App\\Filament\\Employer\\Resources')
            ->discoverPages(in: app_path('Filament/Employer/Pages'), for: 'App\\Filament\\Employer\\Pages')
            ->discoverWidgets(in: app_path('Filament/Employer/Widgets'), for: 'App\\Filament\\Employer\\Widgets')
            ->pages([Dashboard::class])
            ->authMiddleware([
                Authenticate::class,
                EnsureCompanyProfile::class,
            ]);
    }
}
