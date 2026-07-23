<?php

namespace App\Domains\Aggregation\Support;

use Illuminate\Support\Carbon;

/**
 * A source-agnostic, normalized job item produced by a SourceScraper. This is
 * the hand-off shape between the scraping layer (per-source, messy) and the
 * ingestion layer (uniform). Scrapers translate their raw feed items into this;
 * JobIngestionService maps this onto Stream A's Job model.
 */
final class NormalizedListing
{
    /**
     * @param  array<string, mixed>  $raw  the original feed item, kept for staging/audit
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $company = null,
        public readonly ?string $location = null,
        public readonly ?string $url = null,
        public readonly ?string $applyUrl = null,
        public readonly ?string $description = null,
        public readonly ?string $category = null,
        public readonly ?string $employmentType = null,
        public readonly ?string $salaryDisplay = null,
        public readonly ?Carbon $publishedAt = null,
        public readonly ?Carbon $deadlineAt = null,
        public readonly ?string $externalId = null,
        public readonly array $raw = [],
    ) {}

    /** The dedup fingerprint for this listing. */
    public function fingerprint(): string
    {
        return Fingerprint::make($this->title, $this->company, $this->location);
    }

    /** Whether this listing carries the minimum to be worth promoting. */
    public function isPromotable(): bool
    {
        return trim($this->title) !== '';
    }

    /** sha1 of the meaningful content, to detect when a re-seen item changed. */
    public function contentHash(): string
    {
        return sha1(implode('|', [
            $this->title,
            $this->company,
            $this->location,
            $this->salaryDisplay,
            $this->deadlineAt?->toIso8601String(),
            $this->description,
        ]));
    }
}
