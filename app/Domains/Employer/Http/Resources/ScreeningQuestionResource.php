<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\ScreeningQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ScreeningQuestion
 */
class ScreeningQuestionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_post_id' => $this->job_post_id,
            'question' => $this->question,
            'type' => $this->type,
            'options' => $this->options,
            'is_required' => $this->is_required,
            'position' => $this->position,
        ];
    }
}
