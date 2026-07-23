<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Http\Requests\StoreSavedJobRequest;
use App\Domains\Candidate\Http\Resources\SavedJobResource;
use App\Domains\Candidate\Models\SavedJob;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Saved (bookmarked) jobs, filterable by hub (Module 5).
 */
class SavedJobController extends Controller
{
    /**
     * GET /api/candidate/saved-jobs?hub=
     */
    public function index(Request $request): JsonResponse
    {
        $saved = SavedJob::query()
            ->where('user_id', $request->user()->id)
            ->when($request->query('hub'), fn ($q, $hub) => $q->where('hub', $hub))
            ->when($request->query('job_source'), fn ($q, $source) => $q->where('job_source', $source))
            ->latest()
            ->get();

        return ApiResponse::success(SavedJobResource::collection($saved));
    }

    /**
     * POST /api/candidate/saved-jobs — idempotent per (user, source, job).
     */
    public function store(StoreSavedJobRequest $request): JsonResponse
    {
        $data = $request->validated();
        $source = $data['job_source'] ?? JobSource::Listing->value;

        $saved = SavedJob::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'job_source' => $source,
                'job_id' => $data['job_id'],
            ],
            [
                'hub' => $data['hub'],
                'job_title' => $data['job_title'] ?? null,
                'company_name' => $data['company_name'] ?? null,
                'location' => $data['location'] ?? null,
            ],
        );

        return ApiResponse::success(
            new SavedJobResource($saved),
            status: $saved->wasRecentlyCreated ? 201 : 200,
        );
    }

    /**
     * DELETE /api/candidate/saved-jobs/{savedJob}
     */
    public function destroy(Request $request, SavedJob $savedJob): JsonResponse
    {
        abort_unless($savedJob->user_id === $request->user()->id, 404);

        $savedJob->delete();

        return ApiResponse::success(['message' => 'Removed from saved jobs.']);
    }
}
