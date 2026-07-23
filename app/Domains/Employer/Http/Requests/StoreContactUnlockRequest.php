<?php

namespace App\Domains\Employer\Http\Requests;

use App\Domains\Shared\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An employer opening a contact-unlock request against a candidate user.
 */
class StoreContactUnlockRequest extends FormRequest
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
                // Must reference an existing user with the candidate role.
                Rule::exists('users', 'id')->where('role', Role::Candidate->value),
            ],
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
