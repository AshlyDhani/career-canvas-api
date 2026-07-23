<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Loads the per-domain API route files.
 *
 * PARALLEL-SAFETY CONTRACT (docs/BACKEND_PLAN.md §3): every stream edits ONLY
 * its own routes/<domain>.php. routes/api.php stays a no-op loader that nobody
 * touches. To add a new domain, append its slug to $domains below — that is the
 * only shared edit, and it belongs to Session 0 / Foundation.
 *
 * Every file is grouped under the `api` middleware and the `/api` prefix, so a
 * route declared as Route::get('jobs', ...) in routes/jobs.php answers at
 * GET /api/jobs.
 */
class RouteServiceProvider extends ServiceProvider
{
    /**
     * Domain route files loaded from routes/<domain>.php.
     *
     * @var array<int, string>
     */
    public array $domains = [
        'auth',          // Shared — Session 0 (register / login / me / logout)
        'jobs',          // Stream A
        'candidate',     // Stream B
        'employer',      // Stream C
        'seo',           // Stream E
        'monetization',  // Stream D
        'admin',         // Stream D
    ];

    public function boot(): void
    {
        foreach ($this->domains as $domain) {
            $path = base_path("routes/{$domain}.php");

            if (is_file($path)) {
                Route::middleware('api')->prefix('api')->group($path);
            }
        }
    }
}
