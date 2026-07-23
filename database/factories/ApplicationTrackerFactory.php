<?php

namespace Database\Factories;

use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApplicationTracker>
 */
class ApplicationTrackerFactory extends Factory
{
    protected $model = ApplicationTracker::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->candidate(),
            'job_source' => JobSource::Listing->value,
            'job_id' => fake()->numberBetween(1, 100000),
            'hub' => fake()->randomElement(Hub::values()),
            'status' => ApplicationStatus::Saved->value,
            'job_title' => fake()->jobTitle(),
            'company_name' => fake()->company(),
            'location' => 'Harare',
            'job_url' => fake()->url(),
            'notes' => null,
            'applied_at' => null,
        ];
    }
}
