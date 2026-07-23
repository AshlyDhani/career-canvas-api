<?php

namespace App\Domains\Monetization\Http\Resources;

use App\Domains\Monetization\Models\FeaturedPlacement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FeaturedPlacement
 */
class FeaturedPlacementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'placement_type' => $this->placement_type->value,
            'placeable_type' => $this->placeable_type,
            'placeable_id' => $this->placeable_id,
            'hub' => $this->hub,
            'priority' => $this->priority,
            'status' => $this->status->value,
            'is_live' => $this->isLive(),
            'starts_at' => $this->starts_at?->toISOString(),
            'ends_at' => $this->ends_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
