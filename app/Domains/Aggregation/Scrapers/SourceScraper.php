<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\NormalizedListing;

/**
 * Turns a Source into a list of NormalizedListing items. Implementations own the
 * messy per-format fetch + parse; everything downstream (staging, dedup,
 * promotion) is uniform. Fetching goes through Laravel's HTTP client so tests
 * fake it with Http::fake() — no network in CI.
 */
interface SourceScraper
{
    /**
     * @return array<int, NormalizedListing>
     */
    public function fetch(Source $source): array;
}
