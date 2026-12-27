<?php

namespace App\Providers\Filament;

use App\Filament\Advertiser\Auth\Register;
use App\Filament\Advertiser\Pages\Dashboard;
use App\Filament\Support\Panels;
use App\Providers\Filament\Concerns\ConfiguresPanel;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * The advertiser dashboard at /advertiser, for businesses that booked an
 * advert on /advertise: where each booking stands, how it is doing day by
 * day, and a report to download.
 *
 * Any account may sign in here (User::canAccessPanel), since an employer can
 * book an advert as well; every screen is limited to the signed-in person's
 * own bookings. Resources live in app/Filament/Advertiser.
 */
class AdvertiserPanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    public function panel(Panel $panel): Panel
    {
        return $this->shared($panel, Panels::ADVERTISER)
            ->id(Panels::ADVERTISER)
            ->path(Panels::PATHS[Panels::ADVERTISER])
            ->registration(Register::class)
            ->passwordReset()
            ->profile()
            ->brandName(config('seo.site.name', config('app.name')).' Advertising')
            ->navigationGroups([
                NavigationGroup::make('More'),
            ])
            ->navigationItems([
                NavigationItem::make('Book an advert')
                    ->url('/advertise#book', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-plus-circle')
                    ->group('More')
                    ->sort(1),
                NavigationItem::make('Formats and prices')
                    ->url('/advertise#packages', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-tag')
                    ->group('More')
                    ->sort(2),
                NavigationItem::make('View website')
                    ->url('/', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->group('More')
                    ->sort(3),
            ])
            ->discoverResources(in: app_path('Filament/Advertiser/Resources'), for: 'App\\Filament\\Advertiser\\Resources')
            ->discoverPages(in: app_path('Filament/Advertiser/Pages'), for: 'App\\Filament\\Advertiser\\Pages')
            ->discoverWidgets(in: app_path('Filament/Advertiser/Widgets'), for: 'App\\Filament\\Advertiser\\Widgets')
            ->pages([Dashboard::class])
            ->authMiddleware([Authenticate::class]);
    }
}
