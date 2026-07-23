<?php

namespace Database\Factories\Aggregation;

use App\Domains\Aggregation\Enums\RawListingStatus;
use App\Domains\Aggregation\Models\RawListing;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\Fingerprint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RawListing>
 */
class RawListingFactory extends Factory
{
    protected $model = RawListing::class;

    public function definition(): array
    {
        $title = $this->faker->jobTitle();
        $company = $this->faker->company();
        $location = $this->faker->city();

        return [
            'source_id' => Source::factory(),
            'source_run_id' => null,
            'external_id' => $this->faker->uuid(),
            'fingerprint' => Fingerprint::make($title, $company, $location),
            'content_hash' => sha1($this->faker->sentence()),
            'title' => $title,
            'company' => $company,
            'location' => $location,
            'url' => $this->faker->url(),
            'apply_url' => $this->faker->url(),
            'payload' => ['title' => $title],
            'status' => RawListingStatus::Pending->value,
            'job_listing_id' => null,
            'fetched_at' => now(),
            'promoted_at' => null,
        ];
    }
}
