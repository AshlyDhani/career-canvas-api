<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Support\CvWatermark;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * OWNER representation of a built CV. Returned only to the authenticated owner,
 * so it may include everything about the CV structure. It still carries no
 * contact details - those live on the profile and are fetched separately.
 *
 * @mixin Cv
 */
class CvResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'visibility' => $this->visibility->value,
            'is_primary' => $this->is_primary,
            'template' => [
                'id' => $this->cv_template_id,
                'key' => $this->whenLoaded('template', fn () => $this->template->key),
                'name' => $this->whenLoaded('template', fn () => $this->template->name),
            ],
            'sections' => CvSectionResource::collection($this->whenLoaded('sections')),
            // True while this owner's PDFs carry the free-plan line (see CvWatermark).
            'watermarked' => CvWatermark::appliesTo($request->user()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
