<?php

namespace App\Domains\Shared\Services;

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Models\Subscriber;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides which jobs a subscriber is told about, in one place, so the digest,
 * the "see all" link and the preference summary can never disagree.
 *
 * The rules:
 *  - categories: when chosen, only jobs filed under one of them.
 *  - hubs: when chosen, only jobs in one of them.
 *  - cities: a city narrows the LOCAL jobs. Remote and cruise-ship jobs have no
 *    city, so they are still sent to someone who picked a city, but only when
 *    that person also chose the Remote or Cruise Ship hub by name. Someone who
 *    picks only "Harare" gets Harare jobs and nothing else.
 */
class JobAlertMatcher
{
    /**
     * Open jobs matching the subscriber, newest first, optionally only those
     * published after $since.
     *
     * @return Builder<Job>
     */
    public function query(Subscriber $subscriber, ?CarbonInterface $since = null): Builder
    {
        $hubs = $subscriber->hubs ?? [];
        $categories = $subscriber->categories ?? [];
        $locations = $subscriber->locations ?? [];

        $query = Job::query()->published()->with(['company', 'category', 'location', 'hub']);

        if ($since !== null) {
            $query->where('published_at', '>', $since);
        }

        if ($categories !== []) {
            $query->whereIn('category_id', Category::query()->whereIn('slug', $categories)->select('id'));
        }

        $hubIds = fn (array $slugs) => Hub::query()->whereIn('slug', $slugs)->select('id');

        if ($locations !== []) {
            $elsewhere = array_values(array_diff($hubs, [Hubs::ZIMBABWE]));

            $query->where(function (Builder $match) use ($locations, $hubs, $elsewhere, $hubIds) {
                $match->where(function (Builder $local) use ($locations, $hubs, $hubIds) {
                    $local->whereIn('location_id', Location::query()->whereIn('slug', $locations)->select('id'));
                    if ($hubs !== []) {
                        $local->whereIn('hub_id', $hubIds($hubs));
                    }
                });

                if ($elsewhere !== []) {
                    $match->orWhereIn('hub_id', $hubIds($elsewhere));
                }
            });
        } elseif ($hubs !== []) {
            $query->whereIn('hub_id', $hubIds($hubs));
        }

        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    /**
     * The jobs listing filtered the way the alert is, for "see all matching jobs".
     */
    public function listingUrl(Subscriber $subscriber): string
    {
        $hubs = $subscriber->hubs ?? [];
        $locations = $subscriber->locations ?? [];

        // The listing shows one hub or all of them. Local is its default.
        $hub = match (true) {
            count($hubs) === 1 => $hubs[0] === Hubs::ZIMBABWE ? null : $hubs[0],
            $hubs === [] && $locations !== [] => null,
            default => 'all',
        };

        $params = array_filter([
            'hub' => $hub,
            'category' => $subscriber->categories ?? [],
            'location' => $locations,
        ]);

        return SiteUrl::jobs().($params === [] ? '' : '?'.http_build_query($params));
    }

    /**
     * The alert in words, for the confirmation mail and the manage page.
     *
     * @return array{hubs: string, categories: string, locations: string, frequency: string}
     */
    public function summary(Subscriber $subscriber): array
    {
        $hubNames = array_map(fn (string $slug) => Hubs::find($slug)?->name ?? $slug, $subscriber->hubs ?? []);
        $categoryNames = array_map(fn (string $slug) => CategoryTaxonomy::find($slug)['name'] ?? $slug, $subscriber->categories ?? []);
        $locationNames = ($subscriber->locations ?? []) === []
            ? []
            : Location::query()->whereIn('slug', $subscriber->locations)->orderBy('name')->pluck('name')->all();

        return [
            'hubs' => $hubNames === [] ? 'Zimbabwe, remote and cruise ship jobs' : self::sentence($hubNames),
            'categories' => $categoryNames === [] ? 'All categories' : self::sentence($categoryNames),
            'locations' => $locationNames === [] ? 'Anywhere' : self::sentence($locationNames),
            'frequency' => $subscriber->frequency === Subscriber::DAILY ? 'Every day' : 'Once a week',
        ];
    }

    /** One short line describing the alert, e.g. "Technology, Engineering in Harare". */
    public function headline(Subscriber $subscriber): string
    {
        $summary = $this->summary($subscriber);
        $parts = [];

        $parts[] = ($subscriber->categories ?? []) === [] ? 'All categories' : $summary['categories'];
        if (($subscriber->locations ?? []) !== []) {
            $parts[] = $summary['locations'];
        }
        if (($subscriber->hubs ?? []) !== []) {
            $parts[] = $summary['hubs'];
        }

        return implode(' · ', $parts);
    }

    /** @param  list<string>  $items */
    private static function sentence(array $items): string
    {
        return implode(', ', $items);
    }
}
