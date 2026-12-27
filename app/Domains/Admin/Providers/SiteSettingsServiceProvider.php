<?php

namespace App\Domains\Admin\Providers;

use App\Domains\Admin\Services\SiteSettings;
use Illuminate\Support\ServiceProvider;

/**
 * Lays the admin's saved site settings over config('site.*') on every boot.
 *
 * Listed first in bootstrap/providers.php so the values are in place before any
 * other provider reads them.
 */
class SiteSettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SiteSettings::class);
        // One per request: the page and its widgets share one read of the key.
        $this->app->scoped(\App\Domains\Admin\Services\GoogleAnalytics::class);
        // A page prints up to a dozen ad positions: one read serves them all.
        $this->app->scoped(\App\Domains\Admin\Services\AdPositions::class);
        // And one read of the partner promotions that share those positions.
        $this->app->scoped(\App\Domains\Admin\Services\Promotions::class);

        if ($this->app->runningInConsole()) {
            $this->commands([\App\Domains\Admin\Console\Commands\InstallPromotions::class]);
        }
    }

    public function boot(): void
    {
        // Remember the env/config defaults before they are overlaid: the
        // settings form shows them as "what you get if this is left blank".
        $defaults = [];
        foreach (SiteSettings::MAP as $key => $configKey) {
            $defaults[$key] = config($configKey);
        }
        $this->app->instance('site.defaults', $defaults);

        // `config:cache` (also run by `optimize`) boots the app and writes the
        // resulting config to disk. Overlaying here would bake today's database
        // values in as the "defaults", so those commands see plain config only.
        if ($this->isCachingConfig()) {
            return;
        }

        $this->app->make(SiteSettings::class)->apply();
    }

    private function isCachingConfig(): bool
    {
        if (! $this->app->runningInConsole()) {
            return false;
        }

        $command = $_SERVER['argv'][1] ?? null;

        return in_array($command, ['config:cache', 'optimize'], true);
    }
}
