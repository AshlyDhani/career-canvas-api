<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\JobAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JobAlert
 */
class JobAlertResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hub' => $this->hub,
            'keywords' => $this->keywords,
            'filters' => $this->filters ?? [],
            'frequency' => $this->frequency->value,
            'is_active' => $this->is_active,
            'last_sent_at' => $this->last_sent_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
