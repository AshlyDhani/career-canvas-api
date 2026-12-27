<?php

namespace App\Domains\Employer\Http\Requests;

use App\Domains\Employer\Http\Requests\Concerns\SanitizesJobBody;
use App\Domains\Employer\Rules\OwnUpload;
use App\Domains\Employer\Rules\TaxonomyCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobPostRequest extends FormRequest
{
    use SanitizesJobBody;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'string', 'max:20000'],
            'location' => ['nullable', 'string', 'max:255'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'internship', 'temporary'])],
            'level' => ['nullable', Rule::in(['entry', 'mid', 'senior', 'lead', 'executive'])],
            'mode' => ['nullable', Rule::in(['onsite', 'remote', 'hybrid'])],
            'category' => ['nullable', 'string', 'max:255', new TaxonomyCategory],
            'hub' => ['nullable', Rule::in(['zimbabwe', 'cruise-ship', 'remote'])],
            'salary_min' => ['nullable', 'integer', 'min:0'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'gte:salary_min'],
            'salary_currency' => ['nullable', 'string', 'size:3'],
            'salary_period' => ['nullable', Rule::in(['year', 'month', 'week', 'day', 'hour'])],
            'apply_url' => ['nullable', 'url:http,https', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'flyer_url' => ['nullable', 'url', 'max:1000', new OwnUpload],
        ];
    }
}
