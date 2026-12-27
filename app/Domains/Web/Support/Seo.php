<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Support\SiteUrl;

/**
 * Head bundles for pages MetaService has no dedicated method for. Same shape as
 * MetaService output ({ meta, json_ld }) so the layout renders both alike.
 */
final class Seo
{
    public const NOINDEX = 'noindex, follow';

    /**
     * @param  array<string, mixed>  $meta  a MetaService result
     * @param  list<array<string, mixed>>  $jsonLd
     * @return array{meta: array<string, mixed>, json_ld: list<array<string, mixed>>}
     */
    public static function bundle(array $meta, array $jsonLd = []): array
    {
        return ['meta' => $meta, 'json_ld' => array_values(array_filter($jsonLd))];
    }

    /**
     * @param  list<array<string, mixed>>  $jsonLd
     * @return array{meta: array<string, mixed>, json_ld: list<array<string, mixed>>}
     */
    public static function page(
        string $title,
        string $description,
        string $path,
        array $jsonLd = [],
        string $robots = 'index, follow',
        string $type = 'website',
    ): array {
        $site = config('seo.site');
        $title = $title.' | '.$site['name'];
        $canonical = $path === '/' ? SiteUrl::home() : SiteUrl::to($path);
        $image = $site['default_image'] ?: null;

        return self::bundle([
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $robots,
            'keywords' => [],
            'open_graph' => array_filter([
                'og:type' => $type,
                'og:site_name' => $site['name'],
                'og:title' => $title,
                'og:description' => $description,
                'og:url' => $canonical,
                'og:locale' => $site['locale'],
                'og:image' => $image,
            ]),
            'twitter' => array_filter([
                'twitter:card' => $image ? 'summary_large_image' : 'summary',
                'twitter:site' => $site['twitter'],
                'twitter:title' => $title,
                'twitter:description' => $description,
                'twitter:image' => $image,
            ]),
        ], $jsonLd);
    }

    /**
     * schema.org ItemList of job URLs for a listing page.
     *
     * @param  iterable<Job>  $jobs
     * @return array<string, mixed>|null
     */
    public static function jobList(iterable $jobs, string $name): ?array
    {
        $items = [];
        foreach ($jobs as $job) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => count($items) + 1,
                'url' => SiteUrl::job($job->slug),
                'name' => $job->title,
            ];
        }

        return $items === [] ? null : [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => $name,
            'numberOfItems' => count($items),
            'itemListElement' => $items,
        ];
    }

    /**
     * @param  list<array{q: string, a: string}>  $faqs
     * @return array<string, mixed>
     */
    public static function faq(array $faqs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $f) => [
                '@type' => 'Question',
                'name' => $f['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
            ], $faqs),
        ];
    }

    /** @return array<string, mixed> */
    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('seo.site.name'),
            'url' => SiteUrl::home(),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => SiteUrl::jobs().'?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }
}
