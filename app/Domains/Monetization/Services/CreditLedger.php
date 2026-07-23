<?php

namespace App\Domains\Monetization\Services;

use App\Domains\Monetization\Enums\CreditReason;
use App\Domains\Monetization\Exceptions\InsufficientCreditsException;
use App\Domains\Monetization\Models\Credit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stream D — the employer credit ledger (Module 10). All balance changes flow
 * through here so `balance_after` stays authoritative and spends can never
 * overdraw. Reads/writes are wrapped in a transaction with a row lock on the
 * user's prior entries to keep concurrent spends consistent.
 */
class CreditLedger
{
    /** Current balance for a user (0 if they have no ledger entries yet). */
    public function balance(User $user): int
    {
        $latest = Credit::where('user_id', $user->id)->latest('id')->first();

        return $latest?->balance_after ?? 0;
    }

    /**
     * Grant credits (+delta). Returns the new ledger entry.
     */
    public function grant(User $user, int $amount, CreditReason $reason, ?string $note = null, ?string $sourceType = null, ?int $sourceId = null): Credit
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Grant amount must be positive.');
        }

        return $this->append($user, $amount, $reason, $note, $sourceType, $sourceId);
    }

    /**
     * Spend credits (-amount). Throws InsufficientCreditsException if the balance
     * would go negative.
     */
    public function spend(User $user, int $amount, CreditReason $reason, ?string $note = null, ?string $sourceType = null, ?int $sourceId = null): Credit
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Spend amount must be positive.');
        }

        return $this->append($user, -$amount, $reason, $note, $sourceType, $sourceId);
    }

    /**
     * Append one entry, recomputing balance_after under a lock so parallel
     * writers can't both read the same prior balance.
     */
    private function append(User $user, int $delta, CreditReason $reason, ?string $note, ?string $sourceType, ?int $sourceId): Credit
    {
        return DB::transaction(function () use ($user, $delta, $reason, $note, $sourceType, $sourceId) {
            $current = Credit::where('user_id', $user->id)
                ->lockForUpdate()
                ->latest('id')
                ->first()?->balance_after ?? 0;

            $next = $current + $delta;

            if ($next < 0) {
                throw new InsufficientCreditsException(
                    "Insufficient credits: balance {$current}, tried to spend ".abs($delta).'.'
                );
            }

            return Credit::create([
                'user_id' => $user->id,
                'delta' => $delta,
                'balance_after' => $next,
                'reason' => $reason->value,
                'note' => $note,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
            ]);
        });
    }
}
