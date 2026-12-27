<?php

namespace App\Domains\Seo\Http\Middleware;

use App\Domains\Seo\Services\NotFoundLog;
use App\Domains\Seo\Services\Redirects;
use App\Domains\Seo\Support\SeoPath;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin's redirects, and the list of dead links.
 *
 * Runs on every request, before routing, so an address that no longer exists
 * can still be forwarded. A redirect an admin saved wins over the page at that
 * address. Afterwards, an answer of "not found" is counted for the Broken
 * links screen. The panels, the API and files are never touched, so a wrong
 * redirect cannot lock anyone out of the admin.
 */
class ApplyRedirects
{
    public function __construct(
        private readonly Redirects $redirects,
        private readonly NotFoundLog $notFound,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $path = SeoPath::normalize($request->getPathInfo());

        if (SeoPath::reserved($path)) {
            return $next($request);
        }

        $rule = $this->redirects->match($path);

        if ($rule !== null) {
            if ($rule['code'] === 410) {
                $this->redirects->hit($rule['id']);

                return response()->view('errors.404', [], 410);
            }

            $target = $this->target((string) $rule['to'], $request);

            // A rule that points at the address it is on would loop for ever.
            if ($target !== null && ! $this->loops($target, $path, $request)) {
                $this->redirects->hit($rule['id']);

                return redirect()->to($target, $rule['code'] === 302 ? 302 : 301);
            }
        }

        $response = $next($request);

        if ($response->getStatusCode() === 404) {
            $this->notFound->record($path, $request->headers->get('referer'));
        }

        return $response;
    }

    /** Does the target lead straight back to the address being asked for? */
    private function loops(string $target, string $path, Request $request): bool
    {
        $host = parse_url($target, PHP_URL_HOST);

        // The same path on another site is somewhere else.
        if (is_string($host) && strcasecmp($host, $request->getHost()) !== 0) {
            return false;
        }

        return SeoPath::normalize($target) === $path;
    }

    /** Where to send the visitor. A site address keeps the query string they came with. */
    private function target(string $to, Request $request): ?string
    {
        if ($to === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $to) === 1) {
            return $to;
        }

        $query = $request->getQueryString();

        return $query !== null && $query !== '' && ! str_contains($to, '?') ? $to.'?'.$query : $to;
    }
}
