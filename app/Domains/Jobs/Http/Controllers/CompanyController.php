<?php

namespace App\Domains\Jobs\Http\Controllers;

use App\Domains\Jobs\Http\Resources\CompanyResource;
use App\Domains\Jobs\Http\Resources\JobListResource;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Services\JobQuery;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Companies jobs are attributed to (Stream A). Distinct from Stream C's
 * self-serve employer profiles.
 */
class CompanyController extends Controller
{
    /**
     * GET /api/companies - companies with published job counts, for the company
     * filter. Featured first, then most roles.
     */
    public function index(): JsonResponse
    {
        $companies = Company::query()
            ->withCount(['jobs' => fn ($q) => $q->published()])
            ->whereHas('jobs', fn ($q) => $q->published())
            ->orderByDesc('is_featured')
            ->orderByDesc('jobs_count')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(CompanyResource::collection($companies));
    }

    /**
     * GET /api/companies/{company} - a company plus its live listings (paginated).
     */
    public function show(Company $company): JsonResponse
    {
        $company->loadCount(['jobs' => fn ($q) => $q->published()]);

        $query = $company->jobs()
            ->viewable()
            ->with(['hub', 'company', 'category', 'tags']);

        JobQuery::closedLast($query);
        $query->orderByDesc('published_at')->orderByDesc('id');

        $jobs = $query->paginate(15)->withQueryString();

        return ApiResponse::success(
            [
                'company' => new CompanyResource($company),
                'jobs' => JobListResource::collection($jobs->getCollection()),
            ],
            ['pagination' => ApiResponse::paginationMeta($jobs)],
        );
    }
}
