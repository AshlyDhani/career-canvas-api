<?php

use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;

/**
 * Stream E — blog endpoints (owned tables). Only published, non-future articles
 * are exposed; detail responses carry meta + Article JSON-LD.
 */
it('lists only published articles, newest first', function () {
    $cat = ArticleCategory::factory()->create();
    Article::factory()->for($cat, 'category')->create(['slug' => 'newer', 'published_at' => now()->subDay()]);
    Article::factory()->for($cat, 'category')->create(['slug' => 'older', 'published_at' => now()->subMonth()]);
    Article::factory()->draft()->create(['slug' => 'draft']);
    Article::factory()->scheduled()->create(['slug' => 'future']);

    $response = $this->getJson('/api/seo/articles')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.pagination.total', 2);

    $slugs = collect($response->json('data'))->pluck('slug');
    expect($slugs->all())->toBe(['newer', 'older'])
        ->and($slugs)->not->toContain('draft')
        ->and($slugs)->not->toContain('future');

    // List view must not ship the full body.
    $this->getJson('/api/seo/articles')->assertJsonMissingPath('data.0.body');
});

it('filters articles by hub and category', function () {
    $cruise = ArticleCategory::factory()->create(['slug' => 'cruise', 'hub' => 'cruise-ship']);
    Article::factory()->for($cruise, 'category')->inHub('cruise-ship')->create(['slug' => 'cruise-post']);
    Article::factory()->create(['slug' => 'other-post']);

    $this->getJson('/api/seo/articles?hub=cruise-ship')
        ->assertOk()
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('data.0.slug', 'cruise-post');

    $this->getJson('/api/seo/articles?category=cruise')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'cruise-post');
});

it('returns a full article with meta and Article JSON-LD', function () {
    Article::factory()->create([
        'slug' => 'ats-cv-guide',
        'title' => 'ATS CV Guide',
        'excerpt' => 'How to pass the robots.',
    ]);

    $response = $this->getJson('/api/seo/articles/ats-cv-guide')->assertOk();

    $response->assertJsonPath('data.title', 'ATS CV Guide')
        ->assertJsonPath('data.meta.robots', 'index, follow')
        ->assertJsonPath('data.json_ld.0.@type', 'Article')
        ->assertJsonPath('data.json_ld.0.headline', 'ATS CV Guide');

    expect($response->json('data.body'))->toContain('<p>')
        ->and($response->json('data.meta.canonical'))->toContain('/blog/ats-cv-guide')
        ->and($response->json('data.meta.open_graph.og:type'))->toBe('article');
});

it('serves a noindex article but marks its robots directive noindex', function () {
    Article::factory()->noindex()->create(['slug' => 'thin-post']);

    $this->getJson('/api/seo/articles/thin-post')
        ->assertOk()
        ->assertJsonPath('data.noindex', true)
        ->assertJsonPath('data.meta.robots', 'noindex, follow');
});

it('404s on a draft or unknown article', function () {
    Article::factory()->draft()->create(['slug' => 'draft-post']);

    $this->getJson('/api/seo/articles/draft-post')->assertStatus(404);
    $this->getJson('/api/seo/articles/nope')->assertStatus(404);
});

it('lists article categories with published counts', function () {
    $cat = ArticleCategory::factory()->create(['slug' => 'cv-tips', 'name' => 'CV Tips']);
    Article::factory()->for($cat, 'category')->count(2)->create();
    Article::factory()->for($cat, 'category')->draft()->create();

    $this->getJson('/api/seo/article-categories')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'cv-tips')
        ->assertJsonPath('data.0.article_count', 2);
});
