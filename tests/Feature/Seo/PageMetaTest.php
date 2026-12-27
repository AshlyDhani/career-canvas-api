<?php

require_once __DIR__.'/Helpers.php';

/**
 * Stream E: per-page meta + JSON-LD bundles: canonical, robots (closed jobs
 * stay indexable while their page is up), OpenGraph, and hub/category/location/company landing pages.
 * Uses bindJobs()/sampleJob() from Helpers.php.
 */
it('builds the home page bundle with Organization JSON-LD', function () {
    $response = $this->getJson('/api/seo/pages/home')->assertOk();

    $response->assertJsonPath('data.meta.robots', 'index, follow')
        ->assertJsonPath('data.json_ld.0.@type', 'Organization')
        ->assertJsonPath('data.json_ld.1.@type', 'BreadcrumbList');

    expect($response->json('data.meta.canonical'))->toEndWith('/')
        ->and($response->json('data.meta.open_graph.og:title'))->not->toBeEmpty();
});

it('keeps a closed job page indexable for the retention window, without JobPosting markup', function () {
    bindJobs([
        sampleJob(['slug' => 'live-role', 'valid_through' => '2099-01-01T00:00:00Z']),
        sampleJob(['slug' => 'closed-role', 'valid_through' => now()->subDays(10)->toIso8601String()]),
        sampleJob(['slug' => 'dead-role', 'valid_through' => '2020-01-01T00:00:00Z']),
        sampleJob(['slug' => 'pulled-role', 'withdrawn' => true, 'expired' => true]),
    ]);

    $this->getJson('/api/seo/pages/job/live-role')
        ->assertOk()
        ->assertJsonPath('data.meta.robots', 'index, follow')
        ->assertJsonPath('data.json_ld.0.@type', 'JobPosting');

    // Closed 10 days ago: the page still pulls traffic, so it stays indexable,
    // but Google's policy forbids JobPosting markup on a closed job.
    $this->getJson('/api/seo/pages/job/closed-role')
        ->assertOk()
        ->assertJsonPath('data.meta.robots', 'index, follow')
        ->assertJsonPath('data.json_ld.0.@type', 'BreadcrumbList')
        ->assertJsonCount(1, 'data.json_ld');

    // Past the 90-day window (about to be purged) or withdrawn: noindex.
    $this->getJson('/api/seo/pages/job/dead-role')
        ->assertOk()
        ->assertJsonPath('data.meta.robots', 'noindex, follow');

    $this->getJson('/api/seo/pages/job/pulled-role')
        ->assertOk()
        ->assertJsonPath('data.meta.robots', 'noindex, follow');
});

it('writes page titles without em dashes', function () {
    bindJobs([sampleJob()]);

    $titles = [
        $this->getJson('/api/seo/pages/home')->json('data.meta.title'),
        $this->getJson('/api/seo/pages/hub/zimbabwe')->json('data.meta.title'),
        $this->getJson('/api/seo/pages/hub/zimbabwe')->json('data.meta.description'),
        $this->getJson('/api/seo/pages/hub/zimbabwe/category/engineering')->json('data.meta.title'),
        $this->getJson('/api/seo/pages/hub/zimbabwe/location/harare')->json('data.meta.title'),
        $this->getJson('/api/seo/pages/company/paynow')->json('data.meta.title'),
    ];

    foreach ($titles as $title) {
        expect($title)->toBeString()->not->toBeEmpty()->not->toContain("\u{2014}");
    }

    expect($titles[3])->toStartWith('Engineering Jobs in Zimbabwe')
        ->and($titles[5])->toStartWith('PayNow Jobs & Careers');
});

it('serves a hub landing bundle and 404s on an unknown hub', function () {
    $this->getJson('/api/seo/pages/hub/zimbabwe')
        ->assertOk()
        ->assertJsonPath('data.json_ld.0.@type', 'BreadcrumbList')
        ->assertJsonPath('data.meta.canonical', config('seo.frontend_url').'/zimbabwe');

    $this->getJson('/api/seo/pages/hub/atlantis')->assertStatus(404);
});

it('builds hub-scoped category and location pages from live jobs', function () {
    bindJobs([sampleJob()]); // Engineering role in Harare, zimbabwe hub

    $this->getJson('/api/seo/pages/hub/zimbabwe/category/engineering')
        ->assertOk()
        ->assertJsonPath('data.meta.canonical', config('seo.frontend_url').'/zimbabwe/category/engineering');

    $this->getJson('/api/seo/pages/hub/zimbabwe/location/harare')
        ->assertOk()
        ->assertJsonPath('data.meta.canonical', config('seo.frontend_url').'/zimbabwe/location/harare');

    // A facet with no live listings has no page.
    $this->getJson('/api/seo/pages/hub/zimbabwe/category/underwater-basket-weaving')
        ->assertStatus(404);
});

it('builds a company page from a live listing', function () {
    bindJobs([sampleJob()]);

    $this->getJson('/api/seo/pages/company/paynow')
        ->assertOk()
        ->assertJsonPath('data.json_ld.0.@type', 'Organization')
        ->assertJsonPath('data.json_ld.0.name', 'PayNow');

    $this->getJson('/api/seo/pages/company/unknown-co')->assertStatus(404);
});
