<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\CvSection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CvSection
 */
class CvSectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'heading' => $this->heading,
            'content' => $this->content ?? [],
            'sort_order' => $this->sort_order,
        ];
    }
}
