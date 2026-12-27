<?php

namespace App\Domains\Aggregation\Support;

use Illuminate\Support\Carbon;

/**
 * Reads dates the way Zimbabwean vacancy notices write them: "24 April 2026",
 * "January 04, 2027", "15/03/2023" (day first), "Uploaded: 20 Mar 2023",
 * "Closes Jan 04" (no year), "DUE: 25 JAN 2027".
 *
 * Carbon::parse alone is not enough: it reads 04/03/2026 as the 3rd of April,
 * throws on 15/03/2023, and cannot find a date inside a sentence.
 */
final class DateText
{
    private const MONTH = '(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)';

    /**
     * Phrases that introduce a closing date. "due" alone is too common a word
     * ("due to"), so it needs a colon, "date", "by" or "on" after it.
     */
    private const DEADLINE_CUE = '(?:closing\s+date|close?s?\s+on|closes|deadline|due\s*(?:date|by|on)?\s*[:\-]|due\s+(?:date|by|on)|(?:not|no)\s+later\s+than|on\s+or\s+before|expiry\s+date|expires?\s+on|(?:submitted|received|delivered)\s+by)';

    /**
     * The first date found in a value, at the start of that day. Null when the
     * value holds no recognisable date.
     */
    public static function parse(?string $value, ?Carbon $now = null): ?Carbon
    {
        $value = trim(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $value = preg_replace('/[\x{00A0}\s]+/u', ' ', $value) ?? $value;

        if ($value === '') {
            return null;
        }

        // A machine timestamp (JSON-LD, <meta>, <time datetime>) keeps its time.
        if (preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}\S*)?$/', $value) === 1) {
            return self::safe(fn () => Carbon::parse($value));
        }

        $m = [];

        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $value, $m) === 1) {
            return self::make((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // 24 April 2026, 14th April 2023, 20-Mar-2023
        if (preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?[\s.\-]*(?:of\s+)?'.self::MONTH.'[\s.,\-]*(\d{4})\b/i', $value, $m) === 1) {
            return self::make((int) $m[3], self::month($m[2]), (int) $m[1]);
        }

        // April 24, 2026
        if (preg_match('/\b'.self::MONTH.'[\s.]*(\d{1,2})(?:st|nd|rd|th)?[\s,]+(\d{4})\b/i', $value, $m) === 1) {
            return self::make((int) $m[3], self::month($m[1]), (int) $m[2]);
        }

        // 15/03/2023, 15.03.23: day first, as written here.
        if (preg_match('#\b(\d{1,2})[/.](\d{1,2})[/.](\d{4}|\d{2})\b#', $value, $m) === 1) {
            $year = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];

            return self::make($year, (int) $m[2], (int) $m[1]);
        }

        // No year ("Closes Jan 04", "4 January"): the nearest such day.
        if (preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?\s+'.self::MONTH.'\b/i', $value, $m) === 1) {
            return self::nearest(self::month($m[2]), (int) $m[1], $now);
        }

        if (preg_match('/\b'.self::MONTH.'\s+(\d{1,2})(?:st|nd|rd|th)?\b/i', $value, $m) === 1) {
            return self::nearest(self::month($m[1]), (int) $m[2], $now);
        }

        return null;
    }

    /** Like parse(), but a bare date means the END of that day (a closing date). */
    public static function deadline(?string $value, ?Carbon $now = null): ?Carbon
    {
        return self::endOfDayIfDateOnly(self::parse($value, $now));
    }

    /**
     * The closing date a notice states in its own words ("Closing Date: 24 April
     * 2026", "not later than 14 April 2023", "DUE: 25 JAN 2027"), or null.
     */
    public static function deadlineIn(?string $text, ?Carbon $now = null): ?Carbon
    {
        $text = preg_replace('/[\x{00A0}\s]+/u', ' ', (string) $text) ?? '';

        if ($text === '' || preg_match_all('/\b'.self::DEADLINE_CUE.'(.{0,90})/iu', $text, $matches) < 1) {
            return null;
        }

        foreach ($matches[1] as $tail) {
            $date = self::deadline($tail, $now);

            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    /** A closing date given without a time runs to the end of that day. */
    public static function endOfDayIfDateOnly(?Carbon $date): ?Carbon
    {
        if ($date === null) {
            return null;
        }

        return $date->format('H:i:s') === '00:00:00' ? $date->copy()->endOfDay() : $date;
    }

    private static function month(string $name): int
    {
        return (int) array_search(strtolower(substr($name, 0, 3)), ['', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
    }

    private static function make(int $year, int $month, int $day): ?Carbon
    {
        if ($year < 2000 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return Carbon::create($year, $month, $day, 0, 0, 0);
    }

    /**
     * A day and month with no year: this year's, unless that is more than six
     * months back, in which case it means next year's.
     */
    private static function nearest(int $month, int $day, ?Carbon $now): ?Carbon
    {
        $now = $now ?? Carbon::now();
        $date = self::make($now->year, $month, $day);

        if ($date === null) {
            return null;
        }

        if ($date->lessThan($now->copy()->subMonths(6))) {
            return self::make($now->year + 1, $month, $day);
        }

        if ($date->greaterThan($now->copy()->addMonths(6))) {
            return self::make($now->year - 1, $month, $day);
        }

        return $date;
    }

    private static function safe(callable $parse): ?Carbon
    {
        try {
            return $parse();
        } catch (\Throwable) {
            return null;
        }
    }
}
