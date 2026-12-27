<?php

use App\Domains\Seo\Http\Controllers\SitemapController;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Shared\Http\Controllers\EmailPreviewController;
use App\Domains\Social\Flyers\Http\FlyerController;
use App\Domains\Web\Http\Controllers\AppPageController;
use App\Domains\Web\Http\Controllers\BlogController;
use App\Domains\Web\Http\Controllers\BrowseController;
use App\Domains\Web\Http\Controllers\EmbedPageController;
use App\Domains\Web\Http\Controllers\HomeController;
use App\Domains\Web\Http\Controllers\JobsController;
use App\Domains\Web\Http\Controllers\PageController;
use App\Domains\Web\Http\Middleware\CachePublicPage;
use App\Domains\Web\Support\AppPages;
use App\Domains\Web\Support\LegacyCategory;
use App\Domains\Web\Support\MergedCompany;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Public website
|--------------------------------------------------------------------------
| Server-rendered pages over the same models the API uses. Every page here is
| identical for every visitor, so the group drops the session/cookie/CSRF
| middleware (no Set-Cookie, so a CDN can cache it) and adds a full-page cache.
| Forms on these pages post to the stateless /api endpoints.
*/

$stateless = [
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    ValidateCsrfToken::class,
];

Route::withoutMiddleware($stateless)->middleware(CachePublicPage::class)->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::get('jobs', [JobsController::class, 'index'])->name('jobs.index');
    // The old site-wide category and town pages: now the hub's own page.
    Route::get('jobs/category/{category}', [JobsController::class, 'legacyCategory']);
    Route::get('jobs/location/{location}', [JobsController::class, 'legacyLocation']);
    Route::get('jobs/{slug}', [JobsController::class, 'show'])->name('jobs.show');

    Route::get('categories', [BrowseController::class, 'categories'])->name('categories');
    Route::get('companies', [BrowseController::class, 'companies'])->name('companies.index');
    Route::get('companies/{company:slug}', [BrowseController::class, 'company'])->name('companies.show')
        // A company that was merged into another: its old address forwards.
        ->missing(fn (Request $request) => MergedCompany::redirect($request));

    Route::get('blog', [BlogController::class, 'index'])->name('blog.index');
    Route::get('blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

    // Application pages (employer portal, admin, CV pages): static shells whose
    // data comes from the API in the browser. See AppPages.
    foreach (AppPages::uris() as $uri) {
        Route::get($uri, AppPageController::class);
    }

    Route::get('faq', [PageController::class, 'faq'])->name('faq');
    Route::redirect('faqs', '/faq', 301);

    Route::get('about', [PageController::class, 'about'])->name('about');
    Route::get('contact', [PageController::class, 'contact'])->name('contact');
    Route::redirect('about-us', '/about', 301);
    Route::redirect('contact-us', '/contact', 301);

    Route::get('{policy}', [PageController::class, 'policy'])->whereIn('policy', ['privacy', 'terms', 'cookies'])->name('policy');

    // Crawler files, at the paths crawlers expect.
    Route::get('sitemap.xml', [SitemapController::class, 'index']);
    Route::get('sitemap-pages.xml', [SitemapController::class, 'pages']);
    Route::get('sitemap-articles.xml', [SitemapController::class, 'articles']);
    Route::get('sitemap-{hub}.xml', [SitemapController::class, 'hub'])->whereIn('hub', Hubs::slugs());
    Route::get('robots.txt', [SitemapController::class, 'robots']);
    Route::get('llms.txt', [SitemapController::class, 'llms']);
    Route::get('indexnow-key.txt', [SitemapController::class, 'indexNowKey']);
    Route::get('ads.txt', [PageController::class, 'adsTxt']);
    Route::get('feed.rss', [PageController::class, 'feed']);

    // Embed widget: the loader script and the chrome-free page employers put in
    // an <iframe>. They send their own cache headers (the page cache would drop
    // the script's CORS header), so the full-page cache is skipped.
    Route::withoutMiddleware(CachePublicPage::class)->group(function () {
        Route::get('embed.js', [EmbedPageController::class, 'script'])->name('embed.script');
        Route::get('embed/{token}', [EmbedPageController::class, 'show'])->name('embed.show');
    });

    // Hubs last: /zimbabwe, /remote, /cruise-ship and their category and town
    // pages. Each is the jobs listing with that filter applied (JobsController).
    Route::whereIn('hub', Hubs::slugs())->group(function () {
        Route::get('{hub}', [JobsController::class, 'hub'])->name('hub');
        Route::get('{hub}/category/{category:slug}', [JobsController::class, 'category'])->name('hub.category')
            ->missing(fn (Request $request) => LegacyCategory::redirect($request));
        Route::get('{hub}/location/{location:slug}', [JobsController::class, 'location'])->name('hub.location');
    });
});

// Local only: look at each email in the browser, filled with recent jobs. Never
// registered outside APP_ENV=local.
if (app()->environment('local')) {
    Route::get('_preview/email/{name?}', EmailPreviewController::class)->name('preview.email');
}

// Partner promotions (PromotionClickController), never cached. The first is
// where an affiliate or client link points: it counts the click, then sends the
// visitor on. The second is called by the page when a promotion has scrolled
// into view, and counts that; it comes from cached pages that carry no CSRF
// token, and all it can do is add one to a counter.
Route::get('go/{promotion}', [App\Domains\Web\Http\Controllers\PromotionClickController::class, 'go'])
    ->whereNumber('promotion')
    ->withoutMiddleware($stateless)
    ->middleware('throttle:60,1')
    ->name('promotion.go');
Route::post('go/{promotion}/seen', [App\Domains\Web\Http\Controllers\PromotionClickController::class, 'seen'])
    ->whereNumber('promotion')
    ->withoutMiddleware($stateless)
    ->middleware('throttle:240,1')
    ->name('promotion.seen');

// The link in the "confirm your work email" message an employer gets when they
// say a listed company is theirs (CompanyClaims). Signed, one person's page,
// so it is never cached.
Route::get('employer/company-claim/{profile}/{key}', App\Domains\Web\Http\Controllers\CompanyClaimController::class)
    ->whereNumber('profile')
    ->withoutMiddleware($stateless)
    ->middleware('throttle:30,1')
    ->name('employer.claim.confirm');

// Job flyers for social media (app/Domains/Social/Flyers): an image, made on
// first request and then served from disk, so it stays out of the page cache.
Route::get('flyers/{slug}.png', FlyerController::class)
    ->where('slug', '[A-Za-z0-9][A-Za-z0-9\-_]*')
    ->withoutMiddleware($stateless)
    ->middleware('throttle:90,1')
    ->name('flyers.show');

// One sign-in for the public site (API token in the browser) and the panels
// (/admin, /recruit, /account, a normal session). See PanelSessionController.
// enter and leave are posted from cached pages that carry no CSRF token; the
// controller checks the request's origin instead.
Route::post('panel/enter', [App\Domains\Web\Http\Controllers\PanelSessionController::class, 'enter'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->middleware('throttle:30,1')
    ->name('panel.enter');
Route::post('panel/leave', [App\Domains\Web\Http\Controllers\PanelSessionController::class, 'leave'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('panel.leave');
Route::post('panel/site-session', [App\Domains\Web\Http\Controllers\PanelSessionController::class, 'siteSession'])
    ->middleware('throttle:30,1')
    ->name('panel.site-session');
Route::get('signed-out', [App\Domains\Web\Http\Controllers\PanelSessionController::class, 'signedOut'])
    ->withoutMiddleware($stateless)
    ->name('signed-out');
