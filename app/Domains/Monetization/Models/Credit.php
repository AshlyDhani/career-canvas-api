<?php

namespace App\Domains\Monetization\Models;

use App\Domains\Monetization\Enums\CreditReason;
use App\Models\User;
use Database\Factories\Monetization\CreditFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — one entry in the employer credit ledger (Module 10). Append-only;
 * write through App\Domains\Monetization\Services\CreditLedger so `balance_after`
 * stays consistent. Never edit or delete a row — corrections are new entries.
 */
class Credit extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'delta',
        'balance_after',
        'reason',
        'note',
        'source_type',
        'source_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'balance_after' => 'integer',
            'reason' => CreditReason::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): CreditFactory
    {
        return CreditFactory::new();
    }
}
