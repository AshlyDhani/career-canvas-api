<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Http\Requests\GrantFeaturedPlacementRequest;
use App\Domains\Admin\Services\FeaturedPlacementManager;
use App\Domains\Monetization\Http\Resources\FeaturedPlacementResource;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D - admin featured/sponsored management (Module 12). Admins list every
 * placement, grant complimentary ones (no credit spend), and cancel active ones.
 */
class FeaturedPlacementController extends Controller
{
    public function __construct(private readonly FeaturedPlacementManager $placements) {}

    /** GET /api/admin/featured-placements?status= - all placements. */
    public function index(Request $request): JsonResponse
    {
        $query = FeaturedPlacement::orderByDesc('priority')->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $placements = $query->paginate(min((int) $request->query('per_page', 20), 100));

        return ApiResponse::paginated($placements, FeaturedPlacementResource::collection($placements));
    }

    /** POST /api/admin/featured-placements - grant a complimentary placement. */
    public function store(GrantFeaturedPlacementRequest $request): JsonResponse
    {
        $placement = $this->placements->grant($request->user(), $request->validated());

        return ApiResponse::success(new FeaturedPlacementResource($placement), status: 201);
    }

    /** POST /api/admin/featured-placements/{featuredPlacement}/cancel - pull a placement. */
    public function cancel(Request $request, FeaturedPlacement $featuredPlacement): JsonResponse
    {
        $this->placements->cancel($request->user(), $featuredPlacement);

        return ApiResponse::success(new FeaturedPlacementResource($featuredPlacement->fresh()));
    }
}
