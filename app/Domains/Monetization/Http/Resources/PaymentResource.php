<?php

namespace App\Domains\Monetization\Http\Resources;

use App\Domains\Monetization\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'purpose' => $this->purpose->value,
            'method' => $this->method->value,
            'reference' => $this->reference,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'payable_type' => $this->payable_type,
            'payable_id' => $this->payable_id,
            'status' => $this->status->value,
            'confirmed_by' => $this->confirmed_by,
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'admin_note' => $this->admin_note,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
