<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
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
            // 10 MB cap; common CV/certificate document types only.
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,doc,docx,jpg,jpeg,png'],
            'type' => ['sometimes', Rule::in(DocumentType::values())],
        ];
    }
}
