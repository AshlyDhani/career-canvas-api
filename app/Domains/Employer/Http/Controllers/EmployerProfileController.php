<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\StoreEmployerProfileRequest;
use App\Domains\Employer\Http\Requests\UpdateEmployerProfileRequest;
use App\Domains\Employer\Http\Resources\EmployerProfileResource;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Services\CompanyClaims;
use App\Domains\Jobs\Models\Company;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stream C - the authenticated employer's own company profile.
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

    /** POST /api/employer/profile - create the one profile for this employer. */
    public function store(StoreEmployerProfileRequest $request, CompanyClaims $claims): JsonResponse
    {
        if (EmployerProfile::where('user_id', $request->user()->id)->exists()) {
            throw ValidationException::withMessages([
                'company_name' => ['This account already has an employer profile.'],
            ]);
        }

        $data = $request->validated();

        // The picker's answer, when the page has one: a company, or "none of these".
        $answered = array_key_exists('claim_company_id', $data);
        $picked = Company::find($data['claim_company_id'] ?? null);
        $workEmail = $data['claim_email'] ?? null;
        unset($data['claim_company_id'], $data['claim_email']);

        $data['user_id'] = $request->user()->id;
        $data['slug'] = $this->uniqueSlug($data['company_name']);
        // Verification is admin-granted (Stream D); always starts pending.
        $data['verification_status'] = VerificationStatus::Pending->value;

        $profile = EmployerProfile::create($data);

        // Ask to be linked to the listed company they picked, which takes
        // proof (CompanyClaims). A client that sent no answer at all still
        // gets the request when a company with exactly this name is listed.
        $listed = $answered ? $picked : $claims->suggestion($profile->company_name);
        if ($listed !== null) {
            $claims->request($profile, $listed, $workEmail);
        }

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
