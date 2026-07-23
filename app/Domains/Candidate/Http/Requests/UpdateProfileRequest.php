<?php

namespace App\Domains\Candidate\Http\Requests;

use App\Domains\Candidate\Enums\Hub;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Upsert of the authenticated candidate's own profile. The route is already
 * gated by EnsureCandidate, so authorize() just confirms a user is present.
 */
class UpdateProfileRequest extends FormRequest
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
            'headline' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'level' => ['sometimes', 'nullable', 'string', 'max:50'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'years_experience' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:80'],
            'availability' => ['sometimes', 'nullable', 'string', 'max:50'],
            'education' => ['sometimes', 'nullable', 'string', 'max:255'],
            'work_modes' => ['sometimes', 'nullable', 'array'],
            'work_modes.*' => ['string', 'max:50'],
            'employment_types' => ['sometimes', 'nullable', 'array'],
            'employment_types.*' => ['string', 'max:50'],
            'skills' => ['sometimes', 'nullable', 'array'],
            'skills.*' => ['string', 'max:100'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'salary_min' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'salary_max' => ['sometimes', 'nullable', 'integer', 'min:0', 'gte:salary_min'],
            'salary_currency' => ['sometimes', 'string', 'size:3'],
            'preferred_hub' => ['sometimes', Rule::in(Hub::values())],
            // Private contact block — stored separately, never publicly serialized.
            'contact' => ['sometimes', 'nullable', 'array'],
            'contact.name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact.email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact.phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'contact.whatsapp' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }
}
