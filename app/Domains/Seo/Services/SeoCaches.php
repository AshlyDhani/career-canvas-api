<?php

namespace App\Domains\Seo\Services;

use App\Domains\Admin\Services\PageCache;
use App\Domains\Seo\Support\Hubs;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * What has to be thrown away when an SEO setting changes, so the site shows
 * the change at once: the rendered public pages and the generated sitemaps.
 */
class SeoCaches
{
    public function __construct(private readonly PageCache $pages) {}

    public function flush(): void
    {
        $this->pages->flush();

        try {
            foreach (['index', 'pages', 'articles', 'llms', ...array_map(fn (string $hub) => "hub:{$hub}", Hubs::slugs())] as $key) {
                Cache::forget("seo:sitemap:{$key}");
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
