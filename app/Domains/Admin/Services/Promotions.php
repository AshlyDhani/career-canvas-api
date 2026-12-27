<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\Promotion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Decides what an ad position shows: a partner promotion (the site's own, an
 * affiliate's or a client's banner, poster, card or widget), the AdSense unit,
 * or the AdSense unit with a promotion standing in for it.
 *
 * The rules, in order:
 *  - A client's booked placement that fits the position has it outright.
 *  - Otherwise a position shared with AdSense goes to a partner for a set
 *    share of page views (Settings, Advertising) and to AdSense for the rest.
 *  - A position is never left empty. Where AdSense has it, a promotion stands
 *    in: it shows until the Google ad has loaded, and stays when Google has
 *    no ad to show (a new site, an unfilled request, a blocked script).
 *  - A page mixes what it shows. Promotions are grouped by topic
 *    (scholarships, hosting, travel): topics take turns down the page, and
 *    neither a topic nor a promotion fills two positions in a row while
 *    something else can go there.
 *  - A promotion is not repeated on a page while others are left. When only
 *    a repeat, or the topic just shown, is left, AdSense has the position and
 *    that promotion only stands in.
 *  - Which topic leads, and which of a topic's promotions is shown, is random
 *    by weight.
 *  - A partner with several posters shows up to three of them in the one
 *    position, taking turns (`rotation`).
 *
 * The public pages are cached whole, so "random" means per page and per cache
 * period, not per visitor.
 */
class Promotions
{
    public const CACHE_KEY = 'promotions.v1';

    /** @var Collection<int, Promotion>|null read once per request */
    private ?Collection $live = null;

    public function __construct(private readonly AdPositions $positions, private readonly PageCache $pages) {}

    /**
     * Say what the page being rendered is about, so promotions aimed at a hub
     * or a category can match it. Pages that are about neither say nothing.
     */
    public function context(?string $hub, ?string $category = null): void
    {
        request()->attributes->set('promotions.context', [$hub ?: null, $category ?: null]);
    }

    /**
     * What an ad position shows. `adsense` says its AdSense unit goes there.
     * `promotion` is the partner promotion that has the position to itself
     * (adsense false), or the one standing in for the AdSense unit until that
     * loads (adsense true). Both empty: nothing of either. `rotation` is what
     * the position shows in turn: that promotion first, then up to two more
     * posters or cards of the same partner.
     *
     * @return array{promotion: ?Promotion, adsense: bool, rotation: array<int, Promotion>}
     */
    public function fill(?string $position, string $shape): array
    {
        // What this page has shown so far, and what the position before this one showed.
        $page = request()->attributes->get('promotions.used', []) + ['ids' => [], 'groups' => [], 'last' => null, 'lastId' => null];
        $slot = $this->pick($position, $shape, $page);
        $chosen = $slot['promotion'];

        if ($chosen !== null) {
            // Everything in the rotation has been shown; the topic has had one turn.
            $page['ids'] = array_merge($page['ids'], array_map(fn (Promotion $promotion) => $promotion->getKey(), $slot['rotation']));
            $page['groups'][] = $chosen->group();
        }

        $page['last'] = $chosen?->group();
        $page['lastId'] = $chosen?->getKey();
        request()->attributes->set('promotions.used', $page);

        return $slot;
    }

    /** The promotion that has this position to itself, or null when AdSense (or nothing) has it. */
    public function choose(?string $position, string $shape): ?Promotion
    {
        $slot = $this->fill($position, $shape);

        return $slot['adsense'] ? null : $slot['promotion'];
    }

    /**
     * @param  array{ids: array<int, mixed>, groups: array<int, string>, last: ?string, lastId: mixed}  $page
     * @return array{promotion: ?Promotion, adsense: bool, rotation: array<int, Promotion>}
     */
    private function pick(?string $position, string $shape, array $page): array
    {
        if (! $this->positions->isOn($position)) {
            return ['promotion' => null, 'adsense' => false, 'rotation' => []];
        }

        $show = $this->positions->show($position);
        // Whether AdSense can go here at all (not in a position kept for partners, or one with no unit).
        $adsense = $this->positions->unit($position, $shape) !== null;

        // Kept for AdSense alone: nothing of ours goes there, not even as a stand-in.
        if ($show === AdPositions::SHOW_ADSENSE) {
            return ['promotion' => null, 'adsense' => $adsense, 'rotation' => []];
        }

        [$hub, $category] = request()->attributes->get('promotions.context', [null, null]);

        $fitting = $this->live()->filter(fn (Promotion $promotion) => $promotion->fits($position, $shape, $hub, $category))->values();
        $times = collect($page['ids'])->countBy();

        // A client's booked placement comes first. Booked into named positions
        // it has every one of them; otherwise it shows once on a page.
        $booked = $fitting->filter(fn (Promotion $promotion) => $promotion->is_booked && (! $times->has($promotion->getKey()) || (array) $promotion->positions !== []))->values();

        if ($booked->isNotEmpty()) {
            $chosen = self::byWeight($booked);

            return ['promotion' => $chosen, 'adsense' => false, 'rotation' => self::rotation($chosen, $booked, $times)];
        }

        $open = $fitting->reject(fn (Promotion $promotion) => $promotion->is_booked)->values();

        if ($open->isEmpty()) {
            return ['promotion' => null, 'adsense' => $adsense, 'rotation' => []];
        }

        $chosen = $this->next($open, $page);

        // The partner has the position for its share of page views. AdSense
        // has it for the rest, and whenever the only thing left to show is a
        // repeat or the topic the position before showed. Either way the
        // promotion is on the page: as the advert, or standing in for Google's.
        $stale = $times->has($chosen->getKey()) || $chosen->group() === $page['last'];

        return [
            'promotion' => $chosen,
            'adsense' => $adsense && ($stale || random_int(1, 100) > self::share()),
            'rotation' => self::rotation($chosen, $open, $times),
        ];
    }

    /**
     * What a position shows in turn: the chosen promotion, then up to two
     * more posters or cards of the same partner and topic that fit here and
     * are not on the page yet. A widget, or a partner with one advert, is
     * shown alone.
     *
     * @param  Collection<int, Promotion>  $fitting
     * @param  Collection<int|string, int>  $times  how often each promotion is on the page already
     * @return array<int, Promotion>
     */
    private static function rotation(Promotion $chosen, Collection $fitting, Collection $times): array
    {
        $most = max(1, (int) config('site.ads.rotation', 3));
        $turns = [$chosen];

        if ($most < 2 || $chosen->kind === Promotion::KIND_WIDGET || blank($chosen->partner)) {
            return $turns;
        }

        $others = $fitting->filter(fn (Promotion $promotion) => $promotion->getKey() !== $chosen->getKey()
            && $promotion->kind !== Promotion::KIND_WIDGET
            && $promotion->partner === $chosen->partner
            && $promotion->group() === $chosen->group()
            && $promotion->form() === $chosen->form()
            && ! $times->has($promotion->getKey()))->values();

        while (count($turns) < $most && $others->isNotEmpty()) {
            $next = self::byWeight($others);
            $turns[] = $next;
            $others = $others->reject(fn (Promotion $promotion) => $promotion->getKey() === $next->getKey())->values();
        }

        return $turns;
    }

    /**
     * The promotion that goes next on this page, out of those that fit.
     *
     * @param  Collection<int, Promotion>  $open  not empty
     * @param  array{ids: array<int, mixed>, groups: array<int, string>, last: ?string, lastId: mixed}  $page
     */
    private function next(Collection $open, array $page): Promotion
    {
        $times = collect($page['ids'])->countBy();
        $turns = collect($page['groups'])->countBy();

        // Each rule narrows the choice, unless it would leave nothing:
        $rules = [
            // not the topic the position before showed,
            fn (Collection $left) => $left->filter(fn (Promotion $promotion) => $promotion->group() !== $page['last']),
            // nor the same promotion again,
            fn (Collection $left) => $left->filter(fn (Promotion $promotion) => $promotion->getKey() !== $page['lastId']),
            // then the ones this page has shown least (not at all, while there are any),
            function (Collection $left) use ($times) {
                $fewest = $left->min(fn (Promotion $promotion) => $times->get($promotion->getKey(), 0));

                return $left->filter(fn (Promotion $promotion) => $times->get($promotion->getKey(), 0) === $fewest);
            },
            // from the topics that have had the fewest turns.
            function (Collection $left) use ($turns) {
                $fewest = $left->min(fn (Promotion $promotion) => $turns->get($promotion->group(), 0));

                return $left->filter(fn (Promotion $promotion) => $turns->get($promotion->group(), 0) === $fewest);
            },
        ];

        $left = $open;

        foreach ($rules as $rule) {
            $kept = $rule($left);
            $left = $kept->isNotEmpty() ? $kept : $left;
        }

        // A topic is as heavy as its heaviest promotion, so one with many
        // promotions does not crowd out one with few.
        $topics = $left->groupBy(fn (Promotion $promotion) => $promotion->group());
        $weights = $topics->map(fn (Collection $promotions) => max(1, (int) $promotions->max('weight')));
        $roll = random_int(1, (int) $weights->sum());
        $topic = $weights->keys()->last();

        foreach ($weights as $key => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                $topic = $key;
                break;
            }
        }

        return self::byWeight($topics[$topic]->values());
    }

    /**
     * Every promotion that could show right now. Never throws: before the
     * table exists or with the database down there are simply none.
     *
     * @return Collection<int, Promotion>
     */
    public function live(): Collection
    {
        if ($this->live !== null) {
            return $this->live;
        }

        try {
            $rows = Cache::get(self::CACHE_KEY);

            if (! is_array($rows)) {
                $rows = Promotion::query()->where('is_active', true)->orderBy('id')->get()
                    ->map(fn (Promotion $promotion) => $promotion->getAttributes())->all();
                Cache::forever(self::CACHE_KEY, $rows);
            }

            $now = now();

            // A plain collection: grouped by topic below, and an Eloquent one reads keys as model ids.
            return $this->live = Promotion::hydrate($rows)->toBase()->filter(fn (Promotion $promotion) => $promotion->isLive($now))->values();
        } catch (Throwable) {
            return $this->live = new Collection;
        }
    }

    /** Percent of page views a position shared with AdSense gives to a partner. */
    public static function share(): int
    {
        $share = config('site.ads.partner_share');

        return is_numeric($share) ? max(0, min(100, (int) $share)) : 50;
    }

    /** After any change: forget the cached rows and the pages built from them. */
    public function flush(): void
    {
        $this->live = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }

        $this->pages->flush();
    }

    /** @param  Collection<int, Promotion>  $promotions  not empty */
    private static function byWeight(Collection $promotions): Promotion
    {
        $total = $promotions->sum(fn (Promotion $promotion) => max(1, (int) $promotion->weight));
        $roll = random_int(1, $total);

        foreach ($promotions as $promotion) {
            $roll -= max(1, (int) $promotion->weight);

            if ($roll <= 0) {
                return $promotion;
            }
        }

        return $promotions->last();
    }
}
