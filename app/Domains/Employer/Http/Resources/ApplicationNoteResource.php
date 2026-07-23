<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\ApplicationNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApplicationNote
 */
class ApplicationNoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'author_user_id' => $this->author_user_id,
            'author_name' => $this->whenLoaded('author', fn () => $this->author->name),
            'body' => $this->body,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
