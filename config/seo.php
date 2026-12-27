<?php

/*
|--------------------------------------------------------------------------
| SEO & content configuration (Stream E - Module 11)
|--------------------------------------------------------------------------
| Owned by the SEO session. Drives canonical URLs, Organization/Article
| structured data, OpenGraph defaults, sitemaps and llms.txt. All values are
| env-overridable so the same code serves local, staging and production.
|
| NOTE: the canonical/OG URLs point at the PUBLIC FRONTEND (Cloudflare), not
| this API. Structured data and sitemaps describe the pages a crawler visits,
| which are the frontend routes - never the /api endpoints.
*/

return [

    // Public site (frontend) base URL - the origin crawlers index. No trailing slash.
    'frontend_url' => rtrim((string) env('SEO_FRONTEND_URL', env('APP_URL', 'http://localhost')), '/'),

    // This API's own base URL - used for absolute sitemap/robots references.
    'api_url' => rtrim((string) env('APP_URL', 'http://localhost'), '/'),

    // Sources whose terms forbid resubmitting their listings to job search
    // engines: their pages stay indexable but carry no JobPosting markup.
    'no_job_posting_sources' => ['Remotive', 'Remote OK'],

    'site' => [
        'name' => env('SEO_SITE_NAME', 'Zimbabwe Jobs'),
        'short_name' => env('SEO_SITE_SHORT_NAME', 'Zimbabwe Jobs'),
        'tagline' => env('SEO_SITE_TAGLINE', 'Jobs in Zimbabwe, on cruise ships and remote, on one platform.'),
        'description' => env('SEO_SITE_DESCRIPTION', 'Find verified jobs across Zimbabwe, cruise-ship contracts and remote roles open to Zimbabweans. Build an ATS-ready CV, track applications and get hired.'),
        'locale' => env('SEO_SITE_LOCALE', 'en_ZW'),
        'twitter' => env('SEO_TWITTER_HANDLE', '@zwopportunities'),
        // Default social/OG image (frontend-hosted absolute URL recommended).
        'default_image' => env('SEO_DEFAULT_IMAGE', ''),
    ],

    // schema.org Organization - emitted site-wide as the publisher/hiring platform.
    'organization' => [
        'name' => env('SEO_ORG_NAME', 'Zimbabwe Jobs'),
        'legal_name' => env('SEO_ORG_LEGAL_NAME', 'Zimbabwe Jobs'),
        'logo' => env('SEO_ORG_LOGO', rtrim((string) env('SEO_FRONTEND_URL', env('APP_URL', 'http://localhost')), '/').'/logo-icon.png'),
        'email' => env('SEO_ORG_EMAIL', 'hello@zimbabwejobs.co.zw'),
        'founding_country' => 'ZW',
        // sameAs - official social profiles. Filter empties at build time.
        'same_as' => array_values(array_filter([
            env('SEO_SOCIAL_FACEBOOK', ''),
            env('SEO_SOCIAL_LINKEDIN', ''),
            env('SEO_SOCIAL_X', ''),
            env('SEO_SOCIAL_INSTAGRAM', ''),
        ])),
    ],

    // Fast-indexing push (docs/SEO.md). Both channels stay dormant until their
    // credentials are set, so nothing is sent from local/test environments.
    'indexing' => [
        // IndexNow (Bing, Yandex, Seznam, Naver). Any 8-128 char [a-zA-Z0-9-] string.
        'indexnow_key' => env('SEO_INDEXNOW_KEY', ''),
        // Google Indexing API: absolute path to a service-account JSON key. The
        // service account's email must be an Owner of the Search Console property.
        'google_credentials' => env('SEO_GOOGLE_INDEXING_CREDENTIALS', ''),
        // Google's default quota is 200 publish calls a day; stay under it.
        'google_daily_limit' => (int) env('SEO_GOOGLE_INDEXING_DAILY_LIMIT', 180),
        // Max URLs handled per scheduled run.
        'batch_size' => (int) env('SEO_INDEXING_BATCH_SIZE', 500),
        // Sign in to the Indexing API with the Google key an admin uploaded in
        // the panel (the one Analytics uses), when no key file is set above.
        'google_use_site_key' => (bool) env('SEO_GOOGLE_INDEXING_USE_SITE_KEY', false),
    ],

    /*
    | Everything below is edited in the admin (SEO settings) and laid over
    | these defaults by SiteSettings. The env values are only the fallback.
    */

    // Ownership codes for the search engines' webmaster tools: the content of
    // the meta tag each one asks for, printed in the head of every page.
    'verification' => [
        'google' => env('SEO_VERIFY_GOOGLE', ''),
        'bing' => env('SEO_VERIFY_BING', ''),
        'yandex' => env('SEO_VERIFY_YANDEX', ''),
        'pinterest' => env('SEO_VERIFY_PINTEREST', ''),
        'facebook' => env('SEO_VERIFY_FACEBOOK', ''),
    ],

    // robots.txt: lines added after the built-in rules, and a switch that
    // asks the crawlers that train AI models to stay away.
    'robots' => [
        'extra' => env('SEO_ROBOTS_EXTRA', ''),
        'block_ai' => (bool) env('SEO_ROBOTS_BLOCK_AI', false),
    ],

    // Search Console property the admin's Search performance page reads.
    // Blank: the site's own address, as a URL-prefix property.
    'search_console' => [
        'property' => env('SEO_SEARCH_CONSOLE_PROPERTY', ''),
    ],

    // Title and description patterns per kind of page (SeoTemplates). Blank
    // keeps the wording built into MetaService.
    'templates' => [
        'home' => ['title' => '', 'description' => ''],
        'jobs' => ['title' => '', 'description' => ''],
        'hub' => ['title' => '', 'description' => ''],
        'category' => ['title' => '', 'description' => ''],
        'location' => ['title' => '', 'description' => ''],
        'company' => ['title' => '', 'description' => ''],
        'job' => ['title' => '', 'description' => ''],
        'blog' => ['title' => '', 'description' => ''],
        'article' => ['title' => '', 'description' => ''],
    ],

    // Sitemap tuning.
    'sitemap' => [
        // Max <url> entries per hub sitemap (Google caps at 50k / 50MB).
        'max_urls' => (int) env('SEO_SITEMAP_MAX_URLS', 50000),
        // Cache TTL (seconds) for generated sitemaps; 0 disables caching.
        'cache_ttl' => (int) env('SEO_SITEMAP_CACHE_TTL', 900),
    ],

];
