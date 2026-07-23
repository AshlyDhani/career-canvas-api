<?php

namespace App\Domains\Employer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A candidate applying to a live job post. Screening answers are a free-form
 * map keyed by screening_question id → answer, validated loosely here and
 * snapshotted onto the application.
 */
class ApplyToJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cover_letter' => ['nullable', 'string', 'max:5000'],
            'answers' => ['nullable', 'array'],
        ];
    }
}
