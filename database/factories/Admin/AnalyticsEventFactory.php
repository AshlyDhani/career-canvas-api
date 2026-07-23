<?php

namespace Database\Factories\Admin;

use App\Domains\Admin\Models\AnalyticsEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnalyticsEvent>
 */
class AnalyticsEventFactory extends Factory
{
    protected $model = AnalyticsEvent::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_type' => fake()->randomElement(['job_view', 'search', 'application', 'cv_download']),
            'hub' => fake()->randomElement(['zimbabwe', 'cruise-ship', 'remote']),
            'occurred_at' => now(),
        ];
    }

    public function ofType(string $type): static
    {
        return $this->state(fn () => ['event_type' => $type]);
    }

    public function inHub(string $hub): static
    {
        return $this->state(fn () => ['hub' => $hub]);
    }
}
