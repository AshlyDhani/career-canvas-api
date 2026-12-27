<?php

use App\Domains\Employer\Http\Controllers\ApplicationController;
use App\Domains\Employer\Http\Controllers\ApplicationNoteController;
use App\Domains\Employer\Http\Controllers\CompanyLinkController;
use App\Domains\Employer\Http\Controllers\ContactUnlockController;
use App\Domains\Employer\Http\Controllers\EmbedController;
use App\Domains\Employer\Http\Controllers\EmbedTokenController;
use App\Domains\Employer\Http\Controllers\EmployerProfileController;
use App\Domains\Employer\Http\Controllers\JobPostController;
use App\Domains\Employer\Http\Controllers\ScreeningQuestionController;
use App\Domains\Employer\Http\Controllers\UploadController;
use App\Domains\Employer\Http\Middleware\EmbedCors;
use App\Domains\Employer\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stream C - Employer (company profiles, job posts, applications, unlocks)
|--------------------------------------------------------------------------
| Owned by the Employer session. Registered under `api` middleware + `/api`
| prefix by App\Providers\RouteServiceProvider. See docs/BACKEND_PLAN.md
| §5 (Stream C) and §5.1 (embed widget).
|
| Role guards use the class-string EnsureRole middleware (no shared middleware
| registration). Admins pass every role check.
*/

// ── §5.1 PUBLIC embed endpoint ──────────────────────────────────────────────
// Unauthenticated, wildcard CORS (EmbedCors, this route only), rate-limited,
// edge-cacheable (Cache-Control + ETag handled in the controller). No PII.
Route::match(['get', 'options'], 'embed/employers/{embed_token}/jobs', [EmbedController::class, 'jobs'])
    ->middleware([EmbedCors::class, 'throttle:120,1'])
    ->name('embed.jobs');

// ── Employer dashboard (auth + employer role) ───────────────────────────────
Route::middleware(['auth:sanctum', EnsureRole::class.':employer'])->prefix('employer')->group(function () {
    // Company profile
    Route::post('uploads', [UploadController::class, 'store'])->middleware('throttle:30,1')->name('employer.uploads.store');
    Route::get('profile', [EmployerProfileController::class, 'show'])->name('employer.profile.show');
    Route::post('profile', [EmployerProfileController::class, 'store'])->name('employer.profile.store');
    Route::patch('profile', [EmployerProfileController::class, 'update'])->name('employer.profile.update');

    // Linking to a company that is already listed (CompanyClaims)
    Route::get('companies', [CompanyLinkController::class, 'companies'])->middleware('throttle:90,1,company-search')->name('employer.companies.search');
    Route::get('company-claim/outlook', [CompanyLinkController::class, 'outlook'])->middleware('throttle:90,1,company-search')->name('employer.company-claim.outlook');
    Route::post('company-claim', [CompanyLinkController::class, 'store'])->middleware('throttle:10,1,company-claim')->name('employer.company-claim.store');
    Route::post('company-claim/resend', [CompanyLinkController::class, 'resend'])->name('employer.company-claim.resend');
    Route::delete('company-claim', [CompanyLinkController::class, 'destroy'])->name('employer.company-claim.destroy');

    // Job posts
    Route::get('job-posts', [JobPostController::class, 'index'])->name('employer.job-posts.index');
    Route::post('job-posts', [JobPostController::class, 'store'])->name('employer.job-posts.store');
    Route::get('job-posts/{jobPost}', [JobPostController::class, 'show'])->name('employer.job-posts.show');
    Route::patch('job-posts/{jobPost}', [JobPostController::class, 'update'])->name('employer.job-posts.update');
    Route::delete('job-posts/{jobPost}', [JobPostController::class, 'destroy'])->name('employer.job-posts.destroy');
    Route::post('job-posts/{jobPost}/submit', [JobPostController::class, 'submit'])->name('employer.job-posts.submit');
    Route::post('job-posts/{jobPost}/close', [JobPostController::class, 'close'])->name('employer.job-posts.close');
    Route::post('job-posts/{jobPost}/renew', [JobPostController::class, 'renew'])->name('employer.job-posts.renew');

    // Screening questions (nested under a post)
    Route::get('job-posts/{jobPost}/screening-questions', [ScreeningQuestionController::class, 'index'])->name('employer.screening.index');
    Route::post('job-posts/{jobPost}/screening-questions', [ScreeningQuestionController::class, 'store'])->name('employer.screening.store');
    Route::delete('screening-questions/{screeningQuestion}', [ScreeningQuestionController::class, 'destroy'])->name('employer.screening.destroy');

    // Applications inbox
    Route::get('applications', [ApplicationController::class, 'index'])->name('employer.applications.index');
    Route::get('applications/{application}', [ApplicationController::class, 'show'])->name('employer.applications.show');
    Route::patch('applications/{application}/status', [ApplicationController::class, 'updateStatus'])->name('employer.applications.status');
    Route::post('applications/{application}/notes', [ApplicationNoteController::class, 'store'])->name('employer.applications.notes.store');

    // Contact-unlock (consent) - employer side (outgoing requests)
    Route::get('contact-unlocks', [ContactUnlockController::class, 'index'])->name('employer.unlocks.index');
    Route::post('contact-unlocks', [ContactUnlockController::class, 'store'])->name('employer.unlocks.store');

    // Embed widget management
    Route::get('embed', [EmbedTokenController::class, 'show'])->name('employer.embed.show');
    Route::post('embed/token', [EmbedTokenController::class, 'regenerate'])->name('employer.embed.regenerate');
    Route::delete('embed/token', [EmbedTokenController::class, 'revoke'])->name('employer.embed.revoke');
    Route::patch('embed/settings', [EmbedTokenController::class, 'updateSettings'])->name('employer.embed.settings');
});

// ── Admin approval transitions for employer posts (admin role) ───────────────
Route::middleware(['auth:sanctum', EnsureRole::class.':admin'])->prefix('employer')->group(function () {
    Route::post('job-posts/{jobPost}/approve', [JobPostController::class, 'approve'])->name('employer.job-posts.approve');
    Route::post('job-posts/{jobPost}/reject', [JobPostController::class, 'reject'])->name('employer.job-posts.reject');
});

// ── Candidate-side actions against direct posts (candidate role) ─────────────
Route::middleware(['auth:sanctum', EnsureRole::class.':candidate'])->group(function () {
    Route::post('job-posts/{jobPost}/apply', [ApplicationController::class, 'apply'])->name('employer.job-posts.apply');
    Route::get('candidate/job-post-applications', [ApplicationController::class, 'myApplications'])->name('employer.candidate.applications');
    Route::get('candidate/contact-unlocks', [ContactUnlockController::class, 'incoming'])->name('employer.candidate.unlocks.index');
    Route::post('candidate/contact-unlocks/{contactUnlockRequest}/respond', [ContactUnlockController::class, 'respond'])->name('employer.candidate.unlocks.respond');
});
