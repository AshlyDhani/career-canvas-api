<?php

namespace App\Domains\Jobs\Http\Resources;

use App\Domains\Jobs\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Location
 */
class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'province' => $this->province,
            'country' => $this->country,
            'jobs_count' => $this->when($this->jobs_count !== null, fn () => (int) $this->jobs_count),
        ];
    }
}
