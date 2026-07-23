<?php

namespace App\Domains\Candidate\Http\Resources;

use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\Cv;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PUBLIC representation of a CV (the shape a non-owner sees at the preview
 * endpoint). Enforces the two consent rules together:
 *
 *  1. Contact details are NEVER included here — for any visibility. Contact
 *     release is Stream C's unlock flow, not this response (docs/BACKEND_PLAN.md §5).
 *  2. The candidate's real NAME is included only when visibility === visible;
 *     an `anonymous` CV shows a ref handle and no name.
 *
 * `hidden` CVs never reach this resource — the controller 404s them for non-owners.
 *
 * @mixin Cv
 */
class PublicCvResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $revealIdentity = $this->visibility->revealsIdentity();

        $profile = CandidateProfile::query()
            ->where('user_id', $this->user_id)
            ->first();

        return [
            'ref' => 'ZW-'.str_pad((string) $this->user_id, 4, '0', STR_PAD_LEFT),
            // Name only for a `visible` CV; null when anonymous.
            'name' => $revealIdentity ? ($profile?->contact_name) : null,
            'title' => $this->title,
            'visibility' => $this->visibility->value,
            'headline' => $profile?->headline,
            'location' => $profile?->location,
            'template' => [
                'key' => $this->whenLoaded('template', fn () => $this->template->key),
                'name' => $this->whenLoaded('template', fn () => $this->template->name),
            ],
            'sections' => CvSectionResource::collection($this->whenLoaded('sections')),
            // No `contact` key — ever. This omission is the consent guarantee.
        ];
    }
}
