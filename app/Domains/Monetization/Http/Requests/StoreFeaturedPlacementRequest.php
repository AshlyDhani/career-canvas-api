<?php

namespace App\Domains\Monetization\Http\Requests;

use App\Domains\Monetization\Enums\PlacementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An employer featuring/sponsoring one of their own job posts by spending credits
 * (instant). The job is referenced by value — ownership is enforced in the
 * controller against the acting employer's posts.
 */
class StoreFeaturedPlacementRequest extends FormRequest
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
        ];
    }
}
