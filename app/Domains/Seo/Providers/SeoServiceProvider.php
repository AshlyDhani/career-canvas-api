<?php

namespace App\Domains\Seo\Providers;

use App\Domains\Seo\Console\Commands\NotifySearchEngines;
use App\Domains\Seo\Console\Commands\VerifyGoogleOwnership;
use App\Domains\Seo\Services\NotFoundLog;
use App\Domains\Seo\Services\PageOverrides;
use App\Domains\Seo\Services\Redirects;
use App\Domains\Seo\Services\SearchConsole;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the search-engine notification command and its schedule, and the
 * services behind the admin SEO screens (page overrides, redirects, dead links).
 */
class SeoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request: a page (and a sitemap of thousands of addresses)
        // reads the overrides and the redirects once.
        $this->app->scoped(PageOverrides::class);
        $this->app->scoped(Redirects::class);
        $this->app->scoped(SearchConsole::class);

        if ($this->app->runningInConsole()) {
            $this->commands([NotifySearchEngines::class, VerifyGoogleOwnership::class]);
        }
    }

    public function boot(): void
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('seo:notify-search-engines')->everyTenMinutes()->withoutOverlapping();
            // Dead links nobody has asked for in two months drop off the list.
            $schedule->call(fn () => app(NotFoundLog::class)->prune())->name('seo:prune-not-found')->daily();
        });
    }
}
