<?php

namespace App\Domains\Advertising\Providers;

use App\Domains\Advertising\Console\InstallPackages;
use App\Domains\Advertising\Console\SyncCampaigns;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Client advertising: the /advertise page and its booking API
 * (routes/advertising.php), and the command that keeps each booking's figures
 * up to date (needs only the `schedule:run` cron).
 */
class AdvertisingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncCampaigns::class, InstallPackages::class]);
        }
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/advertising.php'));

        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('advertising:sync')->everyTenMinutes()->withoutOverlapping();
        });
    }
}
