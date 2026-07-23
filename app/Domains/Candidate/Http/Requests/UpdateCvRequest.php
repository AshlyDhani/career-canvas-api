<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\CvVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCvRequest extends FormRequest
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
            'title' => ['sometimes', 'string', 'max:255'],
            'template_id' => ['sometimes', 'integer', 'exists:cv_templates,id'],
            'template_key' => ['sometimes', 'string', 'exists:cv_templates,key'],
            'visibility' => ['sometimes', Rule::in(CvVisibility::values())],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
