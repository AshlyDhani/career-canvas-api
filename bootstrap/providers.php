<?php

return [
    App\Domains\Admin\Providers\SiteSettingsServiceProvider::class,
    App\Domains\Advertising\Providers\AdvertisingServiceProvider::class,
    App\Domains\Aggregation\Providers\AggregationServiceProvider::class,
    App\Domains\AutoApply\Providers\AutoApplyServiceProvider::class,
    App\Domains\Employer\Providers\ApplyRoutingServiceProvider::class,
    App\Domains\Seo\Providers\SeoServiceProvider::class,
    App\Domains\Shared\Providers\SubscriptionServiceProvider::class,
    App\Domains\Social\Providers\SocialPostingServiceProvider::class,
    App\Domains\Social\Providers\SocialServiceProvider::class,
    App\Domains\Web\Providers\WebServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Providers\Filament\AdvertiserPanelProvider::class,
    App\Providers\Filament\CandidatePanelProvider::class,
    App\Providers\Filament\EmployerPanelProvider::class,
    App\Providers\RouteServiceProvider::class,
];
