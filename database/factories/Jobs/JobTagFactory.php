<?php

namespace Database\Factories\Jobs;

use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\JobTag;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JobTag>
 */
class JobTagFactory extends Factory
{
    protected $model = JobTag::class;

    public function definition(): array
    {
        $label = fake()->unique()->word();

        return [
            'job_listing_id' => Job::factory(),
            'label' => Str::title($label),
            'slug' => Str::slug($label),
        ];
    }
}
