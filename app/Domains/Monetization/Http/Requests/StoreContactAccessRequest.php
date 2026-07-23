<?php

namespace App\Domains\Monetization\Http\Requests;

use App\Domains\Shared\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An employer purchasing contact access to a candidate. `pay_with` selects the
 * tender: `credits` debits the ledger immediately; `payment` opens a pending
 * manual payment that activates access on confirmation.
 */
class StoreContactAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'candidate_user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role', Role::Candidate->value),
            ],
            'pay_with' => ['required', Rule::in(['credits', 'payment'])],
            // Required only when paying by manual payment.
            'method' => ['required_if:pay_with,payment', 'string', 'max:64'],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
