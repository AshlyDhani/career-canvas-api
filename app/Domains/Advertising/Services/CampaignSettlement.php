<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Monetization\Services\PaynowGateway;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Moves a booking's payment from pending to paid or failed, exactly once, then
 * lets the advert start if its artwork is already approved.
 */
class CampaignSettlement
{
    public function __construct(
        private readonly PaynowGateway $paynow,
        private readonly CampaignPlacement $placement,
        private readonly CampaignMailer $mailer,
    ) {}

    /** Re-check an unsettled payment directly with Paynow (its callback can be late or lost). */
    public function refresh(AdCampaign $campaign): AdCampaign
    {
        if ($campaign->payment_status !== AdCampaign::PAY_PENDING || ! $campaign->paynow_poll_url) {
            return $campaign;
        }

        try {
            $data = $this->paynow->poll($campaign->toCharge());
        } catch (Throwable $e) {
            report($e);

            return $campaign;
        }

        return $data ? $this->apply($campaign, $data) : $campaign;
    }

    /**
     * Apply a payload whose hash has ALREADY been verified. The amount is
     * never read from it: ours is the booking's amount.
     *
     * @param  array<string, string>  $data
     */
    public function apply(AdCampaign $campaign, array $data): AdCampaign
    {
        $status = (string) ($data['status'] ?? '');

        if ($this->paynow->isPaid($status)) {
            return $this->markPaid($campaign, $data['paynowreference'] ?? null);
        }

        if ($this->paynow->isFailed($status)) {
            AdCampaign::whereKey($campaign->getKey())
                ->where('payment_status', AdCampaign::PAY_PENDING)
                ->update(['payment_status' => AdCampaign::PAY_FAILED]);
        }

        return $campaign->refresh();
    }

    /**
     * Record the payment. Also how the office settles a bank transfer by hand.
     * A booking that is already paid is left as it is.
     */
    public function markPaid(AdCampaign $campaign, ?string $reference = null): AdCampaign
    {
        $justPaid = DB::transaction(function () use ($campaign, $reference): bool {
            $fresh = AdCampaign::whereKey($campaign->getKey())->lockForUpdate()->first();

            if ($fresh === null || $fresh->isPaid()) {
                return false;
            }

            $fresh->forceFill([
                'payment_status' => AdCampaign::PAY_PAID,
                'paid_at' => now(),
                'paynow_reference' => filled($reference) ? $reference : $fresh->paynow_reference,
            ])->save();

            return true;
        });

        $campaign->refresh();

        if ($justPaid) {
            $campaign = $this->placement->activate($campaign);
            $this->mailer->paid($campaign);
        }

        return $campaign;
    }
}
