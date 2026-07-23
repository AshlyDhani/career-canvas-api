<?php

namespace Database\Factories\Jobs;

use App\Domains\Jobs\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 100000),
            'name' => Str::title($name),
            'blurb' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'position' => 0,
        ];
    }
}
