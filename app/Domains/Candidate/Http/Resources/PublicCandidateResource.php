<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\CandidateProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PUBLIC projection of a candidate profile — the shape an employer sees while
 * browsing (Stream C consumes this via consent). It STRUCTURALLY cannot leak
 * contact details: there is no `contact` key here, and the underlying model
 * keeps those columns in $hidden. Mirrors the `talent-data.ts` masking model.
 *
 * Identity (name) is only ever exposed elsewhere for a `visible` CV — this
 * resource always presents an anonymous ref handle.
 *
 * @mixin CandidateProfile
 */
class PublicCandidateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            // Anonymous handle instead of a name (e.g. "ZW-1042").
            'ref' => 'ZW-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT),
            'headline' => $this->headline,
            'category' => $this->category,
            'level' => $this->level,
            'location' => $this->location,
            'years_experience' => $this->years_experience,
            'availability' => $this->availability,
            'education' => $this->education,
            'work_modes' => $this->work_modes ?? [],
            'employment_types' => $this->employment_types ?? [],
            'skills' => $this->skills ?? [],
            'summary' => $this->summary,
            'salary_min' => $this->salary_min,
            'salary_max' => $this->salary_max,
            'salary_currency' => $this->salary_currency,
            'preferred_hub' => $this->preferred_hub,
            // NO contact key. NO real name. This omission IS the consent guarantee.
        ];
    }
}
