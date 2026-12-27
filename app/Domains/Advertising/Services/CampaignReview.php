<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Advertising\Models\AdCampaign;
use App\Models\User;

/**
 * What the office decides about a booking: its artwork is fine, it needs a
 * change, or the booking is off. Each decision is written to the admin log.
 */
class CampaignReview
{
    public function __construct(
        private readonly CampaignPlacement $placement,
        private readonly CampaignMailer $mailer,
        private readonly AdminAudit $audit,
    ) {}

    /** The artwork is fine. A paid booking goes live (or waits for its start date). */
    public function approve(AdCampaign $campaign, User $by): AdCampaign
    {
        $campaign->forceFill([
            'review_status' => AdCampaign::REVIEW_APPROVED,
            'review_note' => null,
            'reviewed_at' => now(),
            'reviewed_by' => $by->getKey(),
        ])->save();

        $campaign = $this->placement->activate($campaign);

        $this->audit->record($by, 'advert.approved', $campaign);
        $this->mailer->approved($campaign);

        return $campaign;
    }

    /** The artwork needs a change. The client is told what, and can upload it again. */
    public function reject(AdCampaign $campaign, User $by, string $note): AdCampaign
    {
        $campaign->forceFill([
            'review_status' => AdCampaign::REVIEW_REJECTED,
            'review_note' => trim($note),
            'reviewed_at' => now(),
            'reviewed_by' => $by->getKey(),
        ])->save();

        $this->placement->withdraw($campaign);

        $this->audit->record($by, 'advert.rejected', $campaign, trim($note));
        $this->mailer->rejected($campaign);

        return $campaign->refresh();
    }

    /** Call the booking off. Any refund is made outside the site. */
    public function cancel(AdCampaign $campaign, User $by, ?string $note = null): AdCampaign
    {
        $campaign->forceFill(['cancelled_at' => now()])->save();

        $this->placement->withdraw($campaign);
        $this->audit->record($by, 'advert.cancelled', $campaign, $note);

        return $campaign->refresh();
    }
}
