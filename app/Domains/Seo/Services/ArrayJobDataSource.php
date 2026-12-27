<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Data\SeoJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * In-memory {@see JobDataSource}. Backs tests and local demos so the entire SEO
 * surface (JSON-LD, sitemaps, facet pages) can be exercised before Stream A's
 * tables exist. Bind it in tests via $this->app->instance(JobDataSource::class, …).
 */
final class ArrayJobDataSource implements JobDataSource
{
    /** @var list<SeoJob> */
    private array $jobs;

    /**
     * @param  iterable<SeoJob|array<string, mixed>>  $jobs
     */
    public function __construct(iterable $jobs = [])
    {
        $normalized = [];
        foreach ($jobs as $job) {
            $normalized[] = $job instanceof SeoJob ? $job : SeoJob::fromArray($job);
        }
        $this->jobs = $normalized;
    }

    public function find(string $slug): ?SeoJob
    {
        foreach ($this->jobs as $job) {
            if ($job->slug === $slug) {
                return $job;
            }
        }

        return null;
    }

    public function forHub(string $hub, int $limit = 50000): array
    {
        return $this->sortedLive(
            array_filter($this->jobs, fn (SeoJob $j): bool => $j->hub === $hub),
            $limit,
        );
    }

    public function closedForHub(string $hub, int $limit = 50000): array
    {
        $now = CarbonImmutable::now();

        $closed = array_values(array_filter(
            $this->jobs,
            fn (SeoJob $j): bool => $j->hub === $hub && $j->isExpired($now) && $j->isIndexable($now),
        ));

        usort($closed, fn (SeoJob $a, SeoJob $b): int => ($b->validThrough?->getTimestamp() ?? 0) <=> ($a->validThrough?->getTimestamp() ?? 0));

        return array_slice($closed, 0, max(0, $limit));
    }

    public function all(int $limit = 50000): array
    {
        return $this->sortedLive($this->jobs, $limit);
    }

    public function categoriesForHub(string $hub): array
    {
        return $this->facets(
            $this->forHub($hub),
            fn (SeoJob $j): ?string => $j->category,
            fn (SeoJob $j): ?string => $j->categorySlug ?? ($j->category ? Str::slug($j->category) : null),
        );
    }

    public function locationsForHub(string $hub): array
    {
        return $this->facets(
            $this->forHub($hub),
            fn (SeoJob $j): ?string => $j->locationLocality,
            fn (SeoJob $j): ?string => $j->locationLocality ? Str::slug($j->locationLocality) : null,
        );
    }

    public function companies(?string $hub = null): array
    {
        $jobs = $hub === null ? $this->all() : $this->forHub($hub);

        return $this->facets(
            $jobs,
            fn (SeoJob $j): ?string => $j->company->name,
            fn (SeoJob $j): ?string => $j->company->slug ?? Str::slug($j->company->name),
        );
    }

    /**
     * @param  iterable<SeoJob>  $jobs
     * @return list<SeoJob>
     */
    private function sortedLive(iterable $jobs, int $limit): array
    {
        $now = CarbonImmutable::now();

        $live = array_values(array_filter(
            is_array($jobs) ? $jobs : iterator_to_array($jobs),
            fn (SeoJob $j): bool => ! $j->isExpired($now),
        ));

        usort($live, function (SeoJob $a, SeoJob $b): int {
            $ax = $a->datePosted?->getTimestamp() ?? 0;
            $bx = $b->datePosted?->getTimestamp() ?? 0;

            return $bx <=> $ax;
        });

        return array_slice($live, 0, max(0, $limit));
    }

    /**
     * @param  list<SeoJob>  $jobs
     * @param  callable(SeoJob): ?string  $nameOf
     * @param  callable(SeoJob): ?string  $slugOf
     * @return list<SeoFacet>
     */
    private function facets(array $jobs, callable $nameOf, callable $slugOf): array
    {
        /** @var array<string, SeoFacet> $byS */
        $byS = [];
        foreach ($jobs as $job) {
            $slug = $slugOf($job);
            $name = $nameOf($job);
            if ($slug === null || $name === null || $slug === '') {
                continue;
            }
            $prev = $byS[$slug] ?? null;
            $byS[$slug] = new SeoFacet($slug, $name, ($prev?->jobCount ?? 0) + 1);
        }

        $facets = array_values($byS);
        usort($facets, fn (SeoFacet $a, SeoFacet $b): int => $b->jobCount <=> $a->jobCount ?: strcmp($a->name, $b->name));

        return $facets;
    }
}
