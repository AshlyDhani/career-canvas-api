<?php

namespace Database\Factories\Admin;

use App\Domains\Admin\Enums\ModerationStatus;
use App\Domains\Admin\Enums\ModerationType;
use App\Domains\Admin\Models\ModerationItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModerationItem>
 */
class ModerationItemFactory extends Factory
{
    protected $model = ModerationItem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'type' => ModerationType::JobReport->value,
            'subject_type' => 'job_report',
            'subject_id' => fake()->numberBetween(1, 1000),
            'status' => ModerationStatus::Pending->value,
            'priority' => 1,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn () => [
            'status' => ModerationStatus::Approved->value,
            'resolved_at' => now(),
        ]);
    }
}
