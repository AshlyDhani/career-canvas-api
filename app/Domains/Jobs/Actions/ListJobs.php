<?php

namespace App\Domains\Jobs\Actions;

use App\Domains\Jobs\Http\Requests\JobIndexRequest;
use App\Domains\Jobs\Http\Resources\JobListResource;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Services\JobQuery;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Shared list handler for both /api/jobs (global) and /api/hubs/{hub}/jobs
 * (hub-scoped). Applies validated filters, paginates, and — when nothing
 * matches — attaches §5 "no results" suggestions scoped to the same hub.
 */
class ListJobs
{
    public function __construct(private readonly JobQuery $jobQuery) {}

    public function __invoke(JobIndexRequest $request, ?Hub $hub = null): JsonResponse
    {
        $filters = $request->validated();

        $query = $this->jobQuery->build($filters);

        if ($hub !== null) {
            $query->where('hub_id', $hub->id);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $paginator = $query->paginate($perPage)->withQueryString();

        $meta = ['pagination' => ApiResponse::paginationMeta($paginator)];

        if ($hub !== null) {
            $meta['hub'] = $hub->slug;
        }

        if ($paginator->total() === 0) {
            $meta['suggestions'] = $this->jobQuery->suggestions(
                $this->jobQuery->baseScope($hub?->id)
            );
        }

        return ApiResponse::success(
            JobListResource::collection($paginator->getCollection()),
            $meta,
        );
    }
}
