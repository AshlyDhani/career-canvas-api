<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Http\Requests\StoreJobAlertRequest;
use App\Domains\Candidate\Http\Requests\UpdateJobAlertRequest;
use App\Domains\Candidate\Http\Resources\JobAlertResource;
use App\Domains\Candidate\Models\JobAlert;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-hub email job alerts / saved searches (Module 5). This stream owns the
 * storage + CRUD; delivery is a scheduled worker job (blueprint §7).
 */
class JobAlertController extends Controller
{
    /**
     * GET /api/candidate/job-alerts
     */
    public function index(Request $request): JsonResponse
    {
        $alerts = JobAlert::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return ApiResponse::success(JobAlertResource::collection($alerts));
    }

    /**
     * POST /api/candidate/job-alerts
     */
    public function store(StoreJobAlertRequest $request): JsonResponse
    {
        $alert = JobAlert::create([
            'user_id' => $request->user()->id,
            ...$request->validated(),
        ]);

        return ApiResponse::success(new JobAlertResource($alert), status: 201);
    }

    /**
     * PUT /api/candidate/job-alerts/{alert}
     */
    public function update(UpdateJobAlertRequest $request, JobAlert $alert): JsonResponse
    {
        abort_unless($alert->user_id === $request->user()->id, 404);

        $alert->fill($request->validated())->save();

        return ApiResponse::success(new JobAlertResource($alert->fresh()));
    }

    /**
     * DELETE /api/candidate/job-alerts/{alert}
     */
    public function destroy(Request $request, JobAlert $alert): JsonResponse
    {
        abort_unless($alert->user_id === $request->user()->id, 404);

        $alert->delete();

        return ApiResponse::success(['message' => 'Job alert deleted.']);
    }
}
