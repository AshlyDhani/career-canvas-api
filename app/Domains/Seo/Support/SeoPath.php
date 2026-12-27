<?php

namespace App\Domains\Seo\Support;

use App\Filament\Support\Panels;

/**
 * One spelling for a page address, wherever an admin types one (page
 * overrides, redirects) and wherever a request is matched against it.
 *
 * "https://site/Jobs/Foo/?x=1#top", "jobs/Foo" and "/jobs/Foo/" all become
 * "/jobs/Foo": a leading slash, no trailing slash, no query, no host.
 */
final class SeoPath
{
    /** Address prefixes the SEO tools never touch: the panels, the API and files. */
    private const RESERVED = ['api', 'livewire', 'filament', 'storage', 'build', 'up', 'panel', 'embed', 'go', 'flyers', '_preview'];

    public static function normalize(?string $input): string
    {
        $input = trim((string) $input);

        if (preg_match('#^https?://#i', $input) === 1) {
            $input = (string) parse_url($input, PHP_URL_PATH);
        }

        $path = (string) preg_replace('/[?#].*$/', '', $input);
        $path = '/'.trim((string) preg_replace('#/{2,}#', '/', $path), '/');

        return $path;
    }

    /** The path of a full address, and its page number when it has one. */
    public static function fromUrl(string $url): array
    {
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $page = isset($query['page']) && is_numeric($query['page']) ? max(1, (int) $query['page']) : 1;

        return [self::normalize((string) (parse_url($url, PHP_URL_PATH) ?: '/')), $page];
    }

    /** Is this one of the addresses the SEO tools leave alone? */
    public static function reserved(string $path): bool
    {
        $first = strtolower(explode('/', ltrim($path, '/'))[0] ?? '');

        return $first !== '' && in_array($first, array_merge(self::RESERVED, array_values(Panels::PATHS)), true);
    }
}
