<?php

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Services\SearchEngineNotifier;
use Illuminate\Support\Facades\Http;

it('does nothing without credentials', function () {
    Http::fake();
    config(['seo.indexing.indexnow_key' => '', 'seo.indexing.google_credentials' => '']);

    $n = app(SearchEngineNotifier::class);

    expect($n->indexNow(['https://example.test/jobs/a']))->toBe(0)
        ->and($n->google(['https://example.test/jobs/a']))->toBe(0);
    Http::assertNothingSent();
});

it('submits URLs to IndexNow with the key location', function () {
    Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
    config(['seo.indexing.indexnow_key' => 'abc12345abc12345']);

    $sent = app(SearchEngineNotifier::class)->indexNow(['https://zimbabwejobs.co.zw/jobs/a', 'https://zimbabwejobs.co.zw/jobs/a']);

    expect($sent)->toBe(1);
    Http::assertSent(fn ($r) => $r['key'] === 'abc12345abc12345'
        && str_ends_with($r['keyLocation'], '/indexnow-key.txt')
        && count($r['urlList']) === 1);
});

it('serves the IndexNow key only when configured', function () {
    config(['seo.indexing.indexnow_key' => '']);
    $this->get('/api/seo/indexnow-key.txt')->assertNotFound();

    config(['seo.indexing.indexnow_key' => 'abc12345abc12345']);
    $this->get('/api/seo/indexnow-key.txt')->assertOk()->assertSee('abc12345abc12345');
});

it('robots.txt keeps private areas out of the index', function () {
    $this->get('/api/seo/robots.txt')->assertOk()
        ->assertSee('Disallow: /admin', false)->assertSee('Disallow: /employer/', false)->assertSee('Disallow: /embed/', false);
});

it('drains a backlog larger than one batch without skipping jobs', function () {
    Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
    config(['seo.indexing.indexnow_key' => 'abc12345abc12345', 'seo.indexing.google_credentials' => '', 'seo.indexing.batch_size' => 2]);

    $slugs = [];
    foreach ([50, 40, 30, 20, 10] as $minutesAgo) {
        $job = Job::factory()->create();
        Job::query()->whereKey($job->id)->toBase()->update(['updated_at' => now()->subMinutes($minutesAgo)]);
        $slugs[] = $job->slug;
    }

    foreach (range(1, 3) as $run) {
        $this->artisan('seo:notify-search-engines')->assertSuccessful();
    }

    $sent = Http::recorded()->flatMap(fn ($pair) => $pair[0]['urlList'])
        ->map(fn (string $url) => basename($url))->unique()->sort()->values()->all();
    expect($sent)->toBe(collect($slugs)->sort()->values()->all());
});
