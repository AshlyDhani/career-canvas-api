<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Monetization\Http\Resources\AdPlacementResource;
use App\Domains\Monetization\Models\AdPlacement;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — public ad slot feed (Module 10). The frontend fetches the live ads
 * for a slot (optionally scoped to a hub) and renders AdSense units or banners.
 * Admin CRUD lives in Admin\AdPlacementController.
 */
class AdPlacementController extends Controller
{
    /** GET /api/ad-placements?slot=&hub= — live ads, ordered by position. */
    public function index(Request $request): JsonResponse
    {
        $query = AdPlacement::live()->orderBy('position');

        if ($slot = $request->query('slot')) {
            $query->where('slot', $slot);
        }

        if ($hub = $request->query('hub')) {
            // Hub-scoped ads plus global (null-hub) inventory.
            $query->where(fn ($q) => $q->where('hub', $hub)->orWhereNull('hub'));
        }

        return ApiResponse::success(AdPlacementResource::collection($query->get()));
    }
}
