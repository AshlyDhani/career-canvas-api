<?php

namespace Database\Factories\Monetization;

use App\Domains\Monetization\Enums\PlacementStatus;
use App\Domains\Monetization\Enums\PlacementType;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeaturedPlacement>
 */
class FeaturedPlacementFactory extends Factory
{
    protected $model = FeaturedPlacement::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'placement_type' => PlacementType::Featured->value,
            'placeable_type' => 'job_post',
            'placeable_id' => fake()->numberBetween(1, 1000),
            'user_id' => User::factory()->state(['role' => 'employer']),
            'hub' => fake()->randomElement(['zimbabwe', 'cruise-ship', 'remote']),
            'priority' => 0,
            'status' => PlacementStatus::Active->value,
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => PlacementStatus::Active->value,
            'starts_at' => now()->subDays(40),
            'ends_at' => now()->subDay(),
        ]);
    }

    public function sponsored(): static
    {
        return $this->state(fn () => ['placement_type' => PlacementType::Sponsored->value]);
    }
}
