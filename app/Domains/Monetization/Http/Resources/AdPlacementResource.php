<?php

namespace App\Domains\Monetization\Http\Resources;

use App\Domains\Monetization\Models\AdPlacement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public-facing ad slot payload the frontend renders. AdSense fields are
 * always present (null for banner/house); banner fields carry the creative.
 *
 * @mixin AdPlacement
 */
class AdPlacementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slot' => $this->slot,
            'type' => $this->type->value,
            'hub' => $this->hub,
            'is_active' => $this->is_active,
            'position' => $this->position,
            'adsense_client' => $this->adsense_client,
            'adsense_slot' => $this->adsense_slot,
            'image_path' => $this->image_path,
            'target_url' => $this->target_url,
            'alt_text' => $this->alt_text,
            'starts_at' => $this->starts_at?->toISOString(),
            'ends_at' => $this->ends_at?->toISOString(),
        ];
    }
}
