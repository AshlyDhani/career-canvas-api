<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Document metadata for the owner. The raw disk path is never exposed (it is in
 * the model's $hidden); clients download via the dedicated owner-only route.
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'download_url' => url("/api/candidate/documents/{$this->id}/download"),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
