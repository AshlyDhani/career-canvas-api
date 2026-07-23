<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Http\Requests\StoreApplicationRequest;
use App\Domains\Candidate\Http\Requests\UpdateApplicationRequest;
use App\Domains\Candidate\Http\Resources\ApplicationTrackerResource;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The candidate's personal application tracker (Module 5):
 * Saved → Applied → Interview → Offer → Rejected.
 */
class ApplicationTrackerController extends Controller
{
    /**
     * GET /api/candidate/applications?status=&hub=
     */
    public function index(Request $request): JsonResponse
    {
        $entries = ApplicationTracker::query()
            ->where('user_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('hub'), fn ($q, $hub) => $q->where('hub', $hub))
            ->latest()
            ->get();

        return ApiResponse::success(ApplicationTrackerResource::collection($entries));
    }

    /**
     * POST /api/candidate/applications
     */
    public function store(StoreApplicationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $status = $data['status'] ?? ApplicationStatus::Saved->value;

        // Stamp applied_at automatically when created directly at/after "applied".
        if (! array_key_exists('applied_at', $data)
            && $status !== ApplicationStatus::Saved->value) {
            $data['applied_at'] = now();
        }

        $entry = ApplicationTracker::create([
            'user_id' => $request->user()->id,
            'status' => $status,
            ...$data,
        ]);

        return ApiResponse::success(new ApplicationTrackerResource($entry), status: 201);
    }

    /**
     * PUT /api/candidate/applications/{application} — move stage / edit.
     */
    public function update(UpdateApplicationRequest $request, ApplicationTracker $application): JsonResponse
    {
        abort_unless($application->user_id === $request->user()->id, 404);

        $data = $request->validated();

        // First transition out of "saved" records when the application was sent.
        if (isset($data['status'])
            && $data['status'] !== ApplicationStatus::Saved->value
            && $application->applied_at === null
            && ! array_key_exists('applied_at', $data)) {
            $data['applied_at'] = now();
        }

        $application->fill($data)->save();

        return ApiResponse::success(new ApplicationTrackerResource($application->fresh()));
    }

    /**
     * DELETE /api/candidate/applications/{application}
     */
    public function destroy(Request $request, ApplicationTracker $application): JsonResponse
    {
        abort_unless($application->user_id === $request->user()->id, 404);

        $application->delete();

        return ApiResponse::success(['message' => 'Application removed from tracker.']);
    }
}
