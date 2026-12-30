<?php

namespace App\Domains\Aggregation\Support;

use App\Support\SafeHtml;
use Illuminate\Support\Str;

/**
 * What two copies of one vacancy still have in common after each job board
 * has dressed it its own way: the job title without its decoration, the town,
 * and the wording of the advert itself (DuplicateListings).
 */
final class ListingText
{
    /** Words in a run that is compared between two adverts. */
    private const RUN = 4;

    /** How much of an advert is read: the opening says what the job is. */
    private const WORDS = 600;

    /** Fewer runs than this and an advert is too short to judge by its wording. */
    public const ENOUGH = 20;

    /**
     * The title as every source would write it: lower case, no punctuation,
     * and no count of posts ("x2", "(2 posts)"). Other words in brackets stay:
     * "Waiter (Japanese Speaking)" is not the "Waiter" vacancy.
     */
    public static function titleKey(?string $title): string
    {
        $title = Str::lower(trim((string) $title));
        $title = str_replace('&', ' and ', $title);
        $title = preg_replace('/(?<![\p{L}\p{N}])(?:x\s?\d{1,2}|\d{1,2}\s?x|\d{1,2}\s+(?:posts?|positions?|vacanc(?:y|ies)))(?![\p{L}\p{N}])/u', ' ', $title) ?? $title;
        $title = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $title) ?? $title;

        return trim(preg_replace('/\s+/', ' ', $title) ?? $title);
    }

    /** The town, or '' when the source gave none worth comparing. */
    public static function placeKey(?string $label): string
    {
        $town = Str::lower(trim(explode(',', (string) $label)[0]));
        $town = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $town) ?? $town);

        return in_array($town, ['zimbabwe', 'remote', 'cruise ship', 'at sea', 'worldwide', 'various', 'nationwide', 'anywhere'], true) ? '' : $town;
    }

    /**
     * The advert's wording as a set of runs of four words in a row, punctuation
     * and layout aside.
     *
     * @return array<string, true>
     */
    public static function runs(?string $html): array
    {
        $text = Str::lower(SafeHtml::toText((string) $html));
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;
        $words = array_slice(preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::WORDS);
        $runs = [];

        for ($i = 0, $last = count($words) - self::RUN; $i <= $last; $i++) {
            $runs[implode(' ', array_slice($words, $i, self::RUN))] = true;
        }

        return $runs;
    }

    /**
     * How much of the shorter advert is also in the longer one, 0 to 1. One
     * board prints a heading or a "how to apply" line the other does not, so
     * the measure is of the shorter. Null when either is too short to judge.
     *
     * @param  array<string, true>  $one
     * @param  array<string, true>  $other
     */
    public static function shared(array $one, array $other): ?float
    {
        $fewest = min(count($one), count($other));

        if ($fewest < self::ENOUGH) {
            return null;
        }

        return count(array_intersect_key($one, $other)) / $fewest;
    }
}
