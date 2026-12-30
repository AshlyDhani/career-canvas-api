<?php

namespace App\Domains\Aggregation\Providers;

use App\Domains\Admin\Console\Commands\CreateAdmin;
use App\Domains\Aggregation\Console\Commands\ExpireListings;
use App\Domains\Aggregation\Console\Commands\MergeDuplicateListings;
use App\Domains\Aggregation\Console\Commands\PruneListingMedia;
use App\Domains\Aggregation\Console\Commands\ExtractCompanyNames;
use App\Domains\Aggregation\Console\Commands\PurgeDemoData;
use App\Domains\Aggregation\Console\Commands\RunAggregation;
use App\Domains\Aggregation\Console\Commands\SourceHealth;
use App\Domains\Aggregation\Services\DuplicateListings;
use App\Domains\Aggregation\Services\KnownEmployers;
use App\Domains\Jobs\Console\Commands\MergeDuplicateCompanies;
use App\Domains\Jobs\Console\Commands\PurgeExpiredJobs;
use App\Domains\Jobs\Console\Commands\RecategorizeJobs;
use App\Domains\Jobs\Console\Commands\SendItJobAlerts;
use App\Domains\Jobs\Services\CategoryAssigner;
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
        // One per run: the ingest step and the source run share what it has read.
        $this->app->scoped(DuplicateListings::class);
        $this->app->scoped(KnownEmployers::class);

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
                MergeDuplicateListings::class,
                MergeDuplicateCompanies::class,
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

            // Categories are a fixed list. Should a row outside it ever appear, its
            // listings are filed again and it is removed. Nothing to do costs one query.
            $schedule->call(fn () => app(CategoryAssigner::class)->retireLegacy())
                ->name('jobs:retire-legacy-categories')
                ->everyFifteenMinutes()
                ->withoutOverlapping();

            // One employer is one company page, however its adverts spell the name.
            $schedule->command('companies:merge-duplicates')
                ->hourlyAt(30)
                ->withoutOverlapping();

            // A listing no source named an employer for, whose advert does.
            $schedule->command('aggregation:extract-companies')
                ->hourlyAt(35)
                ->withoutOverlapping();

            // One vacancy collected from two sources is one listing. New ones are
            // checked as they come in; this joins any that are already there.
            $schedule->command('aggregation:merge-duplicates')
                ->hourlyAt(40)
                ->withoutOverlapping();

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
