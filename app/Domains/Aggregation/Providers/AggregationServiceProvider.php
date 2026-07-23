<?php

namespace App\Domains\Aggregation\Providers;

use App\Domains\Aggregation\Console\Commands\ExpireListings;
use App\Domains\Aggregation\Console\Commands\RunAggregation;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Wires up Stream A2 — Aggregation. This provider is the ONE shared-file touch
 * A2 needs (a single line in bootstrap/providers.php); everything else lives in
 * app/Domains/Aggregation. It self-contains command registration and the
 * scheduler so no other stream's files (routes/console.php, RouteServiceProvider)
 * are edited (docs/BACKEND_PLAN.md §3 parallel-safety).
 *
 * Scheduling assumes the committed VPS setup (§7): a persistent `queue:work`
 * (Supervisor/Horizon) drains the `scrapers` queue, and real cron runs
 * `schedule:run` every minute. See docs/AGGREGATION.md for the ops config.
 */
class AggregationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                RunAggregation::class,
                ExpireListings::class,
            ]);
        }
    }

    public function boot(): void
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            // Dispatch due sources' scraper jobs onto the queue.
            $schedule->command('aggregation:run')
                ->everyFifteenMinutes()
                ->withoutOverlapping()
                ->runInBackground();

            // Retire aggregated listings past their deadline.
            $schedule->command('aggregation:expire')
                ->hourly()
                ->withoutOverlapping();
        });
    }
}
