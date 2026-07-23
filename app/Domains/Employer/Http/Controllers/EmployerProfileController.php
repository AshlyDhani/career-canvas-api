<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\StoreEmployerProfileRequest;
use App\Domains\Employer\Http\Requests\UpdateEmployerProfileRequest;
use App\Domains\Employer\Http\Resources\EmployerProfileResource;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stream C — the authenticated employer's own company profile.
 */
class EmployerProfileController extends Controller
{
    use InteractsWithEmployer;

    /** GET /api/employer/profile */
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(
            new EmployerProfileResource($this->employerProfile($request))
        );
    }

    /** POST /api/employer/profile — create the one profile for this employer. */
    public function store(StoreEmployerProfileRequest $request): JsonResponse
    {
        if (EmployerProfile::where('user_id', $request->user()->id)->exists()) {
            throw ValidationException::withMessages([
                'company_name' => ['This account already has an employer profile.'],
            ]);
        }

        $data = $request->validated();
        $data['user_id'] = $request->user()->id;
        $data['slug'] = $this->uniqueSlug($data['company_name']);
        // Verification is admin-granted (Stream D); always starts pending.
        $data['verification_status'] = VerificationStatus::Pending->value;

        $profile = EmployerProfile::create($data);

        return ApiResponse::success(new EmployerProfileResource($profile), status: 201);
    }

    /** PATCH /api/employer/profile */
    public function update(UpdateEmployerProfileRequest $request): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $profile->fill($request->validated());
        $profile->save();

        return ApiResponse::success(new EmployerProfileResource($profile));
    }

    private function uniqueSlug(string $companyName): string
    {
        $base = Str::slug($companyName) ?: 'employer';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (EmployerProfile::where('slug', $slug)->exists());

        return $slug;
    }
}
