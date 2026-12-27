<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Services\CompanyClaims;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployerProfile
 */
class EmployerProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_name' => $this->company_name,
            'slug' => $this->slug,
            'description' => $this->description,
            'website' => $this->website,
            'logo_path' => $this->logo_path,
            'logo_url' => $this->logo_url,
            'country' => $this->country,
            'location' => $this->location,
            'industry' => $this->industry,
            'size' => $this->size,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'verification_status' => $this->verification_status->value,
            'is_verified' => $this->isVerified(),
            'verified_at' => $this->verified_at?->toISOString(),
            // The public company page their jobs are filed under, and a
            // request to be linked to an already listed one (CompanyClaims).
            'company' => $this->company === null ? null : [
                'slug' => $this->company->slug,
                'name' => $this->company->name,
            ],
            'company_claim' => $this->claim_status === null ? null : [
                'status' => $this->claim_status->value,
                'company' => $this->claimedCompany?->name,
                'email' => $this->claim_email,
                'email_confirmed' => $this->claim_email_verified_at !== null,
                // A link was emailed and has not been opened yet.
                'awaits_email' => app(CompanyClaims::class)->awaitsEmail($this->resource),
            ],
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
