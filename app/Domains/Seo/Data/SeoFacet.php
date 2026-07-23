<?php

namespace App\Domains\Seo\Data;

/**
 * An aggregation row behind a hub-scoped facet page (category / location /
 * company). Drives the per-hub landing pages and their sitemap entries.
 */
final class SeoFacet
{
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly int $jobCount = 0,
    ) {}
}
