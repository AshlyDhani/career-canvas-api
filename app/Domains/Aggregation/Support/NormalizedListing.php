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
        /** Who the role is open to, e.g. "Worldwide" or "Africa" (remote sources). */
        public readonly ?string $eligibility = null,
        /** Employer logo image URL, when the source shows one. */
        public readonly ?string $logoUrl = null,
        /** Flyer/poster image attached to the posting, when there is one. */
        public readonly ?string $flyerUrl = null,
    ) {}

    /**
     * Return a new listing with data read from the job's detail page merged in.
     * The base listing (from the feed/listing page) is trusted for identity
     * fields — title, company, url, externalId — because those are cleaner there
     * (e.g. RSS "Title at Company" splitting). The detail page is trusted for the
     * rich fields it uniquely provides: the FULL description (replacing any
     * snippet), salary, employment type, and a real deadline. For location,
     * category and published date the base wins when set, else detail fills in.
     *
     * @param  array<string, string>  $detail  keys from JobDetailFetcher
     */
    public function mergeDetail(array $detail): self
    {
        $get = fn (string $key): ?string => isset($detail[$key]) && trim((string) $detail[$key]) !== ''
            ? trim((string) $detail[$key])
            : null;

        $deadline = $get('deadlineAt');
        $published = $get('publishedAt');

        return new self(
            // The feed/listing title wins when present; HTML-adapter skeletons
            // arrive title-less, so the opened page supplies it.
            title: trim($this->title) !== '' ? $this->title : ($get('title') ?? ''),
            company: $this->company ?? $get('company'),
            location: $this->location ?? $get('location'),
            url: $this->url,
            applyUrl: $this->applyUrl,
            // Full page description replaces the feed snippet when we got one.
            description: $get('description') ?? $this->description,
            category: $this->category ?? $get('category'),
            employmentType: $get('employmentType') ?? $this->employmentType,
            salaryDisplay: $get('salaryDisplay') ?? $this->salaryDisplay,
            publishedAt: $this->publishedAt ?? ($published !== null ? $this->parseDate($published) : null),
            deadlineAt: ($deadline !== null ? $this->parseDate($deadline) : null) ?? $this->deadlineAt,
            externalId: $this->externalId,
            raw: $this->raw + ['detail' => $detail],
            eligibility: $this->eligibility,
            logoUrl: $this->logoUrl ?? $get('logoUrl'),
            flyerUrl: $this->flyerUrl ?? $get('flyerUrl'),
        );
    }

    private function parseDate(string $value): ?Carbon
    {
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Return a copy labelled with who the role is open to. */
    public function withEligibility(?string $eligibility): self
    {
        return new self(
            title: $this->title,
            company: $this->company,
            location: $this->location,
            url: $this->url,
            applyUrl: $this->applyUrl,
            description: $this->description,
            category: $this->category,
            employmentType: $this->employmentType,
            salaryDisplay: $this->salaryDisplay,
            publishedAt: $this->publishedAt,
            deadlineAt: $this->deadlineAt,
            externalId: $this->externalId,
            raw: $this->raw,
            eligibility: $eligibility,
            logoUrl: $this->logoUrl,
            flyerUrl: $this->flyerUrl,
        );
    }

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
