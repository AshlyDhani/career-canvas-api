<?php

namespace App\Domains\Aggregation\Http\Resources;

use App\Domains\Aggregation\Models\SourceRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SourceRun
 */
class SourceRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source_id' => $this->source_id,
            'status' => $this->status->value,
            'started_at' => $this->started_at?->toISOString(),
            'finished_at' => $this->finished_at?->toISOString(),
            'listings_found' => $this->listings_found,
            'listings_created' => $this->listings_created,
            'listings_updated' => $this->listings_updated,
            'listings_duplicated' => $this->listings_duplicated,
            'error' => $this->error,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
