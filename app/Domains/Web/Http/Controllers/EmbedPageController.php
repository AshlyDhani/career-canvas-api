<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Employer\Http\Controllers\EmbedController;
use App\Domains\Shared\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The embed widget, the two ways an employer can put their live jobs on their
 * own website:
 *
 *   /embed.js        a small loader script that renders the list in place
 *   /embed/{token}   the same list as a chrome-free page, for an <iframe>
 *
 * Both show exactly what the public embed API returns for the token
 * (GET /api/embed/employers/{token}/jobs), so they can never disagree with it.
 */
class EmbedPageController extends Controller
{
    private const THEMES = ['auto', 'light', 'dark'];

    /** Seconds a browser or CDN may reuse the iframe page (same as the API). */
    private const PAGE_CACHE_SECONDS = 300;

    /** Seconds the loader script may be reused. */
    private const SCRIPT_CACHE_SECONDS = 600;

    /** GET /embed/{token}?theme=auto|light|dark */
    public function show(Request $request, string $token): Response
    {
        $theme = $request->query('theme');
        $theme = is_string($theme) && in_array($theme, self::THEMES, true) ? $theme : 'auto';

        try {
            // A fresh request: the page must not inherit the visitor's ETag headers.
            $response = app(EmbedController::class)->jobs(Request::create('/'), $token);
        } catch (ModelNotFoundException) {
            // Unknown or revoked token. Still a bare page: it sits in an iframe.
            return response()->view('pages.embed.show', [
                'theme' => $theme, 'found' => false, 'company' => null, 'jobs' => [], 'poweredBy' => null,
            ], 404);
        }

        $payload = $response instanceof JsonResponse ? $response->getData(true) : [];
        $meta = $payload['meta'] ?? [];
        $posts = $payload['data'] ?? [];

        $jobs = array_map(fn (array $post) => [
            'title' => $post['title'],
            'location' => $post['location'] ?? null,
            'salary' => self::salaryText($post['salary'] ?? null),
            'featured' => (bool) ($post['is_featured'] ?? false),
            'badges' => array_map(
                fn (string $value) => Str::of($value)->replace('_', ' ')->title()->toString(),
                array_values(array_filter([$post['employment_type'] ?? null, $post['level'] ?? null, $post['mode'] ?? null])),
            ),
            'url' => ($post['apply_url'] ?? null) ?: url((string) (parse_url((string) ($post['page_url'] ?? ''), PHP_URL_PATH) ?: '/jobs/'.$post['slug'])),
        ], $posts);

        return response()
            ->view('pages.embed.show', [
                'theme' => $theme,
                'found' => true,
                'company' => $meta['company'] ?? null,
                'jobs' => $jobs,
                'poweredBy' => ($meta['branding'] ?? false) ? ($meta['powered_by'] ?? null) : null,
            ])
            ->header('Cache-Control', 'public, max-age='.self::PAGE_CACHE_SECONDS);
    }

    /** GET /embed.js */
    public function script(Request $request): Response
    {
        // The loader works out its own origin from its <script src>. This is the
        // fallback for the rare browser that cannot.
        $base = rtrim($request->root(), '/');

        return response(view('pages.embed.loader', ['base' => $base])->render(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age='.self::SCRIPT_CACHE_SECONDS,
            // The loader is safe to load from any origin.
            'Access-Control-Allow-Origin' => '*',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param  array{min: int|null, max: int|null, currency: string|null, period: string|null}|null  $salary */
    private static function salaryText(?array $salary): string
    {
        $min = $salary['min'] ?? null;
        $max = $salary['max'] ?? null;
        if ($min === null) {
            return '';
        }

        $currency = trim((string) ($salary['currency'] ?? ''));
        if ($max === null) {
            return trim('From '.$currency.' '.number_format((float) $min));
        }

        $period = $salary['period'] ?? null;

        return trim($currency.' '.number_format((float) $min).' - '.number_format((float) $max).($period ? ' / '.$period : ''));
    }
}
