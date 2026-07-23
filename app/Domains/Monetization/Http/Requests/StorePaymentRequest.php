<?php

namespace App\Domains\Monetization\Http\Requests;

use App\Domains\Monetization\Enums\PaymentMethod;
use App\Domains\Monetization\Enums\PaymentPurpose;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A payer submitting a manual payment for confirmation. `status`, `confirmed_*`
 * are never client-settable — they are stamped server-side on admin confirmation.
 */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'purpose' => ['required', Rule::in(PaymentPurpose::values())],
            'method' => ['required', Rule::in(PaymentMethod::values())],
            'reference' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['nullable', 'string', 'size:3'],
            'payable_type' => ['nullable', 'string', 'max:64'],
            'payable_id' => ['nullable', 'integer', 'min:1'],
            // Purpose-specific fulfilment hints (e.g. credits, placement_type, hub).
            'metadata' => ['nullable', 'array'],
        ];
    }
}
