<?php

namespace App\Domains\Admin\Services;

use App\Domains\Monetization\Models\CvOrder;
use App\Domains\Monetization\Services\CvOrderSettlement;
use App\Models\User;

/**
 * Settling a CV writing order by hand, for the cases Paynow cannot settle on
 * its own (customer paid by transfer, the callback never arrived).
 *
 * Goes through CvOrderSettlement so a manual "paid" does exactly what a Paynow
 * "paid" does: stamps the order once and emails the customer. An order only
 * moves out of pending; paid and failed are final, as the model allows.
 */
class CvOrderReview
{
    public function __construct(
        private readonly CvOrderSettlement $settlement,
        private readonly AdminAudit $audit,
    ) {}

    public function markPaid(User $admin, CvOrder $order, ?string $reference = null): bool
    {
        if ($order->status !== CvOrder::PENDING) {
            return false;
        }

        $payload = ['status' => 'Paid'];
        if (filled($reference)) {
            $payload['paynowreference'] = $reference;
        }

        $this->settlement->apply($order, $payload);
        $this->audit->record($admin, 'mark_cv_order_paid', $order, metadata: ['reference' => $reference]);

        return $order->status === CvOrder::PAID;
    }

    public function markFailed(User $admin, CvOrder $order): bool
    {
        if ($order->status !== CvOrder::PENDING) {
            return false;
        }

        $this->settlement->apply($order, ['status' => 'Cancelled']);
        $this->audit->record($admin, 'mark_cv_order_failed', $order);

        return $order->status === CvOrder::FAILED;
    }

    /** Ask Paynow again for a pending order's result. */
    public function recheck(CvOrder $order): CvOrder
    {
        return $this->settlement->refresh($order);
    }
}
