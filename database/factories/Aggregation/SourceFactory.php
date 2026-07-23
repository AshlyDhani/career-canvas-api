<?php

namespace Database\Factories\Aggregation;

use App\Domains\Aggregation\Enums\SourceAdapter;
use App\Domains\Aggregation\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    protected $model = Source::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numberBetween(1, 99999),
            'name' => $name,
            'hub_slug' => 'zimbabwe',
            'adapter' => SourceAdapter::Rss->value,
            'feed_url' => $this->faker->url().'/feed',
            'website_url' => $this->faker->url(),
            'default_currency' => 'USD',
            'is_enabled' => true,
            'robots_allowed' => true,
            'robots_notes' => 'Test fixture — robots allow.',
            'tos_notes' => 'Test fixture.',
            'fetch_frequency_minutes' => 360,
            'last_run_at' => null,
            'last_success_at' => null,
            'config' => null,
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn () => ['is_enabled' => false]);
    }

    public function robotsDisallowed(): static
    {
        return $this->state(fn () => ['robots_allowed' => false]);
    }
}
