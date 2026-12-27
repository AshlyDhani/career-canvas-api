<?php

use App\Domains\Seo\Models\Article;

require_once __DIR__.'/Helpers.php';

/**
 * Stream E DoD: XML sitemap output (index + per-hub + articles), robots.txt and
 * llms.txt. Live jobs appear, closed jobs stay while their page is up; purge-due
 * jobs and non-indexable articles do not.
 * Uses bindJobs()/sampleJob() from Helpers.php.
 */
it('serves a sitemap index listing every hub and the articles sitemap', function () {
    $response = $this->get('/api/seo/sitemap.xml')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $xml = $response->getContent();
    expect($xml)->toContain('<sitemapindex')
        ->and($xml)->toContain('sitemap-zimbabwe.xml')
        ->and($xml)->toContain('sitemap-cruise-ship.xml')
        ->and($xml)->toContain('sitemap-remote.xml')
        ->and($xml)->toContain('sitemap-articles.xml')
        // Children live on the public origin (same host as the index), not the API.
        ->and($xml)->toContain('<loc>'.config('seo.frontend_url').'/sitemap-zimbabwe.xml</loc>')
        ->and($xml)->not->toContain('/api/seo/');
});

it('lists live and recently closed jobs in the per-hub sitemap and omits purge-due ones', function () {
    bindJobs([
        sampleJob(['slug' => 'live-job', 'valid_through' => '2099-01-01T00:00:00Z']),
        sampleJob(['slug' => 'closed-job', 'valid_through' => now()->subDays(20)->toIso8601String()]),
        sampleJob(['slug' => 'expired-job', 'valid_through' => '2020-01-01T00:00:00Z']),
    ]);

    $xml = $this->get('/api/seo/sitemap-zimbabwe.xml')->assertOk()->getContent();

    expect($xml)->toContain('<urlset')
        ->and($xml)->toContain('/jobs/live-job')
        // Closed within the 90-day window: its page is still up, so it stays.
        ->and($xml)->toContain('/jobs/closed-job')
        ->and($xml)->not->toContain('/jobs/expired-job')
        // Hub landing + category + location + company facet pages are present too.
        ->and($xml)->toContain('/zimbabwe');
});

it('returns 404 for an unknown hub sitemap', function () {
    $this->get('/api/seo/sitemap-atlantis.xml')->assertStatus(404);
});

it('includes published articles in the article sitemap but not drafts or scheduled posts', function () {
    Article::factory()->create(['slug' => 'published-guide']);
    Article::factory()->draft()->create(['slug' => 'draft-guide']);
    Article::factory()->scheduled()->create(['slug' => 'future-guide']);
    Article::factory()->noindex()->create(['slug' => 'thin-guide']);

    $xml = $this->get('/api/seo/sitemap-articles.xml')->assertOk()->getContent();

    expect($xml)->toContain('/blog/published-guide')
        ->and($xml)->not->toContain('/blog/draft-guide')
        ->and($xml)->not->toContain('/blog/future-guide')
        ->and($xml)->not->toContain('/blog/thin-guide');
});

it('serves robots.txt pointing at the sitemap and disallowing the API', function () {
    $response = $this->get('/api/seo/robots.txt')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/plain');
    expect($response->getContent())
        ->toContain('Sitemap:')
        ->toContain('sitemap.xml')
        ->toContain('Disallow: /api/');
});

it('serves an llms.txt map of hubs and guides', function () {
    Article::factory()->create(['title' => 'Cruise Guide', 'slug' => 'cruise-guide']);

    $body = $this->get('/api/seo/llms.txt')->assertOk()->getContent();

    expect($body)->toContain('# '.config('seo.site.name'))
        ->toContain('## Job Hubs')
        ->toContain('/zimbabwe')
        ->toContain('## Guides')
        ->toContain('/blog/cruise-guide');
});
