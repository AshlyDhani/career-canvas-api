<?php

namespace App\Domains\Jobs\Http\Resources;

use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\PublicSector;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compact listing shape for cards/grids. Deliberately close to the frontend
 * `FeaturedJob` type (src/lib/site-data.ts) in snake_case so jobs.tsx /
 * index.tsx can drop their mock arrays. See docs/API.md for conventions.
 *
 * @mixin Job
 */
class JobListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'hub' => $this->whenLoaded('hub', fn () => $this->hub->slug),
            'company' => $this->whenLoaded('company', fn () => $this->company?->name),
            'logo' => $this->whenLoaded('company', fn () => $this->company?->logo),
            // A public sector employer with no logo of its own gets the coat of arms.
            'logo_url' => $this->whenLoaded('company', fn () => PublicSector::logoUrlFor($this->company) ?? $this->company?->logo_url),
            'logo_bg' => $this->whenLoaded('company', fn () => $this->company?->logo_bg),
            'logo_fg' => $this->whenLoaded('company', fn () => $this->company?->logo_fg),
            'logo_bordered' => $this->whenLoaded('company', fn () => (bool) $this->company?->logo_bordered),
            'category' => $this->whenLoaded('category', fn () => $this->category?->name),
            'location' => $this->location_label,
            'remote' => (bool) $this->is_remote,
            'type' => $this->employment_type,
            'level' => $this->experience_level,
            'work_mode' => $this->work_mode,
            'salary' => $this->salary_display,
            'competitive' => (bool) $this->salary_is_competitive,
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->pluck('label')->values()),
            'featured' => (bool) $this->is_featured,
            'source' => $this->source_name,
            'posted' => $this->published_at?->diffForHumans(['short' => true]),
            'is_closed' => $this->isClosed(),
            'published_at' => $this->published_at?->toISOString(),
            'deadline_at' => $this->deadline_at?->toISOString(),
        ];
    }
}
