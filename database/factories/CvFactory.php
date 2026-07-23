<?php

namespace Database\Factories;

use App\Domains\Candidate\Enums\CvVisibility;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Models\CvTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cv>
 */
class CvFactory extends Factory
{
    protected $model = Cv::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->candidate(),
            // Prefer an existing seeded template; fall back to making one.
            'cv_template_id' => CvTemplate::query()->inRandomOrder()->value('id')
                ?? CvTemplate::factory(),
            'title' => fake()->randomElement(['My CV', 'Software CV', 'Finance CV']),
            'visibility' => CvVisibility::Hidden->value,
            'is_primary' => false,
        ];
    }

    public function visible(): static
    {
        return $this->state(fn () => ['visibility' => CvVisibility::Visible->value]);
    }

    public function anonymous(): static
    {
        return $this->state(fn () => ['visibility' => CvVisibility::Anonymous->value]);
    }
}
