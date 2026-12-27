<?php

use App\Domains\Admin\Http\Middleware\EnsureRole;
use App\Domains\Monetization\Http\Controllers\AdPlacementController;
use App\Domains\Monetization\Http\Controllers\ContactAccessController;
use App\Domains\Monetization\Http\Controllers\CreditController;
use App\Domains\Monetization\Http\Controllers\CvOrderController;
use App\Domains\Monetization\Http\Controllers\FeaturedPlacementController;
use App\Domains\Monetization\Http\Controllers\JobBoostController;
use App\Domains\Monetization\Http\Controllers\MonetizationController;
use App\Domains\Monetization\Http\Controllers\PaymentController;
use App\Domains\Shared\Http\Controllers\SubscriberController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stream D - Monetization (Module 10)
|--------------------------------------------------------------------------
| Owned by the Monetization/Admin/Trust session. Registered under `api`
| middleware + `/api` prefix by App\Providers\RouteServiceProvider.
| See docs/BACKEND_PLAN.md §5 (Stream D) and docs/MONETIZATION_API.md.
|
| Role guards use the class-string EnsureRole middleware (Stream-D-owned copy)
| so nothing touches shared middleware registration. Admins pass every check.
*/

// ── Public reads ─────────────────────────────────────────────────────────────
Route::get('monetization/pricing', [MonetizationController::class, 'pricing'])->name('monetization.pricing');
Route::get('ad-placements', [AdPlacementController::class, 'index'])->name('monetization.ads.index');
Route::get('featured-placements', [FeaturedPlacementController::class, 'index'])->name('monetization.featured.index');

// Public lead capture for the paid CV-writing service (throttled).
Route::post('cv-writing-leads', [MonetizationController::class, 'storeCvWritingLead'])
    ->middleware('throttle:20,1')
    ->name('monetization.cv-writing-lead');

// Paid CV-writing packages, settled through Paynow (guest checkout).
Route::post('cv-orders', [CvOrderController::class, 'store'])->middleware('throttle:10,1')->name('monetization.cv-orders.store');
Route::get('cv-orders/{token}', [CvOrderController::class, 'show'])->middleware('throttle:60,1')->name('monetization.cv-orders.show');
Route::post('cv-orders/{token}/paynow-callback', [CvOrderController::class, 'callback'])->name('monetization.cv-orders.callback');

// Paid job boosts (Paynow). The callback is public (signed by Paynow); the rest are employer-only.
Route::post('boosts/{token}/paynow-callback', [JobBoostController::class, 'callback'])->name('monetization.boosts.callback');
Route::middleware(['auth:sanctum', EnsureRole::class.':employer'])->prefix('employer')->group(function () {
    Route::get('boost-options', [JobBoostController::class, 'options'])->name('monetization.boosts.options');
    Route::post('job-posts/{jobPost}/boost', [JobBoostController::class, 'store'])->name('monetization.boosts.store');
    Route::get('boosts/{token}', [JobBoostController::class, 'show'])->name('monetization.boosts.show');
});

// Public job alerts (email + WhatsApp). The token from a message's links is the
// only credential for the three {token} routes.
Route::post('subscribers', [SubscriberController::class, 'store'])->middleware('throttle:10,1')->name('subscribers.store');
// Links in digests sent before the manage page existed.
Route::get('subscribers/unsubscribe/{token}', [SubscriberController::class, 'unsubscribe'])->name('subscribers.unsubscribe');
Route::middleware('throttle:30,1')->group(function () {
    Route::get('subscribers/{token}', [SubscriberController::class, 'show'])->name('subscribers.show');
    Route::patch('subscribers/{token}', [SubscriberController::class, 'update'])->name('subscribers.update');
    Route::post('subscribers/{token}/unsubscribe', [SubscriberController::class, 'unsubscribe'])->name('subscribers.unsubscribe.post');
});

// ── Any authenticated user - the manual payment workflow (payer side) ────────
Route::middleware('auth:sanctum')->group(function () {
    Route::get('payments', [PaymentController::class, 'index'])->name('monetization.payments.index');
    Route::post('payments', [PaymentController::class, 'store'])->name('monetization.payments.store');
    Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('monetization.payments.show');

    // Premium CV templates the user has unlocked via a confirmed payment.
    Route::get('me/premium-templates', [MonetizationController::class, 'premiumTemplates'])->name('monetization.premium-templates');
});

// ── Employer wallet, featuring, and contact-access purchases ──────────────────
Route::middleware(['auth:sanctum', EnsureRole::class.':employer'])->prefix('employer')->group(function () {
    Route::get('credits', [CreditController::class, 'balance'])->name('monetization.credits.balance');
    Route::get('credits/ledger', [CreditController::class, 'ledger'])->name('monetization.credits.ledger');

    Route::post('featured-placements', [FeaturedPlacementController::class, 'store'])->name('monetization.employer.featured.store');

    Route::get('contact-access', [ContactAccessController::class, 'index'])->name('monetization.contact-access.index');
    Route::post('contact-access', [ContactAccessController::class, 'store'])->name('monetization.contact-access.store');
});
