<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\SavedJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SavedJob
 */
class SavedJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_source' => $this->job_source->value,
            'job_id' => $this->job_id,
            'hub' => $this->hub,
            'job_title' => $this->job_title,
            'company_name' => $this->company_name,
            'location' => $this->location,
            'saved_at' => $this->created_at?->toISOString(),
        ];
    }
}
