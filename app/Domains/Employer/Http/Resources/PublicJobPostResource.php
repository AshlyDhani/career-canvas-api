<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\JobPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PUBLIC, PII-FREE job representation for the §5.1 embed endpoint and any
 * unauthenticated listing.
 *
 * Deliberately omits: application counts, lifecycle timestamps (approved_at
 * etc.), internal ids of related rows, and every employer contact field. Only
 * the company's public display name/logo/website appear. Never add PII here.
 *
 * @mixin JobPost
 */
class PublicJobPostResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'location' => $this->location,
            'employment_type' => $this->employment_type,
            'level' => $this->level,
            'mode' => $this->mode,
            'category' => $this->category,
            'hub' => $this->hub,
            'salary' => $this->salaryBlock(),
            'apply_url' => $this->apply_url,
            'is_featured' => (bool) $this->is_featured,
            'published_at' => $this->published_at?->toISOString(),
            // Only present when the caller eager-loaded the relation. The embed
            // endpoint instead returns the company once in `meta`.
            'company' => $this->whenLoaded('employerProfile', fn () => [
                'name' => $this->employerProfile->company_name,
                'slug' => $this->employerProfile->slug,
                'logo_path' => $this->employerProfile->logo_path,
                'website' => $this->employerProfile->website,
                'is_verified' => $this->employerProfile->isVerified(),
            ]),
        ];
    }

    /** @return array<string, mixed>|null */
    protected function salaryBlock(): ?array
    {
        if ($this->salary_min === null && $this->salary_max === null) {
            return null;
        }

        return [
            'min' => $this->salary_min,
            'max' => $this->salary_max,
            'currency' => $this->salary_currency,
            'period' => $this->salary_period,
        ];
    }
}
