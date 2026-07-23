<?php

require_once __DIR__.'/Helpers.php';

/**
 * Stream E — per-page meta + JSON-LD bundles: canonical, robots (incl. noindex
 * for expired jobs), OpenGraph, and hub/category/location/company landing pages.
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

it('marks an expired job page noindex', function () {
    bindJobs([
        sampleJob(['slug' => 'live-role', 'valid_through' => '2099-01-01T00:00:00Z']),
        sampleJob(['slug' => 'dead-role', 'valid_through' => '2020-01-01T00:00:00Z']),
    ]);

    $this->getJson('/api/seo/pages/job/live-role')
        ->assertOk()
        ->assertJsonPath('data.meta.robots', 'index, follow')
        ->assertJsonPath('data.json_ld.0.@type', 'JobPosting');

    $this->getJson('/api/seo/pages/job/dead-role')
        ->assertOk()
        ->assertJsonPath('data.meta.robots', 'noindex, follow');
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
