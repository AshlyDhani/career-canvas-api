<?php

namespace App\Domains\Employer\Http\Requests;

use App\Domains\Employer\Http\Requests\Concerns\EmployerFieldRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmployerProfileRequest extends FormRequest
{
    use EmployerFieldRules;

    public function authorize(): bool
    {
        return true; // role enforced by route middleware; one-profile rule in controller
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            // The listed company they picked as theirs, and the work email that
            // proves it (CompanyClaims). Not profile fields. Sending the key
            // as null says "none of the listed ones".
            'claim_company_id' => ['sometimes', 'nullable', 'integer', 'exists:companies,id'],
            'claim_email' => ['sometimes', 'nullable', 'email', 'max:255'],
        ] + $this->companyFieldRules();
    }
}
