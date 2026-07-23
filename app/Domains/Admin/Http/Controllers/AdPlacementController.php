<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Monetization\Http\Requests\StoreAdPlacementRequest;
use App\Domains\Monetization\Http\Requests\UpdateAdPlacementRequest;
use App\Domains\Monetization\Http\Resources\AdPlacementResource;
use App\Domains\Monetization\Models\AdPlacement;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — admin ad-slot management (Module 12). Full CRUD over ad inventory;
 * the public read is AdPlacementController in the Monetization domain.
 */
class AdPlacementController extends Controller
{
    public function __construct(private readonly AdminAudit $audit) {}

    /** GET /api/admin/ad-placements — all ad slots (any status). */
    public function index(Request $request): JsonResponse
    {
        $ads = AdPlacement::orderBy('slot')->orderBy('position')
            ->paginate(min((int) $request->query('per_page', 50), 100));

        return ApiResponse::paginated($ads, AdPlacementResource::collection($ads));
    }

    /** POST /api/admin/ad-placements — create a slot. */
    public function store(StoreAdPlacementRequest $request): JsonResponse
    {
        $ad = AdPlacement::create($request->validated());

        $this->audit->record($request->user(), 'create_ad_placement', $ad);

        return ApiResponse::success(new AdPlacementResource($ad), status: 201);
    }

    /** PATCH /api/admin/ad-placements/{adPlacement} — edit a slot. */
    public function update(UpdateAdPlacementRequest $request, AdPlacement $adPlacement): JsonResponse
    {
        $adPlacement->update($request->validated());

        $this->audit->record($request->user(), 'update_ad_placement', $adPlacement);

        return ApiResponse::success(new AdPlacementResource($adPlacement->fresh()));
    }

    /** DELETE /api/admin/ad-placements/{adPlacement} — remove a slot. */
    public function destroy(Request $request, AdPlacement $adPlacement): JsonResponse
    {
        $this->audit->record($request->user(), 'delete_ad_placement', $adPlacement);
        $adPlacement->delete();

        return ApiResponse::success(['message' => 'Ad placement deleted.']);
    }
}
