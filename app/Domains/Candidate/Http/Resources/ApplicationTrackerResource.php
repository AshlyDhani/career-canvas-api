<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\ApplicationTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApplicationTracker
 */
class ApplicationTrackerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_source' => $this->job_source?->value,
            'job_id' => $this->job_id,
            'hub' => $this->hub,
            'status' => $this->status->value,
            'job_title' => $this->job_title,
            'company_name' => $this->company_name,
            'location' => $this->location,
            'job_url' => $this->job_url,
            'notes' => $this->notes,
            'applied_at' => $this->applied_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
