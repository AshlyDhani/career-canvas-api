<?php

namespace Database\Factories\Jobs;

use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\JobEligibilityLabel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JobEligibilityLabel>
 */
class JobEligibilityLabelFactory extends Factory
{
    protected $model = JobEligibilityLabel::class;

    public function definition(): array
    {
        $label = fake()->randomElement([
            'Open to Zimbabweans',
            'Work permit provided',
            'EU work authorisation required',
            'Open worldwide',
        ]);

        return [
            'job_listing_id' => Job::factory(),
            'label' => $label,
            'code' => Str::slug($label),
        ];
    }
}
