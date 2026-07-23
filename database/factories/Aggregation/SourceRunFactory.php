<?php

namespace Database\Factories\Aggregation;

use App\Domains\Aggregation\Enums\RunStatus;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Models\SourceRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceRun>
 */
class SourceRunFactory extends Factory
{
    protected $model = SourceRun::class;

    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'status' => RunStatus::Success->value,
            'started_at' => now()->subMinutes(2),
            'finished_at' => now(),
            'listings_found' => 5,
            'listings_created' => 3,
            'listings_updated' => 2,
            'listings_duplicated' => 0,
            'error' => null,
        ];
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => RunStatus::Failed->value,
            'error' => 'Test failure.',
        ]);
    }
}
