<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Http\Requests\GrantFeaturedPlacementRequest;
use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Enums\PlacementStatus;
use App\Domains\Monetization\Enums\PlacementType;
use App\Domains\Monetization\Http\Resources\FeaturedPlacementResource;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — admin featured/sponsored management (Module 12). Admins list every
 * placement, grant complimentary ones (no credit spend), and cancel active ones.
 */
class FeaturedPlacementController extends Controller
{
    public function __construct(private readonly AdminAudit $audit) {}

    /** GET /api/admin/featured-placements?status= — all placements. */
    public function index(Request $request): JsonResponse
    {
        $query = FeaturedPlacement::orderByDesc('priority')->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $placements = $query->paginate(min((int) $request->query('per_page', 20), 100));

        return ApiResponse::paginated($placements, FeaturedPlacementResource::collection($placements));
    }

    /** POST /api/admin/featured-placements — grant a complimentary placement. */
    public function store(GrantFeaturedPlacementRequest $request): JsonResponse
    {
        $data = $request->validated();

        $type = ($data['placement_type'] ?? PlacementType::Featured->value) === PlacementType::Sponsored->value
            ? PlacementType::Sponsored
            : PlacementType::Featured;

        $days = (int) ($data['days'] ?? config('monetization.durations.featured_days'));

        $placement = FeaturedPlacement::create([
            'placement_type' => $type->value,
            'placeable_type' => $data['placeable_type'],
            'placeable_id' => $data['placeable_id'],
            'hub' => $data['hub'] ?? null,
            'priority' => (int) ($data['priority'] ?? 0),
            'status' => PlacementStatus::Active->value,
            'starts_at' => now(),
            'ends_at' => now()->addDays($days),
        ]);

        if ($data['placeable_type'] === 'job_post') {
            JobPost::whereKey($data['placeable_id'])->update(['is_featured' => true]);
        }

        $this->audit->record($request->user(), 'grant_featured_placement', $placement);

        return ApiResponse::success(new FeaturedPlacementResource($placement), status: 201);
    }

    /** POST /api/admin/featured-placements/{featuredPlacement}/cancel — pull a placement. */
    public function cancel(Request $request, FeaturedPlacement $featuredPlacement): JsonResponse
    {
        $featuredPlacement->update(['status' => PlacementStatus::Cancelled->value]);

        // Drop the badge on a direct post only if it has no other live placement.
        if ($featuredPlacement->placeable_type === 'job_post') {
            $stillLive = FeaturedPlacement::live()
                ->where('placeable_type', 'job_post')
                ->where('placeable_id', $featuredPlacement->placeable_id)
                ->exists();

            if (! $stillLive) {
                JobPost::whereKey($featuredPlacement->placeable_id)->update(['is_featured' => false]);
            }
        }

        $this->audit->record($request->user(), 'cancel_featured_placement', $featuredPlacement);

        return ApiResponse::success(new FeaturedPlacementResource($featuredPlacement->fresh()));
    }
}
