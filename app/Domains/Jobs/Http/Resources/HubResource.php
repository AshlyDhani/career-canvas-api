<?php

namespace App\Domains\Jobs\Http\Resources;

use App\Domains\Jobs\Models\Hub;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Hub
 */
class HubResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'tagline' => $this->tagline,
            'description' => $this->description,
            'jobs_count' => $this->when($this->jobs_count !== null, fn () => (int) $this->jobs_count),
        ];
    }
}
