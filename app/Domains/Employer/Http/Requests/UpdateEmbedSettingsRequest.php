<?php

namespace App\Domains\Employer\Http\Requests;

use App\Domains\Employer\Rules\TaxonomyCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Employer dashboard update of §5.1 embed widget settings. `branding` is
 * owner/monetization-controlled (Stream D flips it for paid tiers), so it is
 * intentionally NOT accepted here.
 */
class UpdateEmbedSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'theme' => ['sometimes', Rule::in(['auto', 'light', 'dark'])],
            'max_jobs' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'hub' => ['sometimes', 'nullable', Rule::in(['zimbabwe', 'cruise-ship', 'remote'])],
            'category' => ['sometimes', 'nullable', 'string', 'max:255', new TaxonomyCategory],
        ];
    }
}
