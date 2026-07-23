<?php

namespace Database\Factories\Jobs;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Hub;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Hub>
 */
class HubFactory extends Factory
{
    protected $model = Hub::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 100000),
            'name' => Str::title($name),
            'tagline' => fake()->sentence(4),
            'description' => fake()->sentence(),
            'position' => 0,
        ];
    }

    public function zimbabwe(): static
    {
        return $this->state(fn () => [
            'slug' => HubSlug::Zimbabwe->value,
            'name' => 'Zimbabwe',
            'position' => 0,
        ]);
    }

    public function cruiseShip(): static
    {
        return $this->state(fn () => [
            'slug' => HubSlug::CruiseShip->value,
            'name' => 'Cruise Ship',
            'position' => 1,
        ]);
    }

    public function remote(): static
    {
        return $this->state(fn () => [
            'slug' => HubSlug::Remote->value,
            'name' => 'Remote',
            'position' => 2,
        ]);
    }
}
