<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Enums\JobSource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApplicationRequest extends FormRequest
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
            'status' => ['sometimes', Rule::in(ApplicationStatus::values())],
            'job_source' => ['sometimes', 'nullable', Rule::in(JobSource::values())],
            'job_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'hub' => ['sometimes', 'nullable', Rule::in(Hub::values())],
            'job_title' => ['sometimes', 'string', 'max:255'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'job_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'applied_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
