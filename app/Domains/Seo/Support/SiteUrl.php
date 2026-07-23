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
