<?php

namespace App\Domains\Aggregation\Providers;

use App\Domains\Admin\Console\Commands\CreateAdmin;
use App\Domains\Aggregation\Console\Commands\ExpireListings;
use App\Domains\Aggregation\Console\Commands\PruneListingMedia;
use App\Domains\Aggregation\Console\Commands\ExtractCompanyNames;
use App\Domains\Aggregation\Console\Commands\PurgeDemoData;
use App\Domains\Aggregation\Console\Commands\RunAggregation;
use App\Domains\Aggregation\Console\Commands\SourceHealth;
use App\Domains\Jobs\Console\Commands\PurgeExpiredJobs;
use App\Domains\Jobs\Console\Commands\RecategorizeJobs;
use App\Domains\Jobs\Console\Commands\SendItJobAlerts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Wires up Stream A2 - Aggregation. This provider is the ONE shared-file touch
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
                PurgeDemoData::class,
                CreateAdmin::class,
                SourceHealth::class,
                ExtractCompanyNames::class,
                SendItJobAlerts::class,
                RecategorizeJobs::class,
                PurgeExpiredJobs::class,
                PruneListingMedia::class,
            ]);
        }
    }

    public function boot(): void
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            // Scrape every source that is due. Runs INLINE (--sync) on purpose: the
            // only production requirement is the one-minute `schedule:run` cron, with
            // no queue worker to forget. Each source honours its own fetch frequency.
            $schedule->command('aggregation:run --sync')
                ->everyFifteenMinutes()
                ->withoutOverlapping()
                ->runInBackground();

            // Retire aggregated listings past their deadline.
            $schedule->command('aggregation:expire')
                ->hourly()
                ->withoutOverlapping();

            // Forward newly ingested Technology-category jobs by email.
            $schedule->command('jobs:send-it-alerts')->everyFifteenMinutes()->withoutOverlapping();

            // Closed listings stay on the site for 90 days, then are deleted.
            $schedule->command('jobs:purge-expired')->dailyAt('03:30')->withoutOverlapping();

            // Copied flyers and PDF notices whose job is gone.
            $schedule->command('aggregation:prune-media')->dailyAt('04:00')->withoutOverlapping();

            // Flag sources that stopped delivering (logged as warnings).
            $schedule->command('aggregation:health')->dailyAt('06:00');
        });
    }
}
