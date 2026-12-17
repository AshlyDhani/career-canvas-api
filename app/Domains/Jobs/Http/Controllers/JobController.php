<?php

namespace App\Domains\Jobs\Http\Controllers;

use App\Domains\Jobs\Actions\ListJobs;
use App\Domains\Jobs\Http\Requests\JobIndexRequest;
use App\Domains\Jobs\Http\Resources\JobListResource;
use App\Domains\Jobs\Http\Resources\JobResource;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Services\JobQuery;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Public job listing endpoints (Stream A). Routes live in routes/jobs.php.
 */
class JobController extends Controller
{
    /**
     * GET /api/jobs — global list with filters, full-text search, sort, and
     * (on an empty result) "no results" suggestions.
     */
    public function index(JobIndexRequest $request, ListJobs $listJobs): JsonResponse
    {
        return $listJobs($request);
    }

    /**
     * GET /api/jobs/{slug} — a single published listing with full detail.
     */
    public function show(string $slug): JsonResponse
    {
        $job = Job::query()
            ->published()
            ->with([
                'hub', 'company', 'category', 'location', 'tags', 'eligibilityLabels',
                // Syndicated employer posts only — carries the screening
                // questions the in-platform application form has to render.
                'jobPost.screeningQuestions',
            ])
            ->where('slug', $slug)
            ->firstOrFail();

        return ApiResponse::success(new JobResource($job));
    }

    /**
     * GET /api/jobs/{slug}/related — similar published listings, preferring the
     * same category, then the same hub. Excludes the job itself.
     */
    public function related(string $slug): JsonResponse
    {
        $job = Job::query()->published()->where('slug', $slug)->firstOrFail();

        $related = Job::query()
            ->published()
            ->with(['hub', 'company', 'category', 'tags'])
            ->whereKeyNot($job->id)
            ->where(function ($q) use ($job) {
                $q->where('hub_id', $job->hub_id);

                if ($job->category_id !== null) {
                    $q->where('category_id', $job->category_id);
                }
            })
            ->tap(fn ($q) => JobQuery::orderRandomly($q))
            ->limit(6)
            ->get();

        // Widen to hub-only if the category was too narrow to fill the row.
        if ($related->count() < 3 && $job->category_id !== null) {
            $related = Job::query()
                ->published()
                ->with(['hub', 'company', 'category', 'tags'])
                ->whereKeyNot($job->id)
                ->where('hub_id', $job->hub_id)
                ->orderByDesc('is_featured')
                ->orderByDesc('published_at')
                ->limit(6)
                ->get();
        }

        return ApiResponse::success(JobListResource::collection($related));
    }
}
