<?php

use Illuminate\Support\Facades\Route;

/*
| This is an API-only backend. The root path returns a tiny JSON index instead
| of the Laravel welcome page; all real endpoints live under /api/* (see
| routes/auth.php and the per-domain route files). Health check: GET /up.
*/

Route::get('/', function () {
    return response()->json([
        'name' => config('app.name'),
        'status' => 'ok',
        'api' => url('/api'),
        'health' => url('/up'),
        'docs' => 'https://github.com/AshlyDhani/career-canvas-api/blob/main/docs/API.md',
    ]);
});
