<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\EmployerProfile;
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
            'location' => $this->location,
            'industry' => $this->industry,
            'size' => $this->size,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'verification_status' => $this->verification_status->value,
            'is_verified' => $this->isVerified(),
            'verified_at' => $this->verified_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
