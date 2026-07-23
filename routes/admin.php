<?php

use App\Domains\Admin\Http\Controllers\AdPlacementController;
use App\Domains\Admin\Http\Controllers\AnalyticsController;
use App\Domains\Admin\Http\Controllers\ApprovalController;
use App\Domains\Admin\Http\Controllers\CreditController;
use App\Domains\Admin\Http\Controllers\FeaturedPlacementController;
use App\Domains\Admin\Http\Controllers\JobReportController;
use App\Domains\Admin\Http\Controllers\ModerationController;
use App\Domains\Admin\Http\Controllers\PaymentController;
use App\Domains\Admin\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stream D — Admin & Trust (Modules 12, 13)
|--------------------------------------------------------------------------
| Owned by the Monetization/Admin/Trust session. Registered under `api`
| middleware + `/api` prefix by App\Providers\RouteServiceProvider.
| See docs/BACKEND_PLAN.md §5 (Stream D) and docs/MONETIZATION_API.md.
*/

// ── Public Trust & Safety + analytics beacon ─────────────────────────────────
// Report a suspicious job (anyone). Rate-limited to blunt abuse.
Route::post('job-reports', [JobReportController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('admin.job-reports.store');

// Public analytics tracking beacon (allow-listed event types, rate-limited).
Route::post('analytics/events', [AnalyticsController::class, 'track'])
    ->middleware('throttle:120,1')
    ->name('admin.analytics.track');

// ── Admin console (admin role) ───────────────────────────────────────────────
Route::middleware(['auth:sanctum', EnsureRole::class.':admin'])->prefix('admin')->group(function () {
    // Manual payment confirmation.
    Route::get('payments', [PaymentController::class, 'index'])->name('admin.payments.index');
    Route::post('payments/{payment}/confirm', [PaymentController::class, 'confirm'])->name('admin.payments.confirm');
    Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->name('admin.payments.reject');

    // Employer verification approvals.
    Route::get('employers', [ApprovalController::class, 'employers'])->name('admin.employers.index');
    Route::post('employers/{employerProfile}/approve', [ApprovalController::class, 'approveEmployer'])->name('admin.employers.approve');
    Route::post('employers/{employerProfile}/reject', [ApprovalController::class, 'rejectEmployer'])->name('admin.employers.reject');

    // Direct job-post approvals.
    Route::get('jobs', [ApprovalController::class, 'jobs'])->name('admin.jobs.index');
    Route::post('jobs/{jobPost}/approve', [ApprovalController::class, 'approveJob'])->name('admin.jobs.approve');
    Route::post('jobs/{jobPost}/reject', [ApprovalController::class, 'rejectJob'])->name('admin.jobs.reject');

    // Moderation queue.
    Route::get('moderation', [ModerationController::class, 'index'])->name('admin.moderation.index');
    Route::post('moderation/{moderationItem}/resolve', [ModerationController::class, 'resolve'])->name('admin.moderation.resolve');

    // Reported jobs.
    Route::get('job-reports', [JobReportController::class, 'index'])->name('admin.job-reports.index');
    Route::post('job-reports/{jobReport}/review', [JobReportController::class, 'review'])->name('admin.job-reports.review');

    // Ad inventory management.
    Route::get('ad-placements', [AdPlacementController::class, 'index'])->name('admin.ads.index');
    Route::post('ad-placements', [AdPlacementController::class, 'store'])->name('admin.ads.store');
    Route::patch('ad-placements/{adPlacement}', [AdPlacementController::class, 'update'])->name('admin.ads.update');
    Route::delete('ad-placements/{adPlacement}', [AdPlacementController::class, 'destroy'])->name('admin.ads.destroy');

    // Featured / sponsored management.
    Route::get('featured-placements', [FeaturedPlacementController::class, 'index'])->name('admin.featured.index');
    Route::post('featured-placements', [FeaturedPlacementController::class, 'store'])->name('admin.featured.store');
    Route::post('featured-placements/{featuredPlacement}/cancel', [FeaturedPlacementController::class, 'cancel'])->name('admin.featured.cancel');

    // Hub-segmented analytics summary.
    Route::get('analytics', [AnalyticsController::class, 'summary'])->name('admin.analytics.summary');

    // Complimentary credit grants.
    Route::post('credits/grant', [CreditController::class, 'grant'])->name('admin.credits.grant');
});
