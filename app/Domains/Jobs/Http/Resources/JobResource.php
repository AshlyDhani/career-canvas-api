<?php

namespace App\Domains\Jobs\Http\Resources;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\PublicSector;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full listing shape for the detail page (/api/jobs/{slug}). Includes everything
 * JobListResource carries plus description, structured salary, source
 * attribution, eligibility labels, dates, and hub-specific cruise/remote blocks.
 * snake_case per docs/API.md.
 *
 * @mixin Job
 */
class JobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,

            'hub' => $this->whenLoaded('hub', fn () => [
                'slug' => $this->hub->slug,
                'name' => $this->hub->name,
            ]),
            'company' => $this->whenLoaded('company', fn () => $this->company ? [
                'slug' => $this->company->slug,
                'name' => $this->company->name,
                'logo' => $this->company->logo,
                // A public sector employer with no logo of its own gets the coat of arms.
                'logo_url' => PublicSector::logoUrlFor($this->company) ?? $this->company->logo_url,
                'logo_bg' => $this->company->logo_bg,
                'logo_fg' => $this->company->logo_fg,
                'logo_bordered' => (bool) $this->company->logo_bordered,
                'industry' => $this->company->industry,
                'website' => $this->company->website,
            ] : null),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'slug' => $this->category->slug,
                'name' => $this->category->name,
            ] : null),
            'location' => $this->whenLoaded('location', fn () => $this->location ? [
                'slug' => $this->location->slug,
                'name' => $this->location->name,
                'province' => $this->location->province,
                'country' => $this->location->country,
            ] : null),

            'location_label' => $this->location_label,
            'is_remote' => (bool) $this->is_remote,
            'employment_type' => $this->employment_type,
            'experience_level' => $this->experience_level,
            'work_mode' => $this->work_mode,

            'salary' => [
                'display' => $this->salary_display,
                'min' => $this->salary_min,
                'max' => $this->salary_max,
                'currency' => $this->salary_currency,
                'period' => $this->salary_period,
                'is_competitive' => (bool) $this->salary_is_competitive,
            ],

            'tags' => $this->whenLoaded('tags', fn () => $this->tags->pluck('label')->values()),
            'eligibility_labels' => $this->whenLoaded('eligibilityLabels', fn () => $this->eligibilityLabels
                ->map(fn ($l) => ['label' => $l->label, 'code' => $l->code])
                ->values()),

            'source' => [
                'name' => $this->source_name,
                'url' => $this->source_url,
            ],
            'apply_url' => $this->apply_url,
            // Our own copy of a source's flyer or PDF notice is stored as a site path.
            'flyer_url' => is_string($this->flyer_url) && str_starts_with($this->flyer_url, '/') ? url($this->flyer_url) : $this->flyer_url,

            /*
             * How the client should handle "Apply Now". `method` decides which
             * of the remaining keys matters:
             *
             *   internal     → POST /api/job-posts/{job_post_id}/apply, after
             *                  rendering `screening_questions`
             *   instructions → show `instructions` verbatim
             *   external     → send the candidate to `url`
             *   none         → nothing to offer; the client should say so
             */
            'apply' => [
                'method' => ($this->apply_method ?? $this->resolveApplyMethod())->value,
                'instructions' => $this->application_instructions,
                'url' => $this->apply_url,
                'job_post_id' => $this->job_post_id,
                'screening_questions' => $this->whenLoaded(
                    'jobPost',
                    fn () => $this->jobPost?->screeningQuestions
                        ->map(fn ($question) => [
                            'id' => $question->id,
                            'question' => $question->question,
                            'type' => $question->type,
                            'options' => $question->options ?? [],
                            'is_required' => (bool) $question->is_required,
                        ])
                        ->values() ?? [],
                    [],
                ),
            ],

            'status' => $this->status?->value,
            'is_featured' => (bool) $this->is_featured,
            'published_at' => $this->published_at?->toISOString(),
            'deadline_at' => $this->deadline_at?->toISOString(),
            'is_closed' => $this->isClosed(),
            'posted' => $this->published_at?->diffForHumans(['short' => true]),

            // Hub-specific blocks - only where they apply.
            'cruise' => $this->when(
                $this->relationLoaded('hub') && $this->hub?->slug === HubSlug::CruiseShip->value,
                fn () => [
                    'line' => $this->cruise_line,
                    'contract_duration' => $this->cruise_contract_duration,
                    'certifications' => $this->cruise_certifications ?? [],
                    'zw_eligible' => $this->cruise_zw_eligible,
                ],
            ),
            'remote' => $this->when(
                $this->relationLoaded('hub') && $this->hub?->slug === HubSlug::Remote->value,
                fn () => [
                    'eligibility_label' => $this->remote_eligibility_label,
                    'time_zone' => $this->remote_time_zone,
                    'salary_currency' => $this->remote_salary_currency,
                ],
            ),

            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
