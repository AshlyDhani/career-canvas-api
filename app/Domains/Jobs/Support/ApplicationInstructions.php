<?php

namespace App\Domains\Jobs\Support;

/**
 * Pulls the "How to Apply" section out of a listing description.
 *
 * Aggregated Zimbabwean listings almost always end with a block naming the
 * address to email, the closing date and any subject-line rule - information
 * the candidate needs but that is buried at the bottom of the description and
 * lost entirely when "Apply Now" just links back to the source site. Extraction
 * runs once at ingest (and via `jobs:backfill-apply-instructions`) so the render
 * path stays free of parsing.
 *
 * Descriptions arrive as plain text with newlines from the current scrapers and
 * as HTML from employer posts, so both are normalised to text first.
 */
final class ApplicationInstructions
{
    /**
     * Headings that introduce the block. Matched only against a *whole* short
     * line, so body copy like "Applications should be sent to…" is treated as
     * content rather than mistaken for a heading.
     */
    private const HEADINGS = [
        'how to apply',
        'how do i apply',
        'to apply',
        'application process',
        'application procedure',
        'application method',
        'method of application',
        'applying',
    ];

    /** Longest a line may be to still count as a heading rather than prose. */
    private const HEADING_MAX_LENGTH = 60;

    /**
     * A remainder that is only "Click to Apply" (or similar) carries no
     * information - the listing is really just an external link, so it must
     * fall through to ApplyMethod::External rather than open an empty dialog.
     */
    private const CLICK_THROUGH = '/^(?:please\s+)?(?:click|tap|follow|visit)\b[^.\r\n]{0,80}$/i';

    /** Prose this long stands on its own even without contact details. */
    private const SUBSTANTIVE_LENGTH = 60;

    /** Instructions are a summary, not a second description. */
    private const MAX_LENGTH = 2000;

    /**
     * The instruction block, or null when the description carries none.
     */
    public static function extract(?string $description): ?string
    {
        $lines = self::toLines($description);

        if ($lines === []) {
            return null;
        }

        $start = self::findHeading($lines);

        if ($start === null) {
            return null;
        }

        // Skip the heading plus any repeats - sources commonly emit
        // "How to Apply / How to Apply" or "How to Apply / Application Process".
        $body = array_slice($lines, $start + 1);
        while ($body !== [] && self::isHeading($body[0])) {
            array_shift($body);
        }

        $instructions = trim(implode("\n", $body));

        // isActionable is the only gate: a bare "Email: hr@x.co.zw" is short but
        // perfectly usable, while three lines of "Click to Apply" are not.
        if (! self::isActionable($instructions)) {
            return null;
        }

        return mb_strimwidth($instructions, 0, self::MAX_LENGTH, '…');
    }

    /**
     * Normalise a description to a list of non-empty trimmed lines. Block-level
     * HTML becomes line breaks so an employer's rich text splits the same way
     * the scrapers' plain text does.
     *
     * @return array<int, string>
     */
    private static function toLines(?string $description): array
    {
        $text = (string) $description;

        if ($text === '') {
            return [];
        }

        if ($text !== strip_tags($text)) {
            $text = preg_replace('~<br\s*/?>|</(?:p|div|li|h[1-6]|tr)>~i', "\n", $text) ?? $text;
            $text = strip_tags($text);
        }

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = preg_split('/\R/u', $text) ?: [];
        $lines = array_map(static fn (string $line) => trim($line), $lines);

        return array_values(array_filter($lines, static fn (string $line) => $line !== ''));
    }

    /**
     * Index of the first heading line, or null if the description has none.
     *
     * @param  array<int, string>  $lines
     */
    private static function findHeading(array $lines): ?int
    {
        foreach ($lines as $index => $line) {
            if (self::isHeading($line)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Whether the block actually tells the candidate something - an address to
     * write to, a link, a number to call, or enough prose to be worth reading.
     */
    private static function isActionable(string $text): bool
    {
        if (preg_match(self::CLICK_THROUGH, $text) === 1) {
            return false;
        }

        return preg_match('/[\w.+-]+@[\w-]+\.[\w.-]+/', $text) === 1  // an email address
            || preg_match('~https?://|www\.~i', $text) === 1          // a link
            || preg_match('/\+?\d[\d\s().-]{7,}\d/', $text) === 1     // a phone number
            || mb_strlen($text) >= self::SUBSTANTIVE_LENGTH;
    }

    private static function isHeading(string $line): bool
    {
        if (mb_strlen($line) > self::HEADING_MAX_LENGTH) {
            return false;
        }

        // Strip decoration: markdown bullets/emphasis, leading/trailing colons,
        // dashes and equals rules that sources wrap headings in.
        $normalized = trim(mb_strtolower($line), " \t\n\r\0\x0B*#_-–—=:.>•");
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        return in_array($normalized, self::HEADINGS, true);
    }
}
