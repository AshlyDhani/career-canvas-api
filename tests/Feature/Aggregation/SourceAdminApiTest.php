<?php

use App\Domains\Aggregation\Jobs\ScrapeSource;
use App\Domains\Aggregation\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

it('rejects unauthenticated access', function () {
    Source::factory()->create();

    $this->getJson('/api/aggregation/sources')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('forbids non-admin users', function () {
    Sanctum::actingAs(User::factory()->employer()->create());
    Source::factory()->create();

    $this->getJson('/api/aggregation/sources')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('lists sources for an admin in the shared envelope', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    Source::factory()->count(3)->create();

    $response = $this->getJson('/api/aggregation/sources')->assertOk();

    expect($response->json())->toBeSuccessEnvelope();
    $response->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['slug', 'name', 'hub_slug', 'is_enabled', 'robots_allowed', 'is_due']]]);
});

it('shows a source with its recent runs', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    $source = Source::factory()->create();
    $source->runs()->createMany([
        ['status' => 'success', 'listings_found' => 4],
        ['status' => 'failed', 'error' => 'boom'],
    ]);

    $this->getJson("/api/aggregation/sources/{$source->slug}")
        ->assertOk()
        ->assertJsonPath('data.slug', $source->slug)
        ->assertJsonCount(2, 'data.recent_runs');
});

it('queues an on-demand scrape for a crawlable source', function () {
    Queue::fake();
    Sanctum::actingAs(User::factory()->admin()->create());
    $source = Source::factory()->create(['is_enabled' => true, 'robots_allowed' => true]);

    $this->postJson("/api/aggregation/sources/{$source->slug}/scrape")
        ->assertStatus(202)
        ->assertJsonPath('data.queued', true);

    Queue::assertPushed(ScrapeSource::class);
});

it('refuses to scrape a disabled or crawl-restricted source', function () {
    Queue::fake();
    Sanctum::actingAs(User::factory()->admin()->create());
    $source = Source::factory()->robotsDisallowed()->create();

    $this->postJson("/api/aggregation/sources/{$source->slug}/scrape")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'SOURCE_NOT_CRAWLABLE');

    Queue::assertNothingPushed();
});
