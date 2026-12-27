<?php

use App\Domains\Advertising\Http\Controllers\AdvertisePageController;
use App\Domains\Advertising\Http\Controllers\BookingController;
use App\Domains\Web\Http\Middleware\CachePublicPage;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Client advertising
|--------------------------------------------------------------------------
| Loaded by App\Domains\Advertising\Providers\AdvertisingServiceProvider.
| The advertiser's own area (/advertiser) is a Filament panel, registered by
| App\Providers\Filament\AdvertiserPanelProvider.
*/

// The two public pages. Like every public page they are the same for every
// visitor, so they carry no session or cookie (see routes/web.php).
Route::middleware('web')
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
    ])
    ->group(function () {
        Route::get('advertise', [AdvertisePageController::class, 'index'])
            ->middleware(CachePublicPage::class)
            ->name('advertise');

        // One address per booking: kept out of the page cache.
        Route::get('advertise/booking/{token}', [AdvertisePageController::class, 'booking'])
            ->where('token', '[A-Za-z0-9]+')
            ->name('advertise.booking');
    });

// The booking API. "partner", not "advert", in the paths: see BookingController.
Route::middleware('api')->prefix('api')->group(function () {
    Route::post('partner-bookings', [BookingController::class, 'store'])
        ->middleware('throttle:8,1')
        ->name('advertising.bookings.store');
    Route::get('partner-bookings/{token}', [BookingController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('advertising.bookings.show');
    Route::post('partner-bookings/{token}/pay', [BookingController::class, 'pay'])
        ->middleware('throttle:8,1')
        ->name('advertising.bookings.pay');
    // Signed by Paynow, so it needs no other guard.
    Route::post('partner-bookings/{token}/paynow-callback', [BookingController::class, 'callback'])
        ->name('advertising.bookings.callback');
});
