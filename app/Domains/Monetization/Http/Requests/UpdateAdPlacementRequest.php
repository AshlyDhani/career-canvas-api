<?php

namespace App\Domains\Monetization\Http\Requests;

use App\Domains\Monetization\Enums\AdType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin editing an ad slot. All fields optional (partial update). */
class UpdateAdPlacementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'slot' => ['sometimes', 'string', 'max:64'],
            'type' => ['sometimes', Rule::in(AdType::values())],
            'hub' => ['nullable', Rule::in(['zimbabwe', 'cruise-ship', 'remote'])],
            'is_active' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'min:0'],
            'adsense_client' => ['nullable', 'string', 'max:64'],
            'adsense_slot' => ['nullable', 'string', 'max:64'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'target_url' => ['nullable', 'url', 'max:255'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }
}
