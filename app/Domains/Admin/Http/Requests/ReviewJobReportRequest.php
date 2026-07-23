<?php

namespace App\Domains\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin resolving a job report: mark it actioned or dismissed. */
class ReviewJobReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['action', 'dismiss'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
