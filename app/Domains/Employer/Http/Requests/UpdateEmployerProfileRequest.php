<?php

namespace App\Domains\Employer\Http\Requests;

use App\Domains\Employer\Http\Requests\Concerns\EmployerFieldRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployerProfileRequest extends FormRequest
{
    use EmployerFieldRules;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ] + $this->companyFieldRules();
    }
}
