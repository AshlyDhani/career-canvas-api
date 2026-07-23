<?php

use App\Domains\Candidate\Http\Controllers\ApplicationTrackerController;
use App\Domains\Candidate\Http\Controllers\CandidateProfileController;
use App\Domains\Candidate\Http\Controllers\CvController;
use App\Domains\Candidate\Http\Controllers\CvSectionController;
use App\Domains\Candidate\Http\Controllers\CvTemplateController;
use App\Domains\Candidate\Http\Controllers\DocumentController;
use App\Domains\Candidate\Http\Controllers\JobAlertController;
use App\Domains\Candidate\Http\Controllers\SavedJobController;
use App\Domains\Candidate\Http\Middleware\EnsureCandidate;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stream B — Candidate (profiles, CVs, documents, saved jobs, tracker, alerts)
|--------------------------------------------------------------------------
| Owned by the Candidate session. Registered under `api` middleware + `/api`
| prefix by App\Providers\RouteServiceProvider — e.g. Route::get('candidate/profile')
| answers at GET /api/candidate/profile. See docs/BACKEND_PLAN.md §5 (Stream B)
| and docs/CANDIDATE_API.md.
|
| EnsureCandidate is referenced by FQCN so no alias is registered in the shared
| bootstrap/app.php (parallel-safety, §3).
*/

Route::middleware('auth:sanctum')->prefix('candidate')->group(function () {
    // The CV preview is intentionally role-agnostic: an employer (Stream C, via
    // consent) or the owner may view it. Visibility masking is enforced in the
    // controller + PublicCvResource, not by role.
    Route::get('cvs/{cv}/preview', [CvController::class, 'preview']);

    // Everything else is candidate-owner only.
    Route::middleware(EnsureCandidate::class)->group(function () {
        // Profile (Module 3)
        Route::get('profile', [CandidateProfileController::class, 'show']);
        Route::put('profile', [CandidateProfileController::class, 'update']);

        // CV templates + builder (Module 4)
        Route::get('cv-templates', [CvTemplateController::class, 'index']);

        Route::get('cvs', [CvController::class, 'index']);
        Route::post('cvs', [CvController::class, 'store']);
        Route::get('cvs/{cv}', [CvController::class, 'show']);
        Route::put('cvs/{cv}', [CvController::class, 'update']);
        Route::delete('cvs/{cv}', [CvController::class, 'destroy']);
        Route::get('cvs/{cv}/download', [CvController::class, 'download']);

        // CV sections (step builder). `reorder` is declared before the
        // {section} route so it is not swallowed by the wildcard.
        Route::post('cvs/{cv}/sections', [CvSectionController::class, 'store']);
        Route::put('cvs/{cv}/sections/reorder', [CvSectionController::class, 'reorder']);
        Route::put('cvs/{cv}/sections/{section}', [CvSectionController::class, 'update']);
        Route::delete('cvs/{cv}/sections/{section}', [CvSectionController::class, 'destroy']);

        // Documents — private disk (Module 3)
        Route::get('documents', [DocumentController::class, 'index']);
        Route::post('documents', [DocumentController::class, 'store']);
        Route::get('documents/{document}/download', [DocumentController::class, 'download']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);

        // Saved jobs (Module 5)
        Route::get('saved-jobs', [SavedJobController::class, 'index']);
        Route::post('saved-jobs', [SavedJobController::class, 'store']);
        Route::delete('saved-jobs/{savedJob}', [SavedJobController::class, 'destroy']);

        // Application tracker (Module 5)
        Route::get('applications', [ApplicationTrackerController::class, 'index']);
        Route::post('applications', [ApplicationTrackerController::class, 'store']);
        Route::put('applications/{application}', [ApplicationTrackerController::class, 'update']);
        Route::delete('applications/{application}', [ApplicationTrackerController::class, 'destroy']);

        // Per-hub job alerts (Module 5)
        Route::get('job-alerts', [JobAlertController::class, 'index']);
        Route::post('job-alerts', [JobAlertController::class, 'store']);
        Route::put('job-alerts/{alert}', [JobAlertController::class, 'update']);
        Route::delete('job-alerts/{alert}', [JobAlertController::class, 'destroy']);
    });
});
