<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\UpdateEmbedSettingsRequest;
use App\Domains\Employer\Http\Resources\EmbedSettingsResource;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream C — §5.1 embed widget management (employer dashboard). Generates,
 * rotates, and revokes the opaque embed token, and edits embed settings.
 * `branding` is intentionally not editable here — Stream D (monetization)
 * controls white-labelling.
 */
class EmbedTokenController extends Controller
{
    use InteractsWithEmployer;

    /** GET /api/employer/embed — current token + settings + snippet URL. */
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(new EmbedSettingsResource($this->employerProfile($request)));
    }

    /**
     * POST /api/employer/embed/token — generate or ROTATE the token. Rotating
     * instantly revokes the previous token (old snippets stop working).
     */
    public function regenerate(Request $request): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $profile->update(['embed_token' => EmployerProfile::newEmbedToken()]);

        return ApiResponse::success(new EmbedSettingsResource($profile), status: 201);
    }

    /** DELETE /api/employer/embed/token — revoke; the embed goes dark. */
    public function revoke(Request $request): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $profile->update(['embed_token' => null]);

        return ApiResponse::success(new EmbedSettingsResource($profile));
    }

    /** PATCH /api/employer/embed/settings — theme / max_jobs / hub / category. */
    public function updateSettings(UpdateEmbedSettingsRequest $request): JsonResponse
    {
        $profile = $this->employerProfile($request);

        // Merge over existing settings; never let the client set `branding`.
        $settings = $profile->resolvedEmbedSettings();
        foreach ($request->validated() as $key => $value) {
            $settings[$key] = $value;
        }
        $settings['branding'] = $profile->resolvedEmbedSettings()['branding'];

        $profile->update(['embed_settings' => $settings]);

        return ApiResponse::success(new EmbedSettingsResource($profile));
    }
}
