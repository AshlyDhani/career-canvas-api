<?php

namespace Database\Factories\Jobs;

use App\Domains\Jobs\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        $city = fake()->unique()->city();

        return [
            'slug' => Str::slug($city).'-'.fake()->unique()->numberBetween(1, 100000),
            'name' => $city,
            'province' => fake()->state(),
            'country' => 'Zimbabwe',
            'position' => 0,
        ];
    }
}
