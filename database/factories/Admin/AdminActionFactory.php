<?php

namespace Database\Factories\Admin;

use App\Domains\Admin\Models\AdminAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminAction>
 */
class AdminActionFactory extends Factory
{
    protected $model = AdminAction::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'admin_user_id' => User::factory()->state(['role' => 'admin']),
            'action' => fake()->randomElement(['confirm_payment', 'approve_employer', 'approve_job']),
            'subject_type' => 'Payment',
            'subject_id' => fake()->numberBetween(1, 1000),
        ];
    }
}
