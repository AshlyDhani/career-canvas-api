<?php

namespace App\Domains\Social\Providers;

use App\Domains\Social\Console\PlanSocialPosts;
use App\Domains\Social\Console\PublishSocialPosts;
use App\Domains\Social\Publishers\FacebookPagePublisher;
use App\Domains\Social\Publishers\LinkedInPagePublisher;
use App\Domains\Social\Publishers\PublisherManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * The posting half of the social module: the platforms we publish to and the
 * two scheduled commands (needs only the `schedule:run` cron).
 *   - social:plan     every morning, before the posting window opens
 *   - social:publish  every ten minutes, sends what is due
 * Both commands do nothing while `social.enabled` is false.
 */
class SocialPostingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PublisherManager::class, fn ($app) => new PublisherManager([
            $app->make(FacebookPagePublisher::class),
            $app->make(LinkedInPagePublisher::class),
        ]));

        if ($this->app->runningInConsole()) {
            $this->commands([PlanSocialPosts::class, PublishSocialPosts::class]);
        }
    }

    public function boot(): void
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('social:plan')->dailyAt('06:30')
                ->timezone((string) config('social.timezone', 'UTC'))->withoutOverlapping();
            $schedule->command('social:publish')->everyTenMinutes()->withoutOverlapping();
        });
    }
}
