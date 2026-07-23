<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Enums\JobSource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreApplicationRequest extends FormRequest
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
            'job_title' => ['required', 'string', 'max:255'],
            // Optional: an on-platform application references listing|post; an
            // off-platform one leaves both null and lives only as a snapshot.
            'job_source' => ['sometimes', 'nullable', Rule::in(JobSource::values())],
            'job_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'hub' => ['sometimes', 'nullable', Rule::in(Hub::values())],
            'status' => ['sometimes', Rule::in(ApplicationStatus::values())],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'job_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'applied_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
