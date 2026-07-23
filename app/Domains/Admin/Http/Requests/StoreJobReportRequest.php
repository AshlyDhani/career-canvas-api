<?php

namespace App\Domains\Admin\Http\Requests;

use App\Domains\Admin\Enums\ReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A visitor reporting a suspicious job (Trust & Safety). Open to anyone — the
 * reporter is attached from the auth token when present, otherwise anonymous.
 */
class StoreJobReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'job_type' => ['required', Rule::in(['listing', 'post'])],
            'job_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(ReportReason::values())],
            'details' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
