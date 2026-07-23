<?php

namespace Database\Factories\Monetization;

use App\Domains\Monetization\Enums\AdType;
use App\Domains\Monetization\Models\AdPlacement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdPlacement>
 */
class AdPlacementFactory extends Factory
{
    protected $model = AdPlacement::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'slot' => fake()->randomElement(['home_top', 'jobs_sidebar', 'article_inline']),
            'type' => AdType::AdSense->value,
            'hub' => null,
            'is_active' => true,
            'position' => 0,
            'adsense_client' => 'ca-pub-'.fake()->numerify('################'),
            'adsense_slot' => fake()->numerify('##########'),
        ];
    }

    public function banner(): static
    {
        return $this->state(fn () => [
            'type' => AdType::Banner->value,
            'adsense_client' => null,
            'adsense_slot' => null,
            'image_path' => 'ads/banner.png',
            'target_url' => fake()->url(),
            'alt_text' => fake()->sentence(3),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
