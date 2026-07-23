<?php

namespace Database\Factories\Monetization;

use App\Domains\Monetization\Enums\ContactAccessStatus;
use App\Domains\Monetization\Models\ContactAccessPurchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactAccessPurchase>
 */
class ContactAccessPurchaseFactory extends Factory
{
    protected $model = ContactAccessPurchase::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'employer']),
            'candidate_user_id' => User::factory()->state(['role' => 'candidate']),
            'credits_spent' => 5,
            'status' => ContactAccessStatus::Pending->value,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => ContactAccessStatus::Active->value,
            'activated_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);
    }
}
