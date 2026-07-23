<?php

namespace Database\Factories\Jobs;

use App\Domains\Jobs\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 100000),
            'name' => $name,
            'logo' => Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 2)) ?: 'CO',
            'logo_bg' => fake()->hexColor(),
            'logo_fg' => '#ffffff',
            'logo_bordered' => false,
            'industry' => fake()->randomElement(['Fintech', 'Telecoms', 'Healthcare', 'Mining', 'Retail']),
            'size' => fake()->randomElement(['11–50', '51–200', '201–500', '5,000+']),
            'location' => fake()->city().', Zimbabwe',
            'website' => fake()->url(),
            'description' => fake()->sentence(),
            'is_featured' => false,
        ];
    }

    public function featured(): static
    {
        return $this->state(fn () => ['is_featured' => true]);
    }
}
