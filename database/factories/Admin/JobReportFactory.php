<?php

namespace Database\Factories\Admin;

use App\Domains\Admin\Enums\ReportReason;
use App\Domains\Admin\Enums\ReportStatus;
use App\Domains\Admin\Models\JobReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobReport>
 */
class JobReportFactory extends Factory
{
    protected $model = JobReport::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'reporter_user_id' => User::factory()->state(['role' => 'candidate']),
            'job_type' => fake()->randomElement(['listing', 'post']),
            'job_id' => fake()->numberBetween(1, 1000),
            'reason' => fake()->randomElement(ReportReason::values()),
            'details' => fake()->sentence(),
            'status' => ReportStatus::Pending->value,
        ];
    }

    public function anonymous(): static
    {
        return $this->state(fn () => ['reporter_user_id' => null]);
    }
}
