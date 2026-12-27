<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\JobPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full job post - for the OWNING employer's dashboard (includes lifecycle
 * fields the public never sees). Public/embed consumers get PublicJobPostResource.
 *
 * @mixin JobPost
 */
class JobPostResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employer_profile_id' => $this->employer_profile_id,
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
            'country' => $this->country,
            'flyer_url' => $this->flyer_url,
            'boost' => $this->activeBoost(),
            'status' => $this->status->value,
            'is_featured' => $this->is_featured,
            'is_expired' => $this->isExpired(),
            'approved_at' => $this->approved_at?->toISOString(),
            'published_at' => $this->published_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'applications_count' => $this->whenCounted('applications'),
            'screening_questions' => ScreeningQuestionResource::collection(
                $this->whenLoaded('screeningQuestions')
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Money as integer minor units + ISO-4217 currency (docs/API.md §2).
     *
     * @return array<string, mixed>|null
     */
    /** The running paid boost, if any (so the dashboard can show it and hide the Boost button). */
    protected function activeBoost(): ?array
    {
        $placement = \App\Domains\Monetization\Models\FeaturedPlacement::query()
            ->where('placeable_type', 'job_post')
            ->where('placeable_id', $this->id)
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->latest('ends_at')
            ->first();

        return $placement === null ? null : [
            'tier' => $placement->placement_type,
            'ends_at' => $placement->ends_at?->toISOString(),
        ];
    }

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
