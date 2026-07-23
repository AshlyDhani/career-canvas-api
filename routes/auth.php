<?php

use App\Domains\Shared\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Shared auth routes (Session 0 / Foundation)
|--------------------------------------------------------------------------
| Registered under the `api` middleware + `/api` prefix by RouteServiceProvider.
| Owned by Session 0. Other streams must not edit this file.
*/

Route::post('auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:6,1');

Route::post('auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
});
