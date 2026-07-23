<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\CandidateProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PRIVATE (owner-only) representation of a candidate profile. This is the ONLY
 * resource permitted to serialize the `contact_*` columns, and it is only ever
 * returned to the authenticated owner. Public/anonymous callers get
 * PublicCandidateResource instead (docs/BACKEND_PLAN.md §5).
 *
 * @mixin CandidateProfile
 */
class CandidateProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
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
            // Contact block — owner only. Never add this to PublicCandidateResource.
            'contact' => [
                'name' => $this->contact_name,
                'email' => $this->contact_email,
                'phone' => $this->contact_phone,
                'whatsapp' => $this->contact_whatsapp,
            ],
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
