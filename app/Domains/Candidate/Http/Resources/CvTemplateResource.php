<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\CvTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CvTemplate
 */
class CvTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'is_premium' => $this->is_premium,
            'sort_order' => $this->sort_order,
        ];
    }
}
