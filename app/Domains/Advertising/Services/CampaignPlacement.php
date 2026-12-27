<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Support\CreativeSpec;
use Illuminate\Support\Facades\DB;

/**
 * Puts a booking on the site and takes it off again.
 *
 * The site shows partner adverts from the `promotions` table (see
 * App\Domains\Admin\Services\Promotions). A booking that is both paid and
 * approved gets one row there, marked as a client's booked placement, with the
 * booking's dates on it: the promotion then starts and stops by itself, and
 * counts its own views and clicks, which CampaignStats reads back.
 *
 * This is the only class that knows how a booking maps onto a promotion.
 */
class CampaignPlacement
{
    /**
     * Start the run if the booking is ready for it. Safe to call after every
     * step (payment, approval, new artwork): it does nothing until the booking
     * is paid and approved, and never makes a second promotion.
     */
    public function activate(AdCampaign $campaign): AdCampaign
    {
        DB::transaction(function () use ($campaign): void {
            $fresh = AdCampaign::whereKey($campaign->getKey())->lockForUpdate()->first();

            if ($fresh === null || ! $fresh->isPaid() || ! $fresh->isApproved() || $fresh->isCancelled()) {
                return;
            }

            // The clock starts when it goes live, never before the day the client asked for.
            $start = $fresh->starts_at ?? now()->max($fresh->requested_start?->copy()->startOfDay() ?? now());
            $end = $fresh->ends_at ?? $start->copy()->addDays($fresh->days);

            $attributes = $this->attributes($fresh) + ['starts_at' => $start, 'ends_at' => $end, 'is_active' => true];
            $promotion = $fresh->promotion_id ? Promotion::find($fresh->promotion_id) : null;

            if ($promotion !== null) {
                $promotion->update($attributes);
            } else {
                $promotion = Promotion::create($attributes);
            }

            $fresh->forceFill(['promotion_id' => $promotion->getKey(), 'starts_at' => $start, 'ends_at' => $end])->save();
        });

        return $campaign->refresh();
    }

    /** Take it off the site (cancelled, or its artwork was rejected after it started). */
    public function withdraw(AdCampaign $campaign): void
    {
        if ($campaign->promotion_id) {
            Promotion::find($campaign->promotion_id)?->update(['is_active' => false]);
        }
    }

    /**
     * The booking as a promotion.
     *
     * @return array<string, mixed>
     */
    public function attributes(AdCampaign $campaign): array
    {
        $spec = CreativeSpec::for($campaign->kind, $campaign->shape)['images'];
        $card = $campaign->kind === Promotion::KIND_CARD;

        return [
            'name' => $campaign->company.': '.$campaign->package_name.' ('.$campaign->reference().')',
            'partner' => $campaign->company,
            'kind' => $campaign->kind,
            // Marked as sponsored, and its clicks leave through /go/{id}, which counts them.
            'is_affiliate' => true,
            // A client's paid placement: it has its positions ahead of AdSense and our own promotions.
            'is_booked' => true,
            'weight' => 1,
            'image_path' => $campaign->image_path,
            'narrow_image_path' => $campaign->narrow_image_path,
            // A banner is shown at the size it was sold at, however sharp the file is.
            'width' => $card ? $campaign->image_width : ($spec['image']['width'] ?? $campaign->image_width),
            'height' => $card ? $campaign->image_height : ($spec['image']['height'] ?? $campaign->image_height),
            'narrow_width' => $campaign->narrow_image_path ? ($spec['narrow_image']['width'] ?? $campaign->narrow_width) : null,
            'narrow_height' => $campaign->narrow_image_path ? ($spec['narrow_image']['height'] ?? $campaign->narrow_height) : null,
            'alt_text' => $campaign->alt_text ?: $campaign->company,
            'headline' => $campaign->headline,
            'body' => $campaign->body,
            'cta' => $campaign->cta,
            'target_url' => $campaign->target_url,
            'shapes' => [$campaign->shape],
            'positions' => array_values(array_filter((array) $campaign->positions)),
        ];
    }
}
