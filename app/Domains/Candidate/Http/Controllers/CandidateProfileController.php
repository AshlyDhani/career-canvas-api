<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Http\Requests\UpdateProfileRequest;
use App\Domains\Candidate\Http\Resources\CandidateProfileResource;
use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Candidate profile (Module 3). Owner-only: always scoped to the authenticated
 * user, so there is no way to read or write another candidate's profile here.
 */
class CandidateProfileController extends Controller
{
    /**
     * GET /api/candidate/profile — the authenticated candidate's own profile.
     */
    public function show(Request $request): JsonResponse
    {
        $profile = CandidateProfile::firstOrCreate(['user_id' => $request->user()->id]);

        return ApiResponse::success(new CandidateProfileResource($profile));
    }

    /**
     * PUT /api/candidate/profile — upsert the authenticated candidate's profile.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $data = $request->validated();

        // Flatten the nested `contact` block onto the private columns.
        if (array_key_exists('contact', $data)) {
            $contact = $data['contact'] ?? [];
            unset($data['contact']);
            $data['contact_name'] = $contact['name'] ?? null;
            $data['contact_email'] = $contact['email'] ?? null;
            $data['contact_phone'] = $contact['phone'] ?? null;
            $data['contact_whatsapp'] = $contact['whatsapp'] ?? null;
        }

        $profile = CandidateProfile::firstOrCreate(['user_id' => $request->user()->id]);
        $profile->fill($data)->save();

        return ApiResponse::success(new CandidateProfileResource($profile->fresh()));
    }
}
