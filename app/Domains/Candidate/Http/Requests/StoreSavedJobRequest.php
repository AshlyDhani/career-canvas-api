<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Enums\JobSource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSavedJobRequest extends FormRequest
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
            // Which source the job comes from: aggregated listing or direct post.
            'job_source' => ['sometimes', Rule::in(JobSource::values())],
            'job_id' => ['required', 'integer', 'min:1'],
            'hub' => ['required', Rule::in(Hub::values())],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
