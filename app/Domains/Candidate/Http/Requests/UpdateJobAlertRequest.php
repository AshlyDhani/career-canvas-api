<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\AlertFrequency;
use App\Domains\Candidate\Enums\Hub;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'hub' => ['sometimes', Rule::in(Hub::values())],
            'keywords' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters' => ['sometimes', 'nullable', 'array'],
            'frequency' => ['sometimes', Rule::in(AlertFrequency::values())],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
