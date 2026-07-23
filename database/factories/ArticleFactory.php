<?php

namespace Database\Factories;

use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    protected $model = Article::class;

    public function definition(): array
    {
        $title = rtrim($this->faker->unique()->sentence(6), '.');

        return [
            'article_category_id' => ArticleCategory::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.$this->faker->unique()->numberBetween(1, 99999),
            'excerpt' => $this->faker->sentence(18),
            'body' => collect($this->faker->paragraphs(6))
                ->map(fn (string $p): string => "<p>{$p}</p>")
                ->implode("\n"),
            'hub' => null,
            'author_name' => $this->faker->name(),
            'cover_image_url' => null,
            'meta_title' => null,
            'meta_description' => null,
            'og_image_url' => null,
            'status' => 'published',
            'noindex' => false,
            'published_at' => now()->subDays($this->faker->numberBetween(1, 120)),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
    }

    public function noindex(): static
    {
        return $this->state(fn () => ['noindex' => true]);
    }

    public function scheduled(): static
    {
        return $this->state(fn () => ['published_at' => now()->addDays(7)]);
    }

    public function inHub(string $hub): static
    {
        return $this->state(fn () => ['hub' => $hub]);
    }
}
