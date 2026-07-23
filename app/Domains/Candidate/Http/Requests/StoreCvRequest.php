<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\CvVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCvRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            // Accept a template by numeric id or by stable key.
            'template_id' => ['required_without:template_key', 'integer', 'exists:cv_templates,id'],
            'template_key' => ['required_without:template_id', 'string', 'exists:cv_templates,key'],
            'visibility' => ['sometimes', Rule::in(CvVisibility::values())],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
