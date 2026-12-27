<?php

namespace App\Domains\Web\Providers;

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Services\EloquentJobDataSource;
use App\Domains\Web\Support\SiteData;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * The public website: server-rendered Blade pages over the same models the API
 * uses. Routes live in routes/web.php, views in resources/views.
 */
class WebServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SiteData::class);
        // Same binding routes/seo.php makes; repeated here so web requests do
        // not depend on the API route file having been loaded first.
        $this->app->bindIf(JobDataSource::class, EloquentJobDataSource::class);
    }

    public function boot(): void
    {
        View::composer(['layouts.*', 'pages.*', 'errors.*', 'errors::*'], function ($view): void {
            $view->with('site', $this->app->make(SiteData::class));
        });
    }
}
