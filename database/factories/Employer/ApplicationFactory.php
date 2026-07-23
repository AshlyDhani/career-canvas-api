<?php

namespace Database\Factories\Employer;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Shared\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    protected $model = Application::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'job_post_id' => JobPost::factory(),
            'candidate_user_id' => User::factory()->state(['role' => Role::Candidate->value]),
            'status' => ApplicationStatus::New->value,
            'cover_letter' => fake()->paragraph(),
            'answers' => null,
            'applied_at' => now(),
        ];
    }
}
