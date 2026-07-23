<?php

namespace App\Domains\Employer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A candidate responding to an employer's contact-unlock request.
 * decision = accept | decline.
 */
class RespondContactUnlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['accept', 'decline'])],
        ];
    }
}
