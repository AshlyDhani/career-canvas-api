<?php

namespace App\Domains\Jobs\Http\Controllers;

use App\Domains\Jobs\Http\Resources\LocationResource;
use App\Domains\Jobs\Models\Location;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Locations used for the location filter (Stream A).
 */
class LocationController extends Controller
{
    /**
     * GET /api/locations — places with published job counts, for the location
     * filter. Only places that currently have at least one live listing.
     */
    public function index(): JsonResponse
    {
        $locations = Location::query()
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->whereHas('jobs', fn ($q) => $q->published())
            ->orderByDesc('jobs_count')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(LocationResource::collection($locations));
    }
}
