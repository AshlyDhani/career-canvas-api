<?php

namespace App\Domains\Monetization\Http\Resources;

use App\Domains\Monetization\Models\Credit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Credit
 */
class CreditResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'delta' => $this->delta,
            'balance_after' => $this->balance_after,
            'reason' => $this->reason->value,
            'note' => $this->note,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
