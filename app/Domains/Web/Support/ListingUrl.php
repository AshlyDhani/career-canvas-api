<?php

namespace App\Domains\Web\Support;

/**
 * The one URL of a job listing, for any hub and filter set.
 *
 * Every listing is the same page with different filters, and each state has a
 * single address:
 *
 *   /zimbabwe                         a hub
 *   /zimbabwe/category/technology     a hub and one category
 *   /zimbabwe/location/harare         a hub and one town
 *   /remote/category/technology?type=Contract    anything more is a query
 *   /jobs?hub=all                     every hub together (never indexed)
 *
 * The hub, and one category or else one town, live in the path because those
 * are the pages people search for. Other combinations are endless and stay in
 * the query string, out of the index.
 */
final class ListingUrl
{
    /** Scope value for "every hub". */
    public const ALL = 'all';

    /**
     * @param  list<string>  $categories  category slugs that have a page
     * @param  list<string>  $locations  location slugs that have a page
     */
    public function __construct(
        private readonly array $categories,
        private readonly array $locations,
    ) {}

    /**
     * The filter that sits in the path: ['category', slug], ['location', slug]
     * or null. A category wins over a town.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: string}|null
     */
    public function facet(string $scope, array $filters): ?array
    {
        if ($scope === self::ALL) {
            return null;
        }

        foreach (['category' => $this->categories, 'location' => $this->locations] as $key => $known) {
            $values = array_values((array) ($filters[$key] ?? []));

            if (count($values) === 1 && in_array($values[0], $known, true)) {
                return [$key, $values[0]];
            }
        }

        return null;
    }

    /**
     * The filters the path does not express.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function rest(string $scope, array $filters): array
    {
        if (($facet = $this->facet($scope, $filters)) !== null) {
            unset($filters[$facet[0]]);
        }

        return array_filter($filters, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** @param  array<string, mixed>  $filters */
    public function path(string $scope, array $filters = []): string
    {
        $path = $scope === self::ALL ? '/jobs' : '/'.$scope;
        $facet = $this->facet($scope, $filters);

        return $facet === null ? $path : "{$path}/{$facet[0]}/{$facet[1]}";
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function query(string $scope, array $filters = []): array
    {
        $query = $scope === self::ALL ? ['hub' => self::ALL] : [];

        foreach ($this->rest($scope, $filters) as $key => $value) {
            // One value reads better as ?type=Contract than ?type[0]=Contract.
            $query[$key] = is_array($value) && count($value) === 1 ? reset($value) : $value;
        }

        return $query;
    }

    /** @param  array<string, mixed>  $filters */
    public function to(string $scope, array $filters = [], int $page = 1): string
    {
        $query = $this->query($scope, $filters);

        if ($page > 1) {
            $query['page'] = $page;
        }

        return $this->path($scope, $filters).($query === [] ? '' : '?'.http_build_query($query));
    }
}
