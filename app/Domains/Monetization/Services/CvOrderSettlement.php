<?php

namespace App\Domains\Monetization\Services;

use App\Domains\Monetization\Models\CvOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Moves a CvOrder pending -> paid/failed from a Paynow-verified payload, exactly once. */
class CvOrderSettlement
{
    public function __construct(private readonly PaynowGateway $paynow) {}

    /** Re-check a pending order directly with Paynow (the result callback can be late or lost). */
    public function refresh(CvOrder $order): CvOrder
    {
        if ($order->status !== CvOrder::PENDING || ! $order->paynow_poll_url) {
            return $order;
        }

        try {
            $data = $this->paynow->poll($order->toCharge());
        } catch (Throwable $e) {
            report($e);

            return $order;
        }

        return $data ? $this->apply($order, $data) : $order;
    }

    /**
     * Apply a payload whose hash has ALREADY been verified. Never trust an
     * unverified body, and never trust the amount: ours is the order's amount.
     *
     * @param  array<string, string>  $data
     */
    public function apply(CvOrder $order, array $data): CvOrder
    {
        $status = (string) ($data['status'] ?? '');
        $justPaid = false;

        DB::transaction(function () use ($order, $data, $status, &$justPaid) {
            $fresh = CvOrder::whereKey($order->id)->lockForUpdate()->first();

            if ($fresh->status !== CvOrder::PENDING) {
                return; // already settled; callback and poll can both arrive
            }

            if ($this->paynow->isPaid($status)) {
                $fresh->forceFill([
                    'status' => CvOrder::PAID,
                    'paid_at' => now(),
                    'paynow_reference' => $data['paynowreference'] ?? $fresh->paynow_reference,
                ])->save();
                $justPaid = true;
            } elseif ($this->paynow->isFailed($status)) {
                $fresh->forceFill(['status' => CvOrder::FAILED])->save();
            }
        });

        $order->refresh();

        if ($justPaid) {
            $this->notify($order);
        }

        return $order;
    }

    private function notify(CvOrder $order): void
    {
        $amount = number_format($order->amount / 100, 2);
        $package = ucfirst($order->package);
        $site = config('app.name');

        try {
            Mail::raw(
                "Hi {$order->name},\n\nThanks, we have received your payment of {$order->currency} {$amount} for the {$package} CV writing package (order CV-{$order->id}).\n\nA writer will contact you on this email within one working day to collect your details.\n\n{$site}",
                fn ($m) => $m->to($order->email)->subject("Payment received: {$package} CV package"),
            );

            if ($admin = config('monetization.cv_order_notify_email')) {
                Mail::raw(
                    "New paid CV order CV-{$order->id}\n\nPackage: {$package}\nAmount: {$order->currency} {$amount}\nName: {$order->name}\nEmail: {$order->email}\nPhone: ".($order->phone ?: 'n/a')."\nPaynow ref: ".($order->paynow_reference ?: 'n/a'),
                    fn ($m) => $m->to($admin)->subject("Paid CV order CV-{$order->id} ({$package})"),
                );
            }
        } catch (Throwable $e) {
            // A mail outage must never undo or hide a successful payment.
            Log::error('CV order paid but notification failed', ['order' => $order->id, 'error' => $e->getMessage()]);
        }
    }
}
