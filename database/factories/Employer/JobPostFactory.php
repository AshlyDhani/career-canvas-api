<?php

namespace Database\Factories\Employer;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JobPost>
 */
class JobPostFactory extends Factory
{
    protected $model = JobPost::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $title = fake()->jobTitle();

        return [
            'employer_profile_id' => EmployerProfile::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'description' => fake()->paragraphs(3, true),
            'location' => fake()->city().', Zimbabwe',
            'employment_type' => fake()->randomElement(['full_time', 'part_time', 'contract', 'internship']),
            'level' => fake()->randomElement(['entry', 'mid', 'senior']),
            'mode' => fake()->randomElement(['onsite', 'remote', 'hybrid']),
            'category' => fake()->randomElement(['Engineering', 'Sales & Marketing', 'Management & Executive', 'Accounting & Finance']),
            'hub' => fake()->randomElement(['zimbabwe', 'cruise-ship', 'remote']),
            'salary_min' => 50000,
            'salary_max' => 90000,
            'salary_currency' => 'USD',
            'salary_period' => 'year',
            'status' => JobPostStatus::Draft->value,
        ];
    }

    public function live(): static
    {
        return $this->state(fn () => [
            'status' => JobPostStatus::Live->value,
            'approved_at' => now(),
            'published_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => JobPostStatus::Pending->value]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => JobPostStatus::Live->value,
            'approved_at' => now()->subDays(60),
            'published_at' => now()->subDays(60),
            'expires_at' => now()->subDay(),
        ]);
    }
}
