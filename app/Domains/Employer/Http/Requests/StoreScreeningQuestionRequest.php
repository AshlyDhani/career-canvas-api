<?php

namespace App\Domains\Employer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScreeningQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:500'],
            'type' => ['required', Rule::in(['text', 'boolean', 'choice'])],
            'options' => ['nullable', 'array', 'required_if:type,choice'],
            'options.*' => ['string', 'max:255'],
            'is_required' => ['boolean'],
            'position' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
