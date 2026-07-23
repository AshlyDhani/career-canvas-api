<?php

namespace App\Domains\Employer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Wildcard CORS for the §5.1 public embed endpoint ONLY.
 *
 * The rest of the API keeps the strict origin allow-list in config/cors.php.
 * This middleware is attached solely to the embed route group in
 * routes/employer.php, so wildcard access never leaks to authenticated routes.
 *
 * The endpoint is deliberately CORS "simple-request" friendly: the §5.1
 * embed.js widget calls it with a plain `fetch(url)` GET (no author-set
 * headers), which browsers do NOT preflight. Such a request receives
 * `Access-Control-Allow-Origin: *` on the actual response below, so the widget
 * works when embedded on ANY origin — which is the whole point of §5.1.
 *
 * (True preflights — OPTIONS carrying Access-Control-Request-Method — are
 * answered by the framework's global CORS layer against the strict allow-list;
 * the embed widget never triggers one. Keeping wildcard handling here, on the
 * route only, avoids widening CORS for the authenticated API surface.)
 */
class EmbedCors
{
    public function handle(Request $request, Closure $next): Response
    {
        // Answer a bare OPTIONS (e.g. a manual probe) without hitting the controller.
        $response = $request->getMethod() === 'OPTIONS'
            ? response('', 204)
            : $next($request);

        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, HEAD, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', '*');
        $response->headers->set('Access-Control-Max-Age', '86400');
        $response->headers->set('Vary', 'Origin');

        return $response;
    }
}
