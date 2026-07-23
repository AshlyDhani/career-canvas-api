<?php

namespace App\Domains\Jobs\Http\Controllers;

use App\Domains\Jobs\Actions\ListJobs;
use App\Domains\Jobs\Http\Requests\JobIndexRequest;
use App\Domains\Jobs\Http\Resources\HubResource;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * The three fixed hubs and their scoped listings (Stream A).
 */
class HubController extends Controller
{
    /**
     * GET /api/hubs — all hubs with their published job counts.
     */
    public function index(): JsonResponse
    {
        $hubs = Hub::query()
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(HubResource::collection($hubs));
    }

    /**
     * GET /api/hubs/{hub} — a single hub.
     */
    public function show(Hub $hub): JsonResponse
    {
        $hub->loadCount(['jobs' => fn ($q) => $q->published()]);

        return ApiResponse::success(new HubResource($hub));
    }

    /**
     * GET /api/hubs/{hub}/jobs — the hub's listings (same filters/search/sort as
     * the global endpoint), scoped to this hub.
     */
    public function jobs(JobIndexRequest $request, Hub $hub, ListJobs $listJobs): JsonResponse
    {
        return $listJobs($request, $hub);
    }
}
