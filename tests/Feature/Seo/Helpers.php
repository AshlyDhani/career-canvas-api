<?php

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Services\ArrayJobDataSource;

/*
|--------------------------------------------------------------------------
| Stream E — shared SEO test helpers
|--------------------------------------------------------------------------
| bindJobs()/sampleJob() back every SEO test (JSON-LD, page meta, sitemaps)
| by binding an in-memory JobDataSource so the SEO surface is exercisable
| before/independently of Stream A's tables.
|
| These previously lived at the top of StructuredDataTest.php, which made the
| other Seo test files silently depend on that file being loaded first — they
| broke with "Call to undefined function bindJobs()" whenever a single Seo file
| ran in isolation (e.g. `artisan test <file>` or a `--parallel` shard). Home
| them here and `require_once` from each Seo test so every file self-loads them.
| function_exists() guards keep the multiple require_once calls idempotent.
*/

if (! function_exists('bindJobs')) {
    /**
     * Bind an in-memory JobDataSource seeded with the given jobs.
     *
     * @param  list<array<string, mixed>|\App\Domains\Seo\Data\SeoJob>  $jobs
     */
    function bindJobs(array $jobs): void
    {
        app()->instance(JobDataSource::class, new ArrayJobDataSource($jobs));
    }
}

if (! function_exists('sampleJob')) {
    /**
     * A representative live listing (Engineering role in Harare, zimbabwe hub).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function sampleJob(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'senior-php-developer-harare',
            'title' => 'Senior PHP Developer',
            'description' => 'Build and maintain Laravel applications for a growing fintech.',
            'company_name' => 'PayNow',
            'company_slug' => 'paynow',
            'company_logo' => 'https://cdn.example.com/paynow.png',
            'company_url' => 'https://paynow.co.zw',
            'hub' => 'zimbabwe',
            'date_posted' => '2026-07-10T09:00:00Z',
            // Far future so the fixture never rots into an "expired" job.
            'valid_through' => '2099-01-01T00:00:00Z',
            'employment_type' => 'Full-time',
            'location' => 'Harare',
            'location_region' => 'Harare Province',
            'location_country' => 'ZW',
            'eligibility' => ['Zimbabwe'],
            'category' => 'Engineering',
            'salary_currency' => 'USD',
            'salary_min' => 1500,
            'salary_max' => 2500,
            'salary_unit' => 'MONTH',
        ], $overrides);
    }
}
