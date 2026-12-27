<?php

namespace App\Domains\Web\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Full-page cache for the public, anonymous pages.
 *
 * Every public page is the same for every visitor (no session, no cookies), so
 * the rendered HTML is stored on disk and replayed until it ages out. A hit
 * skips the controller, the database and Blade entirely. The same lifetime is
 * sent as Cache-Control so a CDN in front (Cloudflare) can hold it too.
 */
class CachePublicPage
{
    public function handle(Request $request, Closure $next): Response
    {
        $ttl = (int) config('site.page_cache_ttl', 0);

        if ($ttl <= 0 || ! $request->isMethod('GET') || strlen($request->getRequestUri()) > 600) {
            return $next($request);
        }

        $store = Cache::store('file');
        $key = 'page:'.sha1($request->getHost().'|'.$request->getRequestUri());

        if (is_array($hit = $store->get($key))) {
            return response($hit['body'], 200, $hit['headers'] + ['X-Page-Cache' => 'HIT']);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 200 && is_string($response->getContent())) {
            $headers = [
                'Content-Type' => $response->headers->get('Content-Type', 'text/html; charset=UTF-8'),
                'Cache-Control' => "public, max-age={$ttl}, s-maxage={$ttl}",
            ];
            $store->put($key, ['body' => $response->getContent(), 'headers' => $headers], $ttl);
            $response->headers->add($headers + ['X-Page-Cache' => 'MISS']);
        }

        return $response;
    }
}
