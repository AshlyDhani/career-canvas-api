<?php

namespace App\Domains\Monetization\Models;

use App\Domains\Monetization\Enums\PaymentMethod;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Enums\PaymentStatus;
use App\Models\User;
use Database\Factories\Monetization\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — a manually-confirmed payment (Module 10). The unit the whole
 * monetisation layer turns on: a payer submits it as `pending`, an admin flips
 * it to `confirmed`, and confirmation fulfils the purchase (see PaymentFulfillment).
 */
class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'purpose',
        'method',
        'reference',
        'amount',
        'currency',
        'payable_type',
        'payable_id',
        'status',
        'confirmed_by',
        'confirmed_at',
        'admin_note',
        'metadata',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'purpose' => PaymentPurpose::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'confirmed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isConfirmed(): bool
    {
        return $this->status === PaymentStatus::Confirmed;
    }

    public function isPending(): bool
    {
        return $this->status === PaymentStatus::Pending;
    }

    /**
     * @param  Builder<Payment>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', PaymentStatus::Pending->value);
    }

    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }
}
