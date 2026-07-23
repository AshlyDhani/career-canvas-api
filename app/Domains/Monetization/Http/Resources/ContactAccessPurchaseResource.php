<?php

namespace App\Domains\Monetization\Http\Resources;

use App\Domains\Monetization\Models\ContactAccessPurchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ContactAccessPurchase
 */
class ContactAccessPurchaseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'candidate_user_id' => $this->candidate_user_id,
            'contact_unlock_request_id' => $this->contact_unlock_request_id,
            'payment_id' => $this->payment_id,
            'credits_spent' => $this->credits_spent,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'is_active' => $this->isActive(),
            'activated_at' => $this->activated_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
