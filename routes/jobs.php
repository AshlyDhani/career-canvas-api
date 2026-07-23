<?php

use App\Domains\Aggregation\Http\Controllers\SourceController;
use App\Domains\Aggregation\Http\Middleware\EnsureAdmin;
use App\Domains\Jobs\Http\Controllers\CategoryController;
use App\Domains\Jobs\Http\Controllers\CompanyController;
use App\Domains\Jobs\Http\Controllers\HubController;
use App\Domains\Jobs\Http\Controllers\JobController;
use App\Domains\Jobs\Http\Controllers\LocationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stream A — Jobs core
|--------------------------------------------------------------------------
| Owned by the Jobs session. Registered under `api` middleware + `/api` prefix
| by App\Providers\RouteServiceProvider, so `Route::get('jobs', ...)` answers at
| GET /api/jobs. All endpoints here are public reads. See docs/BACKEND_PLAN.md §5.
*/

// Listings: global list + filters/search/sort, detail, related.
Route::get('jobs', [JobController::class, 'index']);
Route::get('jobs/{slug}', [JobController::class, 'show']);
Route::get('jobs/{slug}/related', [JobController::class, 'related']);

// Hubs (zimbabwe | cruise-ship | remote) + hub-scoped listings.
Route::get('hubs', [HubController::class, 'index']);
Route::get('hubs/{hub}', [HubController::class, 'show']);
Route::get('hubs/{hub}/jobs', [HubController::class, 'jobs']);

// Filter facets (categories / locations / companies) with live counts.
Route::get('categories', [CategoryController::class, 'index']);
Route::get('locations', [LocationController::class, 'index']);
Route::get('companies', [CompanyController::class, 'index']);
Route::get('companies/{company}', [CompanyController::class, 'show']);

/*
|--------------------------------------------------------------------------
| Stream A2 — Aggregation (source management)
|--------------------------------------------------------------------------
| Admin-only observability + manual scrape trigger for the ingest pipeline.
| Per docs/BACKEND_PLAN.md §5, A2 adds its minimal admin/source endpoints here
| rather than owning a new route file. Controllers/middleware live entirely in
| app/Domains/Aggregation. See docs/AGGREGATION.md.
*/
Route::middleware(['auth:sanctum', EnsureAdmin::class])->prefix('aggregation')->group(function () {
    Route::get('sources', [SourceController::class, 'index']);
    Route::get('sources/{source}', [SourceController::class, 'show']);
    Route::get('sources/{source}/runs', [SourceController::class, 'runs']);
    Route::post('sources/{source}/scrape', [SourceController::class, 'scrape']);
});
