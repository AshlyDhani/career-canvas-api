<?php

namespace App\Domains\Jobs\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the query string for the job list endpoints (global and hub-scoped).
 * Every filter is optional; unknown values fail validation (422) rather than
 * being silently ignored, per docs/API.md. Multi-value filters accept either a
 * repeated param (?category[]=a&category[]=b) or a single value.
 */
class JobIndexRequest extends FormRequest
{
    public const SORTS = ['newest', 'closing_soon', 'relevance', 'salary', 'random'];

    public const DATE_WINDOWS = ['past_24h', 'past_week', 'past_month', 'any'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Coerce the scalar-or-array multi filters into arrays before validation, so
     * ?category=technology and ?category[]=technology behave identically.
     */
    protected function prepareForValidation(): void
    {
        foreach (['category', 'location', 'company', 'type', 'level', 'mode'] as $key) {
            if ($this->has($key) && ! is_array($this->input($key))) {
                $this->merge([$key => [$this->input($key)]]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],

            'category' => ['sometimes', 'array'],
            'category.*' => ['string', 'max:120'],
            'location' => ['sometimes', 'array'],
            'location.*' => ['string', 'max:120'],
            'company' => ['sometimes', 'array'],
            'company.*' => ['string', 'max:160'],
            'type' => ['sometimes', 'array'],
            'type.*' => ['string', 'max:60'],
            'level' => ['sometimes', 'array'],
            'level.*' => ['string', 'max:60'],
            'mode' => ['sometimes', 'array'],
            'mode.*' => ['string', 'max:60'],

            'remote' => ['sometimes', 'boolean'],
            'featured' => ['sometimes', 'boolean'],
            'date' => ['sometimes', Rule::in(self::DATE_WINDOWS)],

            'sort' => ['sometimes', Rule::in(self::SORTS)],
            'seed' => ['sometimes', 'integer', 'min:0', 'max:999999999'],

            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
