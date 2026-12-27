<?php

namespace App\Domains\Seo\Http\Controllers;

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * schema.org JSON-LD endpoints (Stream E DoD). Returns ready-to-embed graphs
 * the frontend drops into <script type="application/ld+json">.
 */
class StructuredDataController extends Controller
{
    public function __construct(
        private readonly StructuredData $schema,
        private readonly JobDataSource $jobs,
    ) {}

    /**
     * GET /api/seo/jobs/{slug}/json-ld - JobPosting + BreadcrumbList for a job.
     */
    public function job(string $slug): JsonResponse
    {
        $job = $this->jobs->find($slug);

        if ($job === null) {
            throw new NotFoundHttpException('Job not found.');
        }

        $hub = Hubs::find($job->hub);
        $trail = [config('seo.site.name') => SiteUrl::home()];
        if ($hub !== null) {
            $trail[$hub->name] = SiteUrl::hub($hub->slug);
        }
        $trail[$job->title] = SiteUrl::job($job->slug);

        return ApiResponse::success([
            'json_ld' => [
                ...($this->schema->canEmitJobPosting($job) ? [$this->schema->jobPosting($job)] : []),
                $this->schema->breadcrumbList($trail),
            ],
        ]);
    }

    /**
     * GET /api/seo/organization - site-wide Organization graph.
     */
    public function organization(): JsonResponse
    {
        return ApiResponse::success([
            'json_ld' => [$this->schema->organization()],
        ]);
    }
}
