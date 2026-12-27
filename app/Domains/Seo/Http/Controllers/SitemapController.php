<?php

namespace App\Domains\Seo\Http\Controllers;

use App\Domains\Seo\Services\SitemapService;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Shared\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves the XML sitemaps, robots.txt and llms.txt (Stream E DoD).
 *
 * These endpoints intentionally return raw XML / text, NOT the JSON envelope -
 * crawlers require the native formats. Every other SEO endpoint uses the
 * envelope; this is the one documented exception (see docs/SEO.md).
 */
class SitemapController extends Controller
{
    public function __construct(private readonly SitemapService $sitemaps) {}

    public function index(): Response
    {
        return $this->xml($this->cached('sitemap:index', fn () => $this->sitemaps->index()));
    }

    public function hub(string $hub): Response
    {
        if (! Hubs::exists($hub)) {
            throw new NotFoundHttpException('Unknown hub.');
        }

        return $this->xml($this->cached("sitemap:hub:{$hub}", fn () => $this->sitemaps->hub($hub)));
    }

    public function pages(): Response
    {
        return $this->xml($this->cached('sitemap:pages', fn () => $this->sitemaps->pages()));
    }

    public function articles(): Response
    {
        return $this->xml($this->cached('sitemap:articles', fn () => $this->sitemaps->articles()));
    }

    public function robots(): Response
    {
        return $this->text($this->sitemaps->robotsTxt());
    }

    public function llms(): Response
    {
        return $this->text($this->cached('sitemap:llms', fn () => $this->sitemaps->llmsTxt()));
    }

    /** IndexNow ownership proof: the key, as plain text. 404 until configured. */
    public function indexNowKey(): Response
    {
        $key = (string) config('seo.indexing.indexnow_key');
        if ($key === '') {
            throw new NotFoundHttpException;
        }

        return $this->text($key);
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function text(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @param  callable(): string  $build
     */
    private function cached(string $key, callable $build): string
    {
        $ttl = (int) config('seo.sitemap.cache_ttl', 0);

        return $ttl > 0 ? Cache::remember("seo:{$key}", $ttl, $build) : $build();
    }
}
