<?php

use App\Domains\Admin\Http\Middleware\EnsureRole;
use App\Domains\Monetization\Http\Controllers\AdPlacementController;
use App\Domains\Monetization\Http\Controllers\ContactAccessController;
use App\Domains\Monetization\Http\Controllers\CreditController;
use App\Domains\Monetization\Http\Controllers\FeaturedPlacementController;
use App\Domains\Monetization\Http\Controllers\MonetizationController;
use App\Domains\Monetization\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stream D — Monetization (Module 10)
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

// ── Any authenticated user — the manual payment workflow (payer side) ────────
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
