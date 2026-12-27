<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Enums\WorkMode;
use App\Domains\Jobs\Http\Requests\JobIndexRequest;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The validated filters of a job listing page, read from the query string.
 * Anything malformed is dropped rather than failing the page: these arrive from
 * hand-edited and crawled URLs. Defaults (newest first, or best match for a
 * search, and any date) are left out, so an unfiltered page gives an empty array.
 */
final class ListingFilters
{
    /** Query keys that take a list of values. */
    public const LISTS = ['category', 'location', 'company', 'type', 'mode'];

    /**
     * @param  list<string>|null  $only  limit to these keys (default: all of them)
     * @return array<string, mixed>
     */
    public static function from(Request $request, SiteData $site, ?array $only = null): array
    {
        $keys = $only ?? ['q', 'date', 'sort', ...self::LISTS];
        $input = $request->only($keys);

        foreach (self::LISTS as $key) {
            if (isset($input[$key])) {
                $input[$key] = array_values(array_unique(array_filter((array) $input[$key], fn ($v) => is_string($v) && $v !== '')));
            }
        }

        // Free-text "where": match it to known locations, or to remote work.
        $where = trim((string) $request->query('where'));
        if ($where !== '' && in_array('location', $keys, true)) {
            $matches = $site->locations()
                ->filter(fn ($l) => str_contains(mb_strtolower($l->name), mb_strtolower($where)))
                ->pluck('slug')->all();

            if ($matches !== []) {
                $input['location'] = array_values(array_unique([...($input['location'] ?? []), ...$matches]));
            } elseif (str_contains(mb_strtolower($where), 'remote')) {
                $input['mode'] = array_values(array_unique([...($input['mode'] ?? []), WorkMode::Remote->value]));
            } else {
                $input['q'] = trim(($input['q'] ?? '').' '.$where);
            }
        }

        // Names and retired slugs become the current slug, so one filter has
        // one spelling in every link the page builds.
        if (! empty($input['category'])) {
            $slugs = $site->categories()->pluck('slug', 'slug');
            $byName = $site->categories()->mapWithKeys(fn ($c) => [mb_strtolower($c->name) => $c->slug]);
            $input['category'] = array_values(array_unique(array_map(
                fn (string $v) => $slugs[$v] ?? $byName[mb_strtolower($v)] ?? CategoryTaxonomy::resolve($v) ?? $v,
                $input['category'],
            )));
        }
        if (! empty($input['location'])) {
            $slugs = $site->locations()->pluck('slug', 'slug');
            $byName = $site->locations()->mapWithKeys(fn ($l) => [mb_strtolower($l->name) => $l->slug]);
            $input['location'] = array_values(array_unique(array_map(
                fn (string $v) => $slugs[$v] ?? $byName[mb_strtolower($v)] ?? $v,
                $input['location'],
            )));
        }

        // The default order is newest first, or best match when searching: only
        // a choice that differs from it is a filter.
        $searching = trim((string) ($input['q'] ?? '')) !== '';
        if (($input['sort'] ?? null) === ($searching ? 'relevance' : 'newest')) {
            unset($input['sort']);
        }
        if (($input['date'] ?? null) === 'any') {
            unset($input['date']);
        }

        $input = array_filter($input, fn ($v) => $v !== null && $v !== '' && $v !== []);

        return Validator::make($input, (new JobIndexRequest)->rules())->valid();
    }
}
