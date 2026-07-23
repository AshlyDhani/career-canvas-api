<?php

namespace App\Domains\Jobs\Http\Resources;

use App\Domains\Jobs\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Company
 */
class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'logo' => $this->logo,
            'logo_bg' => $this->logo_bg,
            'logo_fg' => $this->logo_fg,
            'logo_bordered' => (bool) $this->logo_bordered,
            'industry' => $this->industry,
            'size' => $this->size,
            'location' => $this->location,
            'website' => $this->website,
            'description' => $this->description,
            'is_featured' => (bool) $this->is_featured,
            'jobs_count' => $this->when($this->jobs_count !== null, fn () => (int) $this->jobs_count),
        ];
    }
}
