<?php

namespace App\Domains\Aggregation\Http\Resources;

use App\Domains\Aggregation\Models\Source;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Source
 */
class SourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'hub_slug' => $this->hub_slug,
            'adapter' => $this->adapter,
            'website_url' => $this->website_url,
            'is_enabled' => $this->is_enabled,
            'robots_allowed' => $this->robots_allowed,
            'robots_notes' => $this->robots_notes,
            'tos_notes' => $this->tos_notes,
            'fetch_frequency_minutes' => $this->fetch_frequency_minutes,
            'is_due' => $this->isDue(),
            'last_run_at' => $this->last_run_at?->toISOString(),
            'last_success_at' => $this->last_success_at?->toISOString(),
            'raw_listings_count' => $this->when($this->raw_listings_count !== null, fn () => (int) $this->raw_listings_count),
            'recent_runs' => SourceRunResource::collection($this->whenLoaded('runs')),
        ];
    }
}
