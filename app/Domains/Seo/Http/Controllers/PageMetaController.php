<?php

namespace App\Domains\Seo\Http\Controllers;

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Services\MetaService;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Seo\Support\Hub;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Per-page SEO bundles (Stream E). Each endpoint returns { meta, json_ld } that
 * the frontend renders into <head>: canonical, robots, OpenGraph/Twitter and
 * the schema.org graph (BreadcrumbList + page-specific types). Covers the home,
 * jobs index, blog index, the three hubs, and hub-scoped category / location /
 * company landing pages.
 */
class PageMetaController extends Controller
{
    public function __construct(
        private readonly MetaService $meta,
        private readonly StructuredData $schema,
        private readonly JobDataSource $jobs,
    ) {}

    public function home(): JsonResponse
    {
        return $this->bundle(
            $this->meta->home(),
            [
                $this->schema->organization(),
                $this->schema->breadcrumbList([config('seo.site.name') => SiteUrl::home()]),
            ],
        );
    }

    public function jobsIndex(): JsonResponse
    {
        return $this->bundle(
            $this->meta->jobsIndex(),
            [$this->schema->breadcrumbList([
                config('seo.site.name') => SiteUrl::home(),
                'Jobs' => SiteUrl::jobs(),
            ])],
        );
    }

    public function blogIndex(): JsonResponse
    {
        return $this->bundle(
            $this->meta->blogIndex(),
            [$this->schema->breadcrumbList([
                config('seo.site.name') => SiteUrl::home(),
                'Blog' => SiteUrl::blog(),
            ])],
        );
    }

    public function hub(string $hub): JsonResponse
    {
        $model = $this->requireHub($hub);

        return $this->bundle(
            $this->meta->hub($model),
            [$this->schema->breadcrumbList([
                config('seo.site.name') => SiteUrl::home(),
                $model->name => SiteUrl::hub($model->slug),
            ])],
        );
    }

    public function category(string $hub, string $category): JsonResponse
    {
        $model = $this->requireHub($hub);
        $facet = $this->requireFacet($this->jobs->categoriesForHub($hub), $category);

        return $this->bundle(
            $this->meta->category($model, $facet),
            [$this->schema->breadcrumbList([
                config('seo.site.name') => SiteUrl::home(),
                $model->name => SiteUrl::hub($model->slug),
                $facet->name => SiteUrl::category($model->slug, $facet->slug),
            ])],
        );
    }

    public function location(string $hub, string $location): JsonResponse
    {
        $model = $this->requireHub($hub);
        $facet = $this->requireFacet($this->jobs->locationsForHub($hub), $location);

        return $this->bundle(
            $this->meta->location($model, $facet),
            [$this->schema->breadcrumbList([
                config('seo.site.name') => SiteUrl::home(),
                $model->name => SiteUrl::hub($model->slug),
                $facet->name => SiteUrl::location($model->slug, $facet->slug),
            ])],
        );
    }

    public function company(string $company): JsonResponse
    {
        $facet = $this->requireFacet($this->jobs->companies(), $company);

        return $this->bundle(
            $this->meta->company($facet),
            [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Organization',
                    'name' => $facet->name,
                    'url' => SiteUrl::company($facet->slug),
                ],
                $this->schema->breadcrumbList([
                    config('seo.site.name') => SiteUrl::home(),
                    'Companies' => SiteUrl::to('/companies'),
                    $facet->name => SiteUrl::company($facet->slug),
                ]),
            ],
        );
    }

    public function job(string $slug): JsonResponse
    {
        $job = $this->jobs->find($slug);
        if ($job === null) {
            throw new NotFoundHttpException('Job not found.');
        }

        $hubModel = Hubs::find($job->hub);
        $trail = [config('seo.site.name') => SiteUrl::home()];
        if ($hubModel !== null) {
            $trail[$hubModel->name] = SiteUrl::hub($hubModel->slug);
        }
        $trail[$job->title] = SiteUrl::job($job->slug);

        return $this->bundle(
            $this->meta->job($job),
            [
                ...($this->schema->canEmitJobPosting($job) ? [$this->schema->jobPosting($job)] : []),
                $this->schema->breadcrumbList($trail),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<array<string, mixed>>  $jsonLd
     */
    private function bundle(array $meta, array $jsonLd): JsonResponse
    {
        return ApiResponse::success([
            'meta' => $meta,
            'json_ld' => $jsonLd,
        ]);
    }

    private function requireHub(string $hub): Hub
    {
        return Hubs::find($hub) ?? throw new NotFoundHttpException('Unknown hub.');
    }

    /**
     * @param  list<SeoFacet>  $facets
     */
    private function requireFacet(array $facets, string $slug): SeoFacet
    {
        foreach ($facets as $facet) {
            if ($facet->slug === $slug) {
                return $facet;
            }
        }

        throw new NotFoundHttpException('No live listings for this page.');
    }
}
