<?php

namespace App\Domains\Seo\Support;

/**
 * Builds absolute PUBLIC-FRONTEND URLs for canonical tags, OpenGraph, sitemaps
 * and JSON-LD. Crawlers index the frontend routes, not this API, so every SEO
 * URL is anchored to config('seo.frontend_url').
 *
 * Route shapes mirror the frontend router (src/routes/*): /jobs, /jobs/{slug},
 * /categories, /blog/{slug}, and hub-scoped facet pages under /{hub}/...
 */
final class SiteUrl
{
    public static function base(): string
    {
        return rtrim((string) config('seo.frontend_url'), '/');
    }

    /**
     * Join a path onto the frontend base. Accepts '/jobs' or 'jobs'.
     */
    public static function to(string $path = '/'): string
    {
        $path = '/'.ltrim($path, '/');

        return self::base().($path === '/' ? '' : rtrim($path, '/'));
    }

    public static function home(): string
    {
        return self::base().'/';
    }

    public static function jobs(): string
    {
        return self::to('/jobs');
    }

    public static function job(string $slug): string
    {
        return self::to('/jobs/'.$slug);
    }

    public static function hub(string $hubSlug): string
    {
        return self::to('/'.$hubSlug);
    }

    public static function category(string $hubSlug, string $categorySlug): string
    {
        return self::to('/'.$hubSlug.'/category/'.$categorySlug);
    }

    public static function location(string $hubSlug, string $locationSlug): string
    {
        return self::to('/'.$hubSlug.'/location/'.$locationSlug);
    }

    /** The old site-wide category URL. It now redirects to the local hub's page: link to category() instead. */
    public static function jobsCategory(string $categorySlug): string
    {
        return self::to('/jobs/category/'.$categorySlug);
    }

    /** The old site-wide town URL. It now redirects to the hub's page: link to location() instead. */
    public static function jobsLocation(string $locationSlug): string
    {
        return self::to('/jobs/location/'.$locationSlug);
    }

    /**
     * True when this app is itself the public site (the Blade website in
     * app/Domains/Web), i.e. seo.frontend_url and app.url share a host. While
     * a separate frontend still fronts the API, pages only the Blade site has
     * must stay out of the sitemap.
     */
    public static function isServedByThisApp(): bool
    {
        $site = parse_url(self::base(), PHP_URL_HOST);
        $app = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($site) && is_string($app) && strcasecmp($site, $app) === 0;
    }

    public static function company(string $companySlug): string
    {
        return self::to('/companies/'.$companySlug);
    }

    public static function blog(): string
    {
        return self::to('/blog');
    }

    public static function article(string $slug): string
    {
        return self::to('/blog/'.$slug);
    }
}
