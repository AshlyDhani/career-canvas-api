<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Models\SeoPage;
use App\Domains\Seo\Support\SeoPath;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Per-page search settings an admin saved (seo_pages), laid over the head a
 * page built for itself.
 *
 * The layout calls apply() on every page, so this is the one place an override
 * takes effect, whichever controller made the page. A page is matched by its
 * canonical address: /jobs and /zimbabwe share one, page 2 of a list shares
 * its first page's, and a search or filter page (no canonical) is never
 * touched. The rows are read once and cached.
 */
class PageOverrides
{
    public const CACHE_KEY = 'seo.pages.v1';

    public const NOINDEX = 'noindex, follow';

    /** @var array<string, array{title: ?string, description: ?string, image: ?string, noindex: bool}>|null */
    private ?array $map = null;

    /**
     * Every override, keyed by path. Never throws: before the table exists or
     * with the database down there are simply none.
     *
     * @return array<string, array{title: ?string, description: ?string, image: ?string, noindex: bool}>
     */
    public function all(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return $this->map = $cached;
            }

            $map = [];
            foreach (SeoPage::query()->get(['path', 'title', 'description', 'image_url', 'noindex']) as $page) {
                if ($page->isEmpty()) {
                    continue;
                }

                $map[$page->path] = [
                    'title' => filled($page->title) ? trim((string) $page->title) : null,
                    'description' => filled($page->description) ? trim((string) $page->description) : null,
                    'image' => filled($page->image_url) ? trim((string) $page->image_url) : null,
                    'noindex' => (bool) $page->noindex,
                ];
            }

            Cache::forever(self::CACHE_KEY, $map);

            return $this->map = $map;
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array{title: ?string, description: ?string, image: ?string, noindex: bool}|null */
    public function for(string $path): ?array
    {
        return $this->all()[SeoPage::keyFor($path)] ?? null;
    }

    /** Has an admin hidden this page (a path or a full address) from search engines? */
    public function hidden(string $urlOrPath): bool
    {
        return (bool) ($this->for(SeoPath::fromUrl($urlOrPath)[0])['noindex'] ?? false);
    }

    /**
     * Lay the page's override over its head bundle ({ meta, json_ld }).
     *
     * @param  array<string, mixed>  $seo
     * @return array<string, mixed>
     */
    public function apply(array $seo): array
    {
        $canonical = $seo['meta']['canonical'] ?? null;

        if (! is_string($canonical) || $canonical === '' || $this->all() === []) {
            return $seo;
        }

        [$path, $number] = SeoPath::fromUrl($canonical);
        $override = $this->for($path);

        if ($override === null) {
            return $seo;
        }

        $meta = $seo['meta'];

        if ($override['title'] !== null) {
            $title = $this->fullTitle($override['title'], $number);
            $meta['title'] = $title;
            $meta['open_graph']['og:title'] = $title;
            $meta['twitter']['twitter:title'] = $title;
        }

        if ($override['description'] !== null) {
            $meta['description'] = $override['description'];
            $meta['open_graph']['og:description'] = $override['description'];
            $meta['twitter']['twitter:description'] = $override['description'];
        }

        if ($override['image'] !== null) {
            $meta['open_graph']['og:image'] = $override['image'];
            $meta['twitter']['twitter:image'] = $override['image'];
            $meta['twitter']['twitter:card'] = 'summary_large_image';
        }

        if ($override['noindex']) {
            // A hidden page names no canonical, so the two never contradict.
            $meta['robots'] = self::NOINDEX;
            $meta['canonical'] = null;
        }

        $seo['meta'] = $meta;

        return $seo;
    }

    /**
     * The title as it goes in the page: the admin's words, the page number on
     * later pages of a list, and the site name unless they already wrote it.
     */
    public function fullTitle(string $title, int $number = 1): string
    {
        $site = (string) config('seo.site.name');

        if ($number > 1) {
            $title .= " - Page {$number}";
        }

        return $site === '' || stripos($title, $site) !== false ? $title : $title.' | '.$site;
    }

    /** Drop the cached rows; the next read asks the database. */
    public function forget(): void
    {
        $this->map = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** An override was saved or removed: public pages and sitemaps must show it. */
    public function changed(): void
    {
        $this->forget();
        app(SeoCaches::class)->flush();
    }
}
