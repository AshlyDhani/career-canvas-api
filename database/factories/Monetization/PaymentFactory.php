<?php

namespace Database\Factories\Monetization;

use App\Domains\Monetization\Enums\PaymentMethod;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'employer']),
            'purpose' => PaymentPurpose::CreditTopup->value,
            'method' => fake()->randomElement(PaymentMethod::values()),
            'reference' => strtoupper(fake()->bothify('TXN-####-????')),
            'amount' => fake()->numberBetween(100, 10000),
            'currency' => 'USD',
            'status' => PaymentStatus::Pending->value,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Confirmed->value,
            'confirmed_at' => now(),
        ]);
    }

    public function forPurpose(PaymentPurpose $purpose): static
    {
        return $this->state(fn () => ['purpose' => $purpose->value]);
    }
}
