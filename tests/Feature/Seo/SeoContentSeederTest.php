<?php

use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use Database\Seeders\SeoContentSeeder;

/**
 * The launch content seeder must produce a valid, published blog surface
 * (DoD: initial articles) and be safely re-runnable.
 */
it('seeds launch categories and published articles', function () {
    $this->seed(SeoContentSeeder::class);

    expect(ArticleCategory::count())->toBe(4)
        ->and(Article::published()->count())->toBe(6)
        ->and(Article::whereNull('article_category_id')->count())->toBe(0);

    // Every seeded article is indexable and links a real category.
    Article::with('category')->get()->each(function (Article $a): void {
        expect($a->isIndexable())->toBeTrue()
            ->and($a->category)->not->toBeNull();
    });
});

it('is idempotent when run twice', function () {
    $this->seed(SeoContentSeeder::class);
    $this->seed(SeoContentSeeder::class);

    expect(ArticleCategory::count())->toBe(4)
        ->and(Article::count())->toBe(6);
});
