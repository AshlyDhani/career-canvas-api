<?php

namespace App\Domains\Jobs\Support;

use App\Support\SafeHtml;
use Illuminate\Support\Str;

/**
 * One spelling for an employer's name, so the same employer written two ways
 * is recognised as one: "Research Council of Zimbabwe (RCZ)", "The Research
 * Council of Zimbabwe" and "RESEARCH COUNCIL OF ZIMBABWE (PVT) LTD" all read
 * "research council of zimbabwe", and "Baker&#039;s Inn", "Baker’s Inn" and
 * "Bakers Inn" all read "bakers inn".
 */
final class CompanyName
{
    /** Words that say what kind of body it is, not which one. */
    private const LEGAL = ['pvt', 'private', 'ltd', 'limited', 'plc', 'inc', 'incorporated', 'llc', 'pty'];

    /** Words left out of a short name: the RCZ is the Research Council of Zimbabwe. */
    private const SMALL = ['of', 'the', 'and', 'for', 'in', 'at'];

    /**
     * The name as it is shown: plain text on one line. A source that sends
     * "Baker&#039;s Inn" or "Science &amp;amp; Technology" means "Baker's Inn"
     * and "Science & Technology".
     */
    public static function clean(?string $name): string
    {
        return SafeHtml::line($name);
    }

    /**
     * The name in lower case, without a short name in brackets, "the" in front
     * or a legal ending. An apostrophe is not a space: "Baker's Inn", "Baker’s
     * Inn" and "Bakers Inn" are one name.
     */
    public static function key(?string $name): string
    {
        $name = Str::lower(self::clean($name));
        $name = preg_replace('/(?<=[\p{L}\p{N}])[\'’‘`´](?=\p{L})/u', '', $name) ?? $name;
        $name = preg_replace('/\([^)]*\)/u', ' ', $name) ?? $name;
        $name = str_replace('&', ' and ', $name);
        $name = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $name) ?? $name;
        $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (($words[0] ?? null) === 'the') {
            array_shift($words);
        }

        while ($words !== [] && in_array(end($words), self::LEGAL, true)) {
            array_pop($words);
        }

        // "Plan International Zimbabwe" is Plan International here. The country
        // stays where it is the name: "Air Zimbabwe", "Reserve Bank of Zimbabwe".
        $rest = array_slice($words, 0, -1);

        if (end($words) === 'zimbabwe' && $rest !== [] && ! in_array(end($rest), self::SMALL, true) && strlen(implode(' ', $rest)) >= 4) {
            $words = $rest;
        }

        return implode(' ', $words);
    }

    /**
     * Whether two names are one employer: the same once tidied, one a short
     * name for the other ("RCZ"), or one the other with more words ("Econet"
     * and "Econet Wireless Zimbabwe"). Two blank names are not a match.
     */
    public static function same(?string $one, ?string $other): bool
    {
        $a = self::key($one);
        $b = self::key($other);

        if ($a === '' || $b === '') {
            return false;
        }

        if ($a === $b || self::initials($a) === str_replace(' ', '', $b) || self::initials($b) === str_replace(' ', '', $a)) {
            return true;
        }

        [$short, $long] = strlen($a) <= strlen($b) ? [$a, $b] : [$b, $a];

        return strlen($short) >= 4 && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($short, '/').'(?![\p{L}\p{N}])/u', $long) === 1;
    }

    /** The first letters of its main words, for a name of two words or more. */
    private static function initials(string $key): string
    {
        $words = array_values(array_diff(explode(' ', $key), self::SMALL));

        return count($words) < 2 ? "\0" : implode('', array_map(fn (string $word) => mb_substr($word, 0, 1), $words));
    }
}
