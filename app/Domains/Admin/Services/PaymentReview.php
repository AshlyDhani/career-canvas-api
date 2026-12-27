<?php

namespace App\Domains\Admin\Services;

use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Models\Payment;
use App\Domains\Monetization\Services\PaymentFulfillment;
use App\Models\User;

/**
 * Manual payment confirmation, shared by the admin API and the admin panel.
 *
 * Both methods return false (and change nothing) unless the payment is still
 * pending, so a payment can never be fulfilled twice.
 */
class PaymentReview
{
    public function __construct(
        private readonly PaymentFulfillment $fulfillment,
        private readonly AdminAudit $audit,
    ) {}

    /** Mark as received and deliver what was bought (credits, placement, access). */
    public function confirm(User $admin, Payment $payment, ?string $note = null): bool
    {
        if (! $payment->isPending()) {
            return false;
        }

        $payment->update([
            'status' => PaymentStatus::Confirmed->value,
            'confirmed_by' => $admin->id,
            'confirmed_at' => now(),
            'admin_note' => $note,
        ]);

        $this->fulfillment->fulfil($payment);

        $this->audit->record($admin, 'confirm_payment', $payment, metadata: [
            'purpose' => $payment->purpose->value,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ]);

        return true;
    }

    public function reject(User $admin, Payment $payment, ?string $note = null): bool
    {
        if (! $payment->isPending()) {
            return false;
        }

        $payment->update([
            'status' => PaymentStatus::Rejected->value,
            'confirmed_by' => $admin->id,
            'confirmed_at' => now(),
            'admin_note' => $note,
        ]);

        $this->audit->record($admin, 'reject_payment', $payment);

        return true;
    }
}
