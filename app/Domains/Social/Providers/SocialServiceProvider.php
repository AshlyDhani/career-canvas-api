<?php

namespace App\Domains\Social\Providers;

use App\Domains\Social\Contracts\MakesFlyers;
use App\Domains\Social\Flyers\Console\FlyerCommand;
use App\Domains\Social\Flyers\FlyerFactory;
use Illuminate\Support\ServiceProvider;

/**
 * The flyer half of the Social domain: binds the flyer maker and registers
 * its command. The queue, planner and publishers are wired up in their own
 * provider (SocialPostingServiceProvider).
 */
class SocialServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FlyerFactory::class);
        $this->app->singleton(MakesFlyers::class, fn ($app) => $app->make(FlyerFactory::class));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([FlyerCommand::class]);
        }
    }
}
