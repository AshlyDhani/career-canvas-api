<?php

namespace App\Domains\Seo\Data;

use App\Domains\Jobs\Models\Job;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A read-only projection of one job listing, shaped for SEO output (JobPosting
 * JSON-LD, sitemaps, meta). This is the CONTRACT between Stream E and Stream A:
 * A's data source maps its `jobs`/`companies`/`locations` rows into this DTO;
 * SEO never touches A's tables or models directly (docs/BACKEND_PLAN.md §3/§5).
 */
final class SeoJob
{
    /**
     * @param  list<string>  $eligibilityLabels  → applicantLocationRequirements
     * @param  list<string>  $tags
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $title,
        public readonly string $description,
        public readonly SeoCompany $company,
        public readonly string $hub,
        public readonly ?CarbonImmutable $datePosted,
        public readonly ?CarbonImmutable $validThrough = null,
        public readonly ?CarbonImmutable $updatedAt = null,
        public readonly ?string $employmentType = null, // human label, e.g. "Full-time"
        public readonly bool $isRemote = false,
        public readonly ?string $locationLocality = null,
        public readonly ?string $locationRegion = null,
        public readonly string $locationCountry = 'ZW',
        public readonly array $eligibilityLabels = [],
        public readonly array $tags = [],
        public readonly ?string $category = null,
        public readonly ?string $categorySlug = null,
        public readonly ?string $salaryCurrency = null,
        public readonly ?int $salaryMin = null,
        public readonly ?int $salaryMax = null,
        public readonly ?string $salaryUnit = null, // HOUR | DAY | WEEK | MONTH | YEAR
        public readonly ?string $sourceName = null,
        public readonly ?string $sourceUrl = null,
        public readonly bool $expired = false,
        /** Taken down (closed by the employer, rejected, unpublished): its page no longer resolves. */
        public readonly bool $withdrawn = false,
    ) {}

    /**
     * A job is closed if flagged expired or if its closing date is in the past.
     * A closed job keeps its page for the retention window (see isIndexable())
     * but must never carry JobPosting markup.
     */
    public function isExpired(?CarbonInterface $now = null): bool
    {
        if ($this->expired) {
            return true;
        }

        $now ??= CarbonImmutable::now();

        return $this->validThrough !== null && $this->validThrough->lessThan($now);
    }

    /**
     * Whether the job's page is still on the site and may be indexed: any open
     * job, and any closed job inside the retention window
     * (Job::CLOSED_RETENTION_DAYS). Withdrawn jobs and jobs due for purging
     * are not.
     */
    public function isIndexable(?CarbonInterface $now = null): bool
    {
        if ($this->withdrawn) {
            return false;
        }

        $now ??= CarbonImmutable::now();
        $cutoff = CarbonImmutable::instance($now)->subDays(Job::CLOSED_RETENTION_DAYS);

        return $this->validThrough === null || $this->validThrough->greaterThanOrEqualTo($cutoff);
    }

    /**
     * Build from a plain associative array (used by the array source, seeders
     * and Stream A's adapter). Unknown keys are ignored; dates accept strings.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $company = $data['company'] ?? null;
        if (! $company instanceof SeoCompany) {
            $company = new SeoCompany(
                name: (string) ($data['company_name'] ?? ($company['name'] ?? 'Unknown')),
                slug: $data['company_slug'] ?? ($company['slug'] ?? null),
                logoUrl: $data['company_logo'] ?? ($company['logo_url'] ?? null),
                websiteUrl: $data['company_url'] ?? ($company['website_url'] ?? null),
            );
        }

        $toDate = static fn (mixed $v): ?CarbonImmutable => $v === null
            ? null
            : CarbonImmutable::parse($v);

        return new self(
            slug: (string) $data['slug'],
            title: (string) $data['title'],
            description: (string) ($data['description'] ?? ''),
            company: $company,
            hub: (string) ($data['hub'] ?? 'zimbabwe'),
            datePosted: $toDate($data['date_posted'] ?? $data['published_at'] ?? null),
            validThrough: $toDate($data['valid_through'] ?? $data['deadline_at'] ?? $data['expires_at'] ?? null),
            updatedAt: $toDate($data['updated_at'] ?? null),
            employmentType: $data['employment_type'] ?? $data['type'] ?? null,
            isRemote: (bool) ($data['is_remote'] ?? $data['remote'] ?? false),
            locationLocality: $data['location_locality'] ?? $data['location'] ?? null,
            locationRegion: $data['location_region'] ?? null,
            locationCountry: (string) ($data['location_country'] ?? 'ZW'),
            eligibilityLabels: array_values((array) ($data['eligibility_labels'] ?? $data['eligibility'] ?? [])),
            tags: array_values((array) ($data['tags'] ?? [])),
            category: $data['category'] ?? null,
            categorySlug: $data['category_slug'] ?? null,
            salaryCurrency: $data['salary_currency'] ?? null,
            salaryMin: isset($data['salary_min']) ? (int) $data['salary_min'] : null,
            salaryMax: isset($data['salary_max']) ? (int) $data['salary_max'] : null,
            salaryUnit: $data['salary_unit'] ?? null,
            sourceName: $data['source_name'] ?? null,
            sourceUrl: $data['source_url'] ?? null,
            expired: (bool) ($data['expired'] ?? false),
            withdrawn: (bool) ($data['withdrawn'] ?? false),
        );
    }
}
