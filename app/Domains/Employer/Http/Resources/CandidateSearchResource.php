<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Candidate\Enums\CvVisibility;
use App\Domains\Candidate\Models\CandidateProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * MASKED candidate projection for the employer browse/search results (Module 7).
 *
 * This is the Stream-C-owned mirror of Stream B's PublicCandidateResource, with
 * two additions the /talent page needs and which the public resource does not
 * carry: the candidate's `visibility` (so the UI can badge "identity revealed on
 * unlock" vs "anonymous") and `candidate_user_id` (the handle the frontend then
 * feeds to POST /api/employer/contact-unlocks to start the consent flow).
 *
 * It STRUCTURALLY cannot leak contact PII: there is no `contact` key here, the
 * real name is never emitted (only an anonymous ref handle), and the underlying
 * model keeps every `contact_*` column in $hidden. Contact is only ever revealed
 * through the accepted-unlock path (ContactUnlockRequestResource). See
 * docs/BACKEND_PLAN.md §5.
 *
 * @mixin CandidateProfile
 */
class CandidateSearchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // `effective_visibility` is a raw select alias attached by the controller
        // query (the most permissive listable CV visibility). Fall back to
        // anonymous if, for any reason, it is absent.
        $visibility = $this->effective_visibility ?? CvVisibility::Anonymous->value;

        // Identity (a real name) may only ever surface for a `visible` candidate,
        // and even then contact details stay locked behind the consent flow.
        $identityVisible = $visibility === CvVisibility::Visible->value;

        return [
            // Opaque handle the employer uses to open a contact-unlock request.
            'candidate_user_id' => $this->user_id,
            // Anonymous ref (e.g. "ZW-1042") — never the real name.
            'ref' => 'ZW-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT),
            'visibility' => $visibility,
            'identity_visible' => $identityVisible,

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
