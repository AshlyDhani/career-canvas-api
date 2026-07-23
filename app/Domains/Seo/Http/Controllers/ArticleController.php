<?php

namespace App\Domains\Seo\Http\Controllers;

use App\Domains\Seo\Http\Resources\ArticleCategoryResource;
use App\Domains\Seo\Http\Resources\ArticleResource;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public blog endpoints (Stream E). Read-only; only published, non-future
 * articles are exposed. Detail responses carry `meta` + `json_ld` for the
 * frontend <head>.
 */
class ArticleController extends Controller
{
    /**
     * GET /api/seo/articles — paginated list, filterable by category & hub.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->integer('per_page', 15), 1), 50);

        $query = Article::query()
            ->published()
            ->with('category')
            ->latest('published_at');

        if ($request->filled('hub')) {
            $query->where('hub', $request->string('hub'));
        }

        if ($request->filled('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->string('category')));
        }

        $paginator = $query->paginate($perPage)->withQueryString();

        return ApiResponse::paginated(
            $paginator,
            ArticleResource::collection($paginator->getCollection()),
        );
    }

    /**
     * GET /api/seo/articles/{slug} — full article + SEO payload.
     */
    public function show(string $slug): JsonResponse
    {
        $article = Article::query()
            ->published()
            ->with('category')
            ->where('slug', $slug)
            ->firstOrFail();

        return ApiResponse::success(
            (new ArticleResource($article))->withBody(),
        );
    }

    /**
     * GET /api/seo/article-categories — categories with live article counts.
     */
    public function categories(): JsonResponse
    {
        $categories = ArticleCategory::query()
            ->withCount(['articles as articles_count' => fn ($q) => $q->published()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(
            ArticleCategoryResource::collection($categories),
        );
    }
}
