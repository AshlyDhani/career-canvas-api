<?php

use App\Domains\AutoApply\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Auto apply: the "read it and send" page
|--------------------------------------------------------------------------
| Reached from the email a job seeker gets when an application is waiting.
| Registered by AutoApplyServiceProvider under the `web` group. Every address
| is signed (ReviewController::link) and nothing here is cached or indexed.
*/

Route::middleware(['signed', 'throttle:60,1'])->prefix('auto-apply')->name('auto-apply.')->group(function () {
    Route::get('{application}', [ReviewController::class, 'show'])->whereNumber('application')->name('review');
    Route::get('{application}/{which}.pdf', [ReviewController::class, 'pdf'])->whereNumber('application')->whereIn('which', ['cover-letter', 'cv'])->name('pdf');
    Route::post('{application}/send', [ReviewController::class, 'send'])->whereNumber('application')->name('send');
    Route::post('{application}/skip', [ReviewController::class, 'skip'])->whereNumber('application')->name('skip');
});
