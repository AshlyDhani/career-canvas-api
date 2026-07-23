<?php

namespace Database\Factories;

use App\Domains\Candidate\Models\CvTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CvTemplate>
 */
class CvTemplateFactory extends Factory
{
    protected $model = CvTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'tmpl-'.Str::random(8),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'is_premium' => false,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(1, 99),
        ];
    }
}
