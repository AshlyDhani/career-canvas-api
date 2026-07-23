<?php

namespace Database\Factories;

use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Models\SavedJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedJob>
 */
class SavedJobFactory extends Factory
{
    protected $model = SavedJob::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->candidate(),
            'job_source' => JobSource::Listing->value,
            'job_id' => fake()->unique()->numberBetween(1, 100000),
            'hub' => fake()->randomElement(Hub::values()),
            'job_title' => fake()->jobTitle(),
            'company_name' => fake()->company(),
            'location' => 'Harare',
        ];
    }
}
