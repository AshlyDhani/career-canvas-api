<?php

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Http\Controllers\ArticleController;
use App\Domains\Seo\Http\Controllers\PageMetaController;
use App\Domains\Seo\Http\Controllers\SitemapController;
use App\Domains\Seo\Http\Controllers\StructuredDataController;
use App\Domains\Seo\Services\EloquentJobDataSource;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stream E - SEO & content (structured data, sitemaps, articles)
|--------------------------------------------------------------------------
| Owned by the SEO session. Registered under `api` middleware + `/api` prefix
| by App\Providers\RouteServiceProvider. See docs/BACKEND_PLAN.md §5 (Stream E)
| and docs/SEO.md for the full surface.
|
| Binding the JobDataSource here (not in a shared provider) keeps every SEO
| change inside files this stream owns - the parallel-safety contract (§3). The
| production reader is guarded, so it stays dormant until Stream A's tables land;
| tests swap in an in-memory source via the container.
*/

app()->bindIf(JobDataSource::class, EloquentJobDataSource::class);

Route::prefix('seo')->group(function () {

    // --- Blog / content (owned tables) ------------------------------------
    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('article-categories', [ArticleController::class, 'categories']);
    Route::get('articles/{slug}', [ArticleController::class, 'show']);

    // --- schema.org JSON-LD ----------------------------------------------
    Route::get('organization', [StructuredDataController::class, 'organization']);
    Route::get('jobs/{slug}/json-ld', [StructuredDataController::class, 'job']);

    // --- Per-page meta + JSON-LD bundles ----------------------------------
    Route::prefix('pages')->group(function () {
        Route::get('home', [PageMetaController::class, 'home']);
        Route::get('jobs', [PageMetaController::class, 'jobsIndex']);
        Route::get('blog', [PageMetaController::class, 'blogIndex']);
        Route::get('job/{slug}', [PageMetaController::class, 'job']);
        Route::get('company/{company}', [PageMetaController::class, 'company']);
        Route::get('hub/{hub}', [PageMetaController::class, 'hub']);
        Route::get('hub/{hub}/category/{category}', [PageMetaController::class, 'category']);
        Route::get('hub/{hub}/location/{location}', [PageMetaController::class, 'location']);
    });

    // --- Sitemaps, robots, llms (raw XML/text - not the JSON envelope) -----
    Route::get('sitemap.xml', [SitemapController::class, 'index']);
    Route::get('sitemap-articles.xml', [SitemapController::class, 'articles']);
    Route::get('sitemap-{hub}.xml', [SitemapController::class, 'hub']);
    Route::get('robots.txt', [SitemapController::class, 'robots']);
    Route::get('llms.txt', [SitemapController::class, 'llms']);
    // IndexNow ownership proof; the frontend serves this at /indexnow-key.txt.
    Route::get('indexnow-key.txt', [SitemapController::class, 'indexNowKey']);
});
