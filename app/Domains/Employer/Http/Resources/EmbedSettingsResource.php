<?php

namespace App\Domains\Employer\Http\Resources;

use App\Domains\Employer\Models\EmployerProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The §5.1 embed configuration as seen by the OWNING employer's dashboard.
 * This is the only place the opaque `embed_token` is ever serialized — it is
 * hidden on the model and never appears in public/company/job payloads.
 *
 * @mixin EmployerProfile
 */
class EmbedSettingsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $hasToken = $this->embed_token !== null;

        return [
            'embed_token' => $this->embed_token,
            'is_active' => $hasToken,
            'settings' => $this->resolvedEmbedSettings(),
            // Convenience: the public URL the snippet points at (null until generated).
            'embed_url' => $hasToken
                ? url("/api/embed/employers/{$this->embed_token}/jobs")
                : null,
        ];
    }
}
