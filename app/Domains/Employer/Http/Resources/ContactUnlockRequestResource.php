<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\ContactUnlockRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A contact-unlock request.
 *
 * CONSENT CONTRACT (server-enforced): the candidate's contact details are
 * present ONLY when status = accepted. For pending/declined requests `contact`
 * is null — the employer sees the candidate exists and their decision, nothing
 * more.
 *
 * @mixin ContactUnlockRequest
 */
class ContactUnlockRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $accepted = $this->isAccepted();

        return [
            'id' => $this->id,
            'employer_profile_id' => $this->employer_profile_id,
            'status' => $this->status->value,
            'message' => $this->message,
            'responded_at' => $this->responded_at?->toISOString(),
            'candidate' => [
                'id' => $this->candidate_user_id,
                'name' => $this->whenLoaded('candidate', fn () => $this->candidate->name),
                // Revealed strictly on acceptance.
                'contact' => $accepted && $this->relationLoaded('candidate')
                    ? ['email' => $this->candidate->email]
                    : null,
            ],
            'employer' => $this->whenLoaded('employerProfile', fn () => [
                'id' => $this->employerProfile->id,
                'company_name' => $this->employerProfile->company_name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
