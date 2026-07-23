<?php

namespace App\Domains\Admin\Http\Resources;

use App\Domains\Admin\Models\ModerationItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ModerationItem
 */
class ModerationItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'status' => $this->status->value,
            'priority' => $this->priority,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'reported_by_user_id' => $this->reported_by_user_id,
            'resolved_by_user_id' => $this->resolved_by_user_id,
            'resolved_at' => $this->resolved_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
