<?php

namespace App\Domains\Seo\Data;

/**
 * The minimal company facts SEO needs (hiringOrganization, company pages).
 * Read-only projection over Stream A's `companies` — never the Eloquent model.
 */
final class SeoCompany
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $slug = null,
        public readonly ?string $logoUrl = null,
        public readonly ?string $websiteUrl = null,
        public readonly ?string $description = null,
    ) {}
}
