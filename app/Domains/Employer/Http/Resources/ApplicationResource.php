<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Employer-facing view of an application.
 *
 * CONSENT CONTRACT: the applicant's contact details are NEVER auto-exposed to
 * the employer just because they applied. `candidate.contact` is populated
 * only when an accepted contact-unlock exists — the controller flags each row
 * via `$application->contact_unlocked`. Without that flag, contact stays null.
 *
 * @mixin Application
 */
class ApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $unlocked = (bool) ($this->contact_unlocked ?? false);

        return [
            'id' => $this->id,
            'job_post_id' => $this->job_post_id,
            'status' => $this->status->value,
            'cover_letter' => $this->cover_letter,
            // Keyed by screening_question id. Cast to an object: the resource's
            // own filter() re-indexes numerically-keyed arrays, which would turn
            // {"7": true} into [true] and lose which question was answered.
            'answers' => $this->answers === null ? null : (object) $this->answers,
            'applied_at' => $this->applied_at?->toISOString(),
            'candidate' => [
                'id' => $this->candidate_user_id,
                'name' => $this->whenLoaded('candidate', fn () => $this->candidate->name),
                // Masked until the candidate accepts a contact-unlock request.
                'contact_unlocked' => $unlocked,
                'contact' => $unlocked && $this->relationLoaded('candidate')
                    ? ['email' => $this->candidate->email]
                    : null,
            ],
            'notes_count' => $this->whenCounted('notes'),
            'notes' => ApplicationNoteResource::collection($this->whenLoaded('notes')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
