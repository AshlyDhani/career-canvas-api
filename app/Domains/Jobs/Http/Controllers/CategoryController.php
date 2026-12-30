<?php

namespace App\Domains\Jobs\Http\Controllers;

use App\Domains\Jobs\Http\Resources\CategoryResource;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Job categories - the taxonomy behind the frontend filters and tiles (Stream A).
 */
class CategoryController extends Controller
{
    /**
     * GET /api/categories - all categories with published job counts, for the
     * filter dropdowns and category tiles.
     */
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->whereIn('slug', CategoryTaxonomy::slugs())
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(CategoryResource::collection($categories));
    }
}
