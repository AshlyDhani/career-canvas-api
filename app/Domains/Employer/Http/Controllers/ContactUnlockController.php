<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Enums\UnlockStatus;
use App\Domains\Employer\Exceptions\ForbiddenException;
use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\RespondContactUnlockRequest;
use App\Domains\Employer\Http\Requests\StoreContactUnlockRequest;
use App\Domains\Employer\Http\Resources\ContactUnlockRequestResource;
use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Employer\Notifications\ContactUnlockRequested;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream C — the consent flow. Employers open contact-unlock requests; the
 * CANDIDATE decides. Employers NEVER auto-receive contact info: it is revealed
 * (by ContactUnlockRequestResource) only while status = accepted. Enforced
 * entirely server-side (BACKEND_PLAN §5).
 */
class ContactUnlockController extends Controller
{
    use InteractsWithEmployer;

    /** GET /api/employer/contact-unlocks — the employer's outgoing requests. */
    public function index(Request $request): JsonResponse
    {
        $profile = $this->employerProfile($request);

        $requests = ContactUnlockRequest::where('employer_profile_id', $profile->id)
            ->with('candidate')
            ->latest()
            ->paginate(min((int) $request->query('per_page', 15), 50));

        return ApiResponse::paginated($requests, ContactUnlockRequestResource::collection($requests));
    }

    /**
     * POST /api/employer/contact-unlocks — request a candidate's contact.
     * Idempotent per employer↔candidate pair: re-requesting resets to pending.
     */
    public function store(StoreContactUnlockRequest $request): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $data = $request->validated();

        $unlock = ContactUnlockRequest::updateOrCreate(
            [
                'employer_profile_id' => $profile->id,
                'candidate_user_id' => $data['candidate_user_id'],
            ],
            [
                'status' => UnlockStatus::Pending->value,
                'message' => $data['message'] ?? null,
                'responded_at' => null,
            ],
        );

        $unlock->load('candidate');

        // Notify the candidate — nothing is revealed to the employer yet.
        $unlock->candidate->notify(new ContactUnlockRequested($unlock));

        return ApiResponse::success(new ContactUnlockRequestResource($unlock), status: 201);
    }

    /** GET /api/candidate/contact-unlocks — requests awaiting THIS candidate. */
    public function incoming(Request $request): JsonResponse
    {
        $requests = ContactUnlockRequest::where('candidate_user_id', $request->user()->id)
            ->with('employerProfile')
            ->latest()
            ->paginate(min((int) $request->query('per_page', 15), 50));

        return ApiResponse::paginated($requests, ContactUnlockRequestResource::collection($requests));
    }

    /**
     * POST /api/candidate/contact-unlocks/{contactUnlockRequest}/respond
     * The candidate accepts or declines. Only the target candidate may respond.
     */
    public function respond(RespondContactUnlockRequest $request, ContactUnlockRequest $contactUnlockRequest): JsonResponse
    {
        if ($contactUnlockRequest->candidate_user_id !== $request->user()->id) {
            throw new ForbiddenException('This request is not addressed to you.');
        }

        $accepted = $request->validated()['decision'] === 'accept';

        $contactUnlockRequest->update([
            'status' => $accepted ? UnlockStatus::Accepted->value : UnlockStatus::Declined->value,
            'responded_at' => now(),
        ]);

        $contactUnlockRequest->load(['candidate', 'employerProfile']);

        return ApiResponse::success(new ContactUnlockRequestResource($contactUnlockRequest));
    }
}
