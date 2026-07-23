<?php

namespace App\Domains\Aggregation\Http\Controllers;

use App\Domains\Aggregation\Http\Resources\SourceResource;
use App\Domains\Aggregation\Http\Resources\SourceRunResource;
use App\Domains\Aggregation\Jobs\ScrapeSource;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Admin-only source management for Stream A2. Registered from routes/jobs.php
 * behind auth:sanctum + EnsureAdmin. All responses use the shared envelope
 * (docs/API.md). Read-only observability + a manual "scrape now" trigger; the
 * registry itself is provisioned via SourceSeeder / migrations, not created here.
 */
class SourceController
{
    /** GET /api/aggregation/sources — the registry with status + counts. */
    public function index(): JsonResponse
    {
        $sources = Source::query()
            ->withCount('rawListings')
            ->orderBy('hub_slug')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(SourceResource::collection($sources));
    }

    /** GET /api/aggregation/sources/{source} — detail + recent runs. */
    public function show(Source $source): JsonResponse
    {
        $source->loadCount('rawListings');
        $source->load(['runs' => fn ($q) => $q->latest()->limit(10)]);

        return ApiResponse::success(new SourceResource($source));
    }

    /** POST /api/aggregation/sources/{source}/scrape — queue an on-demand scrape. */
    public function scrape(Source $source): JsonResponse
    {
        if (! $source->is_enabled || ! $source->robots_allowed) {
            return ApiResponse::error(
                'SOURCE_NOT_CRAWLABLE',
                'This source is disabled or crawl-restricted and cannot be scraped.',
                status: 409,
            );
        }

        ScrapeSource::dispatch($source->id);

        return ApiResponse::success(
            ['queued' => true, 'source' => $source->slug],
            status: 202,
        );
    }

    /** GET /api/aggregation/sources/{source}/runs — recent run history. */
    public function runs(Source $source): JsonResponse
    {
        $runs = $source->runs()->latest()->limit(25)->get();

        return ApiResponse::success(SourceRunResource::collection($runs));
    }
}
