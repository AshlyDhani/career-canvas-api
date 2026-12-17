<?php

/*
|--------------------------------------------------------------------------
| SEO & content configuration (Stream E — Module 11)
|--------------------------------------------------------------------------
| Owned by the SEO session. Drives canonical URLs, Organization/Article
| structured data, OpenGraph defaults, sitemaps and llms.txt. All values are
| env-overridable so the same code serves local, staging and production.
|
| NOTE: the canonical/OG URLs point at the PUBLIC FRONTEND (Cloudflare), not
| this API. Structured data and sitemaps describe the pages a crawler visits,
| which are the frontend routes — never the /api endpoints.
*/

return [

    // Public site (frontend) base URL — the origin crawlers index. No trailing slash.
    'frontend_url' => rtrim((string) env('SEO_FRONTEND_URL', env('APP_URL', 'http://localhost')), '/'),

    // This API's own base URL — used for absolute sitemap/robots references.
    'api_url' => rtrim((string) env('APP_URL', 'http://localhost'), '/'),

    // Sources whose terms forbid resubmitting their listings to job search
    // engines: their pages stay indexable but carry no JobPosting markup.
    'no_job_posting_sources' => ['Remotive', 'Remote OK'],

    'site' => [
        'name' => env('SEO_SITE_NAME', 'Zim Vacancies'),
        'short_name' => env('SEO_SITE_SHORT_NAME', 'Zim Vacancies'),
        'tagline' => env('SEO_SITE_TAGLINE', 'Jobs in Zimbabwe, on cruise ships and remote — one platform.'),
        'description' => env('SEO_SITE_DESCRIPTION', 'Find verified jobs across Zimbabwe, cruise-ship contracts and remote roles open to Zimbabweans. Build an ATS-ready CV, track applications and get hired.'),
        'locale' => env('SEO_SITE_LOCALE', 'en_ZW'),
        'twitter' => env('SEO_TWITTER_HANDLE', '@zwopportunities'),
        // Default social/OG image (frontend-hosted absolute URL recommended).
        'default_image' => env('SEO_DEFAULT_IMAGE', ''),
    ],

    // schema.org Organization — emitted site-wide as the publisher/hiring platform.
    'organization' => [
        'name' => env('SEO_ORG_NAME', 'Zim Vacancies'),
        'legal_name' => env('SEO_ORG_LEGAL_NAME', 'Zim Vacancies'),
        'logo' => env('SEO_ORG_LOGO', ''),
        'email' => env('SEO_ORG_EMAIL', 'hello@zimbabwe-opportunities.co.zw'),
        'founding_country' => 'ZW',
        // sameAs — official social profiles. Filter empties at build time.
        'same_as' => array_values(array_filter([
            env('SEO_SOCIAL_FACEBOOK', ''),
            env('SEO_SOCIAL_LINKEDIN', ''),
            env('SEO_SOCIAL_X', ''),
            env('SEO_SOCIAL_INSTAGRAM', ''),
        ])),
    ],

    // Sitemap tuning.
    'sitemap' => [
        // Max <url> entries per hub sitemap (Google caps at 50k / 50MB).
        'max_urls' => (int) env('SEO_SITEMAP_MAX_URLS', 50000),
        // Cache TTL (seconds) for generated sitemaps; 0 disables caching.
        'cache_ttl' => (int) env('SEO_SITEMAP_CACHE_TTL', 900),
    ],

];
