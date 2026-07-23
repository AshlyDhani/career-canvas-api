<?php

namespace Database\Factories\Monetization;

use App\Domains\Monetization\Enums\CreditReason;
use App\Domains\Monetization\Models\Credit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Credit>
 *
 * Prefer the CreditLedger service over this factory in tests that assert on
 * balances — it keeps balance_after consistent. This factory is for standalone
 * ledger-row fixtures.
 */
class CreditFactory extends Factory
{
    protected $model = Credit::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $delta = fake()->numberBetween(1, 50);

        return [
            'user_id' => User::factory()->state(['role' => 'employer']),
            'delta' => $delta,
            'balance_after' => $delta,
            'reason' => CreditReason::Purchase->value,
        ];
    }
}
