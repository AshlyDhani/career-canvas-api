<?php

namespace App\Domains\Admin\Http\Requests;

use App\Domains\Monetization\Enums\PlacementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin granting a featured/sponsored placement directly (no credit spend). */
class GrantFeaturedPlacementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'placeable_type' => ['required', Rule::in(['job_post', 'job_listing'])],
            'placeable_id' => ['required', 'integer', 'min:1'],
            'placement_type' => ['nullable', Rule::in(PlacementType::values())],
            'hub' => ['nullable', Rule::in(['zimbabwe', 'cruise-ship', 'remote'])],
            'priority' => ['nullable', 'integer', 'min:0', 'max:255'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ];
    }
}
