<?php

namespace App\Domains\Employer\Providers;

use App\Domains\Employer\Console\Commands\SyndicateJobPosts;
use App\Domains\Jobs\Console\Commands\BackfillApplyRouting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Wires up apply routing - the maintenance side of it.
 *
 * Day to day, JobPostObserver keeps each post's public listing current, so this
 * provider only registers the two reconcile commands and the sweep that catches
 * what no write event can: a post whose `expires_at` has quietly passed.
 *
 * Follows the AggregationServiceProvider pattern (a single line in
 * bootstrap/providers.php, everything else inside the domain) and, like it,
 * assumes real cron runs `schedule:run` every minute - see docs/BACKEND_PLAN §7.
 */
class ApplyRoutingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                SyndicateJobPosts::class,
                BackfillApplyRouting::class,
            ]);
        }
    }

    public function boot(): void
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            // Retire listings whose employer post has lapsed, and pick up any
            // post the observer missed. Stream A2's aggregation:expire skips
            // employer posts by design, so this is their only sweep.
            $schedule->command('employer:syndicate-posts')
                ->hourly()
                ->withoutOverlapping();
        });
    }
}
