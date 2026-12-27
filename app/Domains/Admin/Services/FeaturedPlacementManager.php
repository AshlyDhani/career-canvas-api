<?php

namespace App\Domains\Admin\Services;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Enums\PlacementStatus;
use App\Domains\Monetization\Enums\PlacementType;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Models\User;

/**
 * Complimentary featured / sponsored placements, granted and cancelled by an
 * admin (API or panel). A job post placement also flips the post's is_featured
 * flag, which the JobPost observer carries to the public listing.
 */
class FeaturedPlacementManager
{
    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  array{placement_type?: ?string, placeable_type: string, placeable_id: int, hub?: ?string, priority?: ?int, days?: ?int}  $data
     */
    public function grant(User $admin, array $data): FeaturedPlacement
    {
        $type = ($data['placement_type'] ?? PlacementType::Featured->value) === PlacementType::Sponsored->value
            ? PlacementType::Sponsored
            : PlacementType::Featured;

        $days = (int) ($data['days'] ?? config('monetization.durations.featured_days'));

        $placement = FeaturedPlacement::create([
            'placement_type' => $type->value,
            'placeable_type' => $data['placeable_type'],
            'placeable_id' => $data['placeable_id'],
            'hub' => $data['hub'] ?? null,
            'priority' => (int) ($data['priority'] ?? 0),
            'status' => PlacementStatus::Active->value,
            'starts_at' => now(),
            'ends_at' => now()->addDays($days),
        ]);

        if ($data['placeable_type'] === 'job_post') {
            // Through the model (not a bulk update) so the observer syncs the listing.
            JobPost::find($data['placeable_id'])?->update(['is_featured' => true]);
        }

        $this->audit->record($admin, 'grant_featured_placement', $placement);

        return $placement;
    }

    public function cancel(User $admin, FeaturedPlacement $placement): FeaturedPlacement
    {
        $placement->update(['status' => PlacementStatus::Cancelled->value]);

        if ($placement->placeable_type === 'job_post') {
            $stillLive = FeaturedPlacement::live()
                ->where('placeable_type', 'job_post')
                ->where('placeable_id', $placement->placeable_id)
                ->exists();

            if (! $stillLive) {
                JobPost::find($placement->placeable_id)?->update(['is_featured' => false]);
            }
        }

        $this->audit->record($admin, 'cancel_featured_placement', $placement);

        return $placement;
    }
}
