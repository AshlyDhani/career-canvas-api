<?php

namespace App\Domains\Aggregation\Support;

use App\Support\SafeHtml;
use Illuminate\Support\Carbon;

/**
 * Keeps closed and long-dead vacancy notices out of the site.
 *
 * Council, commission and bank websites rarely take a notice down: Harare City
 * still lists its March 2023 vacancies and the Gender Commission page is a 2023
 * advert. A job board that republished those as new would be lying to its
 * readers, so a source can opt into these rules through `sources.config`:
 *
 *   - deadline_from_text  read the closing date out of the advert's own words
 *                         ("Closing Date: 24 April 2026", "DUE: 25 JAN 2027").
 *                         It outranks a date the board attached, which is often
 *                         only the listing's own expiry.
 *   - skip_closed         drop a posting whose closing date has passed.
 *   - max_age_days        drop a posting with no future closing date that was
 *                         published more than this many days ago.
 *   - require_date        drop a posting unless it proves it is current: a
 *                         closing date in the future, or a publish date inside
 *                         `max_age_days` (60 when unset).
 */
final class ListingFreshness
{
    private const DEFAULT_MAX_AGE_DAYS = 60;

    /**
     * Apply the source's freshness rules. Returns the listing (with a closing
     * date read from its text, when asked for) or null when it must be dropped.
     *
     * @param  array<string, mixed>  $config
     */
    public static function check(NormalizedListing $listing, array $config, ?Carbon $now = null): ?NormalizedListing
    {
        $now = $now ?? Carbon::now();

        if (! empty($config['deadline_from_text'])) {
            $stated = DateText::deadlineIn($listing->title.' '.SafeHtml::toText((string) $listing->description), $now);

            if ($stated !== null) {
                $listing = $listing->with(['deadlineAt' => $stated]);
            }
        }

        return self::isStale($listing, $config, $now) ? null : $listing;
    }

    /**
     * The same check on what a feed item or listing-page card says by itself,
     * BEFORE the posting is opened: it drops what is already provably closed or
     * old, so a years-old document is never downloaded just to be thrown away.
     * `require_date` waits for the opened posting, which may carry the date.
     *
     * @param  array<string, mixed>  $config
     */
    public static function precheck(NormalizedListing $listing, array $config, ?Carbon $now = null): ?NormalizedListing
    {
        return self::check($listing, array_diff_key($config, ['require_date' => true]), $now);
    }

    /**
     * Whether the listing is closed or too old under the source's rules.
     *
     * @param  array<string, mixed>  $config
     */
    public static function isStale(NormalizedListing $listing, array $config, ?Carbon $now = null): bool
    {
        $now = $now ?? Carbon::now();
        $deadline = DateText::endOfDayIfDateOnly($listing->deadlineAt);
        $open = $deadline !== null && $deadline->greaterThanOrEqualTo($now);

        if (! empty($config['skip_closed']) && $deadline !== null && ! $open) {
            return true;
        }

        if ($open) {
            return false;
        }

        $maxAge = isset($config['max_age_days']) ? max(1, (int) $config['max_age_days']) : null;
        $published = $listing->publishedAt;

        if ($maxAge !== null && $published !== null && $published->lessThan($now->copy()->subDays($maxAge))) {
            return true;
        }

        if (! empty($config['require_date'])) {
            $window = $maxAge ?? self::DEFAULT_MAX_AGE_DAYS;

            return $published === null || $published->lessThan($now->copy()->subDays($window));
        }

        return false;
    }
}
