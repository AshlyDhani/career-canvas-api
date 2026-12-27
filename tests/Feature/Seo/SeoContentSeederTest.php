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
        ->and(Article::published()->count())->toBe(count(SeoContentSeeder::guides()))
        ->and(Article::count())->toBeGreaterThanOrEqual(15)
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
        ->and(Article::count())->toBe(count(SeoContentSeeder::guides()));
});

it('ships every guide as a full article, with links that lead somewhere', function () {
    $slugs = array_column(SeoContentSeeder::guides(), 'slug');

    expect(array_unique($slugs))->toHaveCount(count($slugs));

    foreach (SeoContentSeeder::guides() as $guide) {
        $body = SeoContentSeeder::body($guide['slug']);

        // Long enough to be worth a visit: a thin page is what got the site turned down for ads.
        expect(str_word_count(strip_tags($body)))->toBeGreaterThanOrEqual(800, $guide['slug'])
            ->and(substr_count($body, '<h2'))->toBeGreaterThanOrEqual(5, $guide['slug'])
            // The house rule: no long dashes in page copy.
            ->and($body)->not->toContain("\u{2014}", $guide['slug'])
            ->and(mb_strlen($guide['excerpt']))->toBeLessThanOrEqual(160, $guide['slug']);

        // A link to another guide names one that exists.
        preg_match_all('#href="/blog/([^"\#]+)"#', $body, $links);
        foreach ($links[1] as $linked) {
            expect($slugs)->toContain($linked);
        }
    }
});

it('gives a launch placeholder its full text and leaves an edited article alone', function () {
    $this->seed(SeoContentSeeder::class);

    $placeholder = Article::where('slug', 'graduate-jobs-harare')->firstOrFail();
    $placeholder->update(['title' => 'Old short title', 'body' => '<p>A few lines only.</p>']);

    $edited = Article::where('slug', 'cv-with-no-experience')->firstOrFail();
    $own = '<p>'.implode(' ', array_fill(0, 400, 'word')).'</p>';
    $edited->update(['title' => 'The editor rewrote this', 'body' => $own]);

    $this->seed(SeoContentSeeder::class);

    expect($placeholder->refresh()->title)->toBe('Graduate Jobs in Harare: Where to Look and How to Get Hired')
        ->and(str_word_count(strip_tags($placeholder->body)))->toBeGreaterThan(800)
        ->and($edited->refresh()->title)->toBe('The editor rewrote this')
        ->and($edited->body)->toBe($own);
});

it('shows a guide on the blog with its sections listed', function () {
    $this->seed(SeoContentSeeder::class);

    $this->get('/blog/job-scams-zimbabwe-how-to-spot')
        ->assertOk()
        ->assertSee('Job Scams in Zimbabwe: How to Spot a Fake Vacancy')
        ->assertSee('In this article')
        ->assertSee('The one rule that catches most scams');
});
