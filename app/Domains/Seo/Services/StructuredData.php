<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Data\SeoJob;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;

/**
 * Builds schema.org JSON-LD blocks (docs/BACKEND_PLAN.md §5 / Stream E DoD).
 *
 * Every method returns a plain array ready to be JSON-encoded into a
 * <script type="application/ld+json"> tag by the frontend. Values are kept
 * spec-faithful for Google Rich Results: JobPosting, Organization,
 * BreadcrumbList and Article.
 */
final class StructuredData
{
    private const CONTEXT = 'https://schema.org';

    /**
     * schema.org employmentType enum ← our human labels.
     */
    private const EMPLOYMENT_TYPES = [
        'full-time' => 'FULL_TIME',
        'full time' => 'FULL_TIME',
        'part-time' => 'PART_TIME',
        'part time' => 'PART_TIME',
        'contract' => 'CONTRACTOR',
        'contractor' => 'CONTRACTOR',
        'temporary' => 'TEMPORARY',
        'internship' => 'INTERN',
        'intern' => 'INTERN',
        'volunteer' => 'VOLUNTEER',
        'per-diem' => 'PER_DIEM',
    ];

    /**
     * Whether a listing may carry JobPosting markup. The job must still be open,
     * Google requires a real hiringOrganization (a board is not an employer), and some sources forbid
     * resubmitting their listings to third-party job search.
     */
    public function canEmitJobPosting(SeoJob $job): bool
    {
        // Google's policy: a closed job must not be marked up as a JobPosting,
        // even though its page stays on the site.
        if ($job->isExpired()) {
            return false;
        }

        $name = trim($job->company->name);

        if ($name === '' || strcasecmp($name, 'Unknown') === 0) {
            return false;
        }

        $blocked = array_map('strtolower', (array) config('seo.no_job_posting_sources', []));

        return ! in_array(strtolower((string) $job->sourceName), $blocked, true);
    }

    /**
     * JobPosting for a single listing. Emits every field the DoD requires:
     * title, hiringOrganization, jobLocation, datePosted, validThrough,
     * employmentType and applicantLocationRequirements (← eligibility).
     *
     * @return array<string, mixed>
     */
    public function jobPosting(SeoJob $job): array
    {
        $schema = [
            '@context' => self::CONTEXT,
            '@type' => 'JobPosting',
            'title' => $job->title,
            'description' => $this->ensureHtml($job->description),
            'datePosted' => $job->datePosted?->toIso8601String(),
            'hiringOrganization' => $this->hiringOrganization($job),
            'employmentType' => $this->employmentType($job->employmentType),
            'identifier' => [
                '@type' => 'PropertyValue',
                'name' => $job->company->name,
                'value' => $job->slug,
            ],
            'url' => SiteUrl::job($job->slug),
            'directApply' => false,
        ];

        if ($job->validThrough !== null) {
            $schema['validThrough'] = $job->validThrough->toIso8601String();
        }

        // Remote roles: TELECOMMUTE + applicantLocationRequirements (Google's
        // required shape). On-site roles carry a physical jobLocation.
        if ($job->isRemote || Hubs::find($job->hub)?->isRemote) {
            $schema['jobLocationType'] = 'TELECOMMUTE';
        }

        if (! $job->isRemote && ($place = $this->jobLocation($job)) !== null) {
            $schema['jobLocation'] = $place;
        }

        $requirements = $this->applicantLocationRequirements($job);
        if ($requirements !== []) {
            $schema['applicantLocationRequirements'] = count($requirements) === 1 ? $requirements[0] : $requirements;
        }

        // tags → schema.org keywords (comma-separated Text). Fed by A's job_tags.
        if ($job->tags !== []) {
            $schema['keywords'] = implode(', ', $job->tags);
        }

        if (($salary = $this->baseSalary($job)) !== null) {
            $schema['baseSalary'] = $salary;
        }

        return array_filter($schema, fn ($v): bool => $v !== null && $v !== []);
    }

    /**
     * Site-wide Organization (publisher / platform). Driven by config('seo').
     *
     * @return array<string, mixed>
     */
    public function organization(): array
    {
        $org = config('seo.organization');

        $schema = [
            '@context' => self::CONTEXT,
            '@type' => 'Organization',
            'name' => $org['name'],
            'legalName' => $org['legal_name'] ?? null,
            'url' => SiteUrl::home(),
            'logo' => $org['logo'] ?: null,
            'email' => $org['email'] ?? null,
            'sameAs' => ! empty($org['same_as']) ? array_values($org['same_as']) : null,
        ];

        return array_filter($schema, fn ($v): bool => $v !== null && $v !== '');
    }

    /**
     * BreadcrumbList from an ordered [name => url] trail.
     *
     * @param  array<string, string>  $trail
     * @return array<string, mixed>
     */
    public function breadcrumbList(array $trail): array
    {
        $items = [];
        $position = 1;
        foreach ($trail as $name => $url) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => $name,
                'item' => $url,
            ];
        }

        return [
            '@context' => self::CONTEXT,
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * Article JSON-LD for a blog post.
     *
     * @return array<string, mixed>
     */
    public function article(Article $article): array
    {
        $org = config('seo.organization');

        $schema = [
            '@context' => self::CONTEXT,
            '@type' => 'Article',
            'headline' => $article->title,
            'description' => $article->meta_description ?: $article->excerpt,
            'image' => $article->og_image_url ?: $article->cover_image_url ?: null,
            'datePublished' => $article->published_at?->toIso8601String(),
            'dateModified' => ($article->updated_at ?? $article->published_at)?->toIso8601String(),
            'author' => [
                '@type' => 'Person',
                'name' => $article->author_name,
            ],
            'publisher' => array_filter([
                '@type' => 'Organization',
                'name' => $org['name'],
                'logo' => $org['logo'] ? ['@type' => 'ImageObject', 'url' => $org['logo']] : null,
            ], fn ($v): bool => $v !== null),
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => SiteUrl::article($article->slug),
            ],
        ];

        return array_filter($schema, fn ($v): bool => $v !== null && $v !== '');
    }

    /**
     * @return array<string, mixed>
     */
    private function hiringOrganization(SeoJob $job): array
    {
        return array_filter([
            '@type' => 'Organization',
            'name' => $job->company->name,
            'sameAs' => $job->company->websiteUrl,
            'logo' => $job->company->logoUrl,
        ], fn ($v): bool => $v !== null && $v !== '');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function jobLocation(SeoJob $job): ?array
    {
        $address = array_filter([
            '@type' => 'PostalAddress',
            'addressLocality' => $job->locationLocality,
            'addressRegion' => $job->locationRegion,
            'addressCountry' => $job->locationCountry,
        ], fn ($v): bool => $v !== null && $v !== '');

        // Need at least a country for a valid PostalAddress.
        if (! isset($address['addressCountry'])) {
            return null;
        }

        return ['@type' => 'Place', 'address' => $address];
    }

    /**
     * eligibility labels → applicantLocationRequirements. Falls back to the
     * hub's default eligibility (e.g. Zimbabwe) when a job carries none.
     *
     * @return list<array<string, string>>
     */
    private function applicantLocationRequirements(SeoJob $job): array
    {
        $labels = $job->eligibilityLabels;
        if ($labels === []) {
            $labels = Hubs::find($job->hub)?->eligibilityDefaults ?? [];
        }

        $out = [];
        $seen = [];
        foreach ($labels as $label) {
            $entity = $this->locationEntity((string) $label);
            $key = $entity['@type'].'|'.$entity['name'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $entity;
        }

        return $out;
    }

    /**
     * Normalise a free-text eligibility label into a schema.org place entity.
     *
     * @return array{'@type': string, name: string}
     */
    private function locationEntity(string $label): array
    {
        $l = strtolower($label);

        if (str_contains($l, 'zimbabwe') || str_contains($l, 'zw') || $label === 'Zimbabwe') {
            return ['@type' => 'Country', 'name' => 'Zimbabwe'];
        }

        // Google only accepts a Country (or State) here, and rejects regions like
        // "Worldwide" or "Africa" as an invalid object type. Every listing we keep
        // is open to Zimbabwe-based applicants, so non-country labels map to it.
        return ['@type' => 'Country', 'name' => 'Zimbabwe'];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function baseSalary(SeoJob $job): ?array
    {
        if ($job->salaryCurrency === null || ($job->salaryMin === null && $job->salaryMax === null)) {
            return null;
        }

        $value = ['@type' => 'QuantitativeValue', 'unitText' => $job->salaryUnit ?? 'MONTH'];
        if ($job->salaryMin !== null && $job->salaryMax !== null && $job->salaryMin !== $job->salaryMax) {
            $value['minValue'] = $job->salaryMin;
            $value['maxValue'] = $job->salaryMax;
        } else {
            $value['value'] = $job->salaryMin ?? $job->salaryMax;
        }

        return [
            '@type' => 'MonetaryAmount',
            'currency' => $job->salaryCurrency,
            'value' => $value,
        ];
    }

    private function employmentType(?string $label): ?string
    {
        if ($label === null) {
            return null;
        }

        return self::EMPLOYMENT_TYPES[strtolower(trim($label))] ?? strtoupper(str_replace([' ', '-'], '_', trim($label)));
    }

    /**
     * JobPosting.description should be HTML. Wrap bare text so crawlers get a
     * well-formed block; leave existing markup untouched.
     */
    private function ensureHtml(string $description): string
    {
        $description = trim($description);
        if ($description === '') {
            return '';
        }

        return str_contains($description, '<') ? $description : '<p>'.e($description).'</p>';
    }
}
