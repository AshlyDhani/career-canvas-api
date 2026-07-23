<?php

namespace Database\Factories;

use App\Domains\Candidate\Enums\AlertFrequency;
use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Models\JobAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobAlert>
 */
class JobAlertFactory extends Factory
{
    protected $model = JobAlert::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->candidate(),
            'hub' => fake()->randomElement(Hub::values()),
            'keywords' => fake()->words(2, true),
            'filters' => ['category' => 'Technology', 'location' => 'Harare'],
            'frequency' => AlertFrequency::Daily->value,
            'is_active' => true,
            'last_sent_at' => null,
        ];
    }
}
