<?php

namespace App\Domains\Employer\Http\Requests;

use App\Domains\Candidate\Enums\CvVisibility;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters for the employer-facing candidate browse/search (Stream C follow-up,
 * Module 7). Every field is optional — an employer may browse the whole
 * consenting talent pool with no filters at all.
 *
 * The `visibility` filter can only ever NARROW to a listable visibility
 * (visible|anonymous). It can never surface `hidden` candidates: the controller
 * always intersects this with the consent gate, so a `hidden` value here would
 * simply match nothing rather than leak owner-only profiles.
 */
class SearchCandidatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'profession' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:120'],
            'education' => ['nullable', 'string', 'max:120'],
            'availability' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:120'],

            // Skills: accept either a comma-separated string or an array of strings.
            'skills' => ['nullable'],
            'skills.*' => ['string', 'max:60'],

            'experience_min' => ['nullable', 'integer', 'min:0', 'max:80'],
            'experience_max' => ['nullable', 'integer', 'min:0', 'max:80'],

            // Only listable visibilities are ever accepted (never `hidden`).
            'visibility' => ['nullable', Rule::in([
                CvVisibility::Visible->value,
                CvVisibility::Anonymous->value,
            ])],

            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    /**
     * Cross-field check kept out of the rule set so that either experience bound
     * is valid on its own; the ordering only matters when BOTH are supplied.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->filled('experience_min') && $this->filled('experience_max')
                && $this->integer('experience_max') < $this->integer('experience_min')) {
                $validator->errors()->add('experience_max', 'experience_max must be greater than or equal to experience_min.');
            }
        });
    }

    /**
     * Normalise `skills` to a clean list of non-empty strings, whether it arrived
     * as `skills=php,laravel` or `skills[]=php&skills[]=laravel`.
     *
     * @return list<string>
     */
    public function skills(): array
    {
        $raw = $this->input('skills');

        if ($raw === null || $raw === '') {
            return [];
        }

        $items = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(
            fn ($s) => trim((string) $s),
            $items,
        ), fn ($s) => $s !== ''));
    }
}
