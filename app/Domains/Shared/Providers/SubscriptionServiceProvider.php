<?php

namespace App\Domains\Shared\Providers;

use App\Domains\Monetization\Console\ExpireBoosts;
use App\Domains\Shared\Console\SendSubscriberDigest;
use App\Domains\Shared\Services\AlertSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the job-alert newsletter command and wakes it every hour (needs
 * only the `schedule:run` cron). The command decides the rest: it sends inside
 * the sending hours set in the panel, to whoever is due (daily subscribers
 * every day, weekly ones every seventh day), up to the hourly cap.
 */
class SubscriptionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One read of the newsletter settings serves a whole run of sends.
        $this->app->scoped(AlertSettings::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SendSubscriberDigest::class, ExpireBoosts::class]);
        }
    }

    public function boot(): void
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('boosts:expire')->hourly()->withoutOverlapping();
            $schedule->command('subscribers:send-digest --scheduled')->hourly()->withoutOverlapping();
        });
    }
}
