<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Enums\SourceAdapter;
use App\Domains\Aggregation\Models\Source;
use InvalidArgumentException;

/**
 * Maps a Source's `adapter` to the concrete scraper that handles it. Resolves
 * through the container so scrapers can be swapped/mocked in tests.
 */
class ScraperFactory
{
    public function for(Source $source): SourceScraper
    {
        $adapter = SourceAdapter::tryFrom($source->adapter);

        return match ($adapter) {
            SourceAdapter::Rss => app(RssSourceScraper::class),
            SourceAdapter::Api => app(ApiSourceScraper::class),
            SourceAdapter::Html => app(HtmlSourceScraper::class),
            SourceAdapter::Manual, null => throw new InvalidArgumentException(
                "No automated scraper for adapter [{$source->adapter}] on source [{$source->slug}]."
            ),
        };
    }
}
