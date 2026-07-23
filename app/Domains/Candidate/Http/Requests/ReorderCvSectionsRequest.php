<?php

namespace App\Domains\Candidate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderCvSectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Expects an ordered list of section ids belonging to the CV.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'section_ids' => ['required', 'array', 'min:1'],
            'section_ids.*' => ['integer'],
        ];
    }
}
