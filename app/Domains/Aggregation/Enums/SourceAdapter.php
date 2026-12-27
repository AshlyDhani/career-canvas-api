<?php

namespace App\Domains\Aggregation\Enums;

/**
 * Which scraper implementation handles a source. The registry (`sources.adapter`)
 * stores the value; ScraperFactory maps it to a concrete SourceScraper.
 */
enum SourceAdapter: string
{
    case Rss = 'rss';       // RSS/Atom feed parsed with SimpleXML
    case Api = 'api';       // public JSON/RSS job APIs with a per-source `config.driver`
    case Html = 'html';     // HTML listing page (reserved - not yet implemented)
    case Manual = 'manual'; // curated / API-fed source with no automated crawl

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $a) => $a->value, self::cases());
    }
}
