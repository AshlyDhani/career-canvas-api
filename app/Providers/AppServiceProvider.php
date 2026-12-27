<?php

namespace App\Providers;

use App\Filament\Http\LogoutResponse;
use Filament\Http\Responses\Auth\Contracts\LogoutResponse as LogoutResponseContract;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Signing out of any panel also signs the browser out of the public site.
        $this->app->bind(LogoutResponseContract::class, LogoutResponse::class);

        // The admin's job source health: read once per request, shared by the
        // table, its tabs and the numbers above it.
        $this->app->scoped(\App\Domains\Aggregation\Support\SourceReport::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
