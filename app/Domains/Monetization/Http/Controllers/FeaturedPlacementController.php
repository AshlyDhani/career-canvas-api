<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Enums\CreditReason;
use App\Domains\Monetization\Enums\PlacementStatus;
use App\Domains\Monetization\Enums\PlacementType;
use App\Domains\Monetization\Exceptions\ForbiddenException;
use App\Domains\Monetization\Http\Requests\StoreFeaturedPlacementRequest;
use App\Domains\Monetization\Http\Resources\FeaturedPlacementResource;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Domains\Monetization\Services\CreditLedger;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — featured/sponsored placements (Module 10). Employers feature their
 * OWN posts instantly by spending credits (this controller); the paid-by-payment
 * path runs through PaymentController → PaymentFulfillment instead. A public read
 * lists currently-live placements so listings can boost them.
 */
class FeaturedPlacementController extends Controller
{
    public function __construct(private readonly CreditLedger $ledger) {}

    /** GET /api/featured-placements — currently-live placements (public), optional ?hub=. */
    public function index(Request $request): JsonResponse
    {
        $query = FeaturedPlacement::live()->orderByDesc('priority')->latest();

        if ($hub = $request->query('hub')) {
            $query->where('hub', $hub);
        }

        $placements = $query->paginate(min((int) $request->query('per_page', 15), 50));

        return ApiResponse::paginated($placements, FeaturedPlacementResource::collection($placements));
    }

    /**
     * POST /api/employer/featured-placements — feature one of the employer's own
     * posts by spending credits. Debit + placement are one transaction.
     */
    public function store(StoreFeaturedPlacementRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $type = ($data['placement_type'] ?? PlacementType::Featured->value) === PlacementType::Sponsored->value
            ? PlacementType::Sponsored
            : PlacementType::Featured;

        // Ownership: an employer may only feature their own direct posts.
        $hub = $data['hub'] ?? null;
        if ($data['placeable_type'] === 'job_post') {
            $post = JobPost::with('employerProfile')->findOrFail($data['placeable_id']);
            if ($post->employerProfile?->user_id !== $user->id) {
                throw new ForbiddenException('You can only feature your own posts.');
            }
            $hub ??= $post->hub;
        }

        $cost = $type === PlacementType::Sponsored
            ? (int) config('monetization.credit_costs.sponsored_placement')
            : (int) config('monetization.credit_costs.featured_placement');

        $days = $type === PlacementType::Sponsored
            ? (int) config('monetization.durations.sponsored_days')
            : (int) config('monetization.durations.featured_days');

        // Spend first — throws INSUFFICIENT_CREDITS (422) before anything is created.
        $this->ledger->spend($user, $cost, CreditReason::Featured, "Feature {$data['placeable_type']} #{$data['placeable_id']}", $data['placeable_type'], (int) $data['placeable_id']);

        $placement = FeaturedPlacement::create([
            'placement_type' => $type->value,
            'placeable_type' => $data['placeable_type'],
            'placeable_id' => $data['placeable_id'],
            'user_id' => $user->id,
            'hub' => $hub,
            'priority' => (int) ($data['priority'] ?? 0),
            'status' => PlacementStatus::Active->value,
            'starts_at' => now(),
            'ends_at' => now()->addDays($days),
        ]);

        // Reflect the badge on the underlying direct post.
        if ($data['placeable_type'] === 'job_post') {
            JobPost::whereKey($data['placeable_id'])->update(['is_featured' => true]);
        }

        return ApiResponse::success(new FeaturedPlacementResource($placement), status: 201);
    }
}
