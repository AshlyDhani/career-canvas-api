<?php

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Services\EloquentJobDataSource;

/**
 * Parallel-safety guard: with NO fake bound, the real EloquentJobDataSource is
 * resolved. Stream A's listings table (`job_listings`) doesn't exist yet — and
 * Laravel's built-in queue `jobs` table, which DOES exist, must not be mistaken
 * for it. The reader stays dormant — degrading to empty, never 500-ing.
 */
it('resolves the guarded Eloquent reader by default', function () {
    expect($this->app->make(JobDataSource::class))->toBeInstanceOf(EloquentJobDataSource::class);
});

it('returns empty rather than erroring before Stream A lands', function () {
    $source = $this->app->make(JobDataSource::class);

    expect($source->find('anything'))->toBeNull()
        ->and($source->forHub('zimbabwe'))->toBe([])
        ->and($source->all())->toBe([])
        ->and($source->categoriesForHub('zimbabwe'))->toBe([])
        ->and($source->companies())->toBe([]);
});

it('serves a valid (job-less) hub sitemap against the bare foundation', function () {
    // The queue `jobs` table exists post-migration; this must not blow up.
    $xml = $this->get('/api/seo/sitemap-zimbabwe.xml')->assertOk()->getContent();

    expect($xml)->toContain('<urlset')
        ->and($xml)->toContain('/zimbabwe');
});

it('404s (not 500) for a job JSON-LD request before Stream A lands', function () {
    $this->getJson('/api/seo/jobs/whatever/json-ld')->assertStatus(404);
});
