<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| The frontend runs on Cloudflare (Pages) and calls this API cross-origin with
| a Bearer token — NOT cookies — so `supports_credentials` stays false.
|
| Allowed origins come from CORS_ALLOWED_ORIGINS in .env (comma-separated), so
| ops can add preview/production domains without a code change. Defaults cover
| local Vite dev.
|
*/

$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://localhost:3000')),
)));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $origins,

    // e.g. CORS_ALLOWED_ORIGINS_PATTERNS can be added here for *.pages.dev previews.
    'allowed_origins_patterns' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS_PATTERNS', '')),
    ))),

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Bearer-token auth, not cookie/session auth → no credentials on the wire.
    'supports_credentials' => false,

];
