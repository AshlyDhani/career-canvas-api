<?php

namespace App\Domains\Monetization\Models;

use App\Domains\Monetization\Services\PaynowCharge;
use Illuminate\Database\Eloquent\Model;

/** A paid promotion of one direct job post, settled through Paynow. */
class JobBoost extends Model
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';

    protected $fillable = [
        'public_token', 'user_id', 'job_post_id', 'tier', 'amount', 'currency', 'payment_method',
        'status', 'paynow_reference', 'paynow_poll_url', 'paid_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime'];
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function toCharge(string $email, string $title): PaynowCharge
    {
        return new PaynowCharge(
            reference: 'BOOST-'.$this->id,
            amount: $this->amount,
            currency: $this->currency,
            email: $email,
            info: ucfirst($this->tier).' boost: '.mb_substr($title, 0, 60),
            resultUrl: route('monetization.boosts.callback', $this->public_token),
            returnUrl: rtrim((string) config('seo.frontend_url'), '/').'/employer/dashboard?boost='.$this->public_token,
            pollUrl: $this->paynow_poll_url,
        );
    }
}
