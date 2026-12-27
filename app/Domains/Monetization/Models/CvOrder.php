<?php

namespace App\Domains\Monetization\Models;

use Illuminate\Database\Eloquent\Model;

/** A guest CV-writing order paid through Paynow. */
class CvOrder extends Model
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';

    protected $fillable = [
        'public_token', 'name', 'email', 'phone', 'package', 'amount', 'currency',
        'payment_method', 'status', 'paynow_reference', 'paynow_poll_url', 'paid_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime'];
    }

    public function toCharge(): \App\Domains\Monetization\Services\PaynowCharge
    {
        return new \App\Domains\Monetization\Services\PaynowCharge(
            reference: 'CV-'.$this->id,
            amount: $this->amount,
            currency: $this->currency,
            email: $this->email,
            info: 'CV writing: '.ucfirst($this->package),
            resultUrl: route('monetization.cv-orders.callback', $this->public_token),
            returnUrl: rtrim((string) config('seo.frontend_url'), '/').'/cv/order/'.$this->public_token,
            pollUrl: $this->paynow_poll_url,
        );
    }

    public function isPaid(): bool
    {
        return $this->status === self::PAID;
    }
}
