<?php

namespace App\Domains\Monetization\Models;

use App\Domains\Monetization\Enums\ContactAccessStatus;
use App\Models\User;
use Database\Factories\Monetization\ContactAccessPurchaseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — the paid half of Stream C's consent gate (Module 10). Records that
 * an employer bought access to a candidate's contact. Access is only granted
 * when BOTH this purchase is `active` AND the candidate accepted the Stream C
 * contact_unlock_request. `contact_unlock_request_id` references that row by
 * value (no FK, §3).
 */
class ContactAccessPurchase extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'candidate_user_id',
        'contact_unlock_request_id',
        'payment_id',
        'credits_spent',
        'amount',
        'currency',
        'status',
        'activated_at',
        'expires_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ContactAccessStatus::class,
            'credits_spent' => 'integer',
            'amount' => 'integer',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** The paying employer. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_user_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isActive(): bool
    {
        return $this->status === ContactAccessStatus::Active
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    protected static function newFactory(): ContactAccessPurchaseFactory
    {
        return ContactAccessPurchaseFactory::new();
    }
}
