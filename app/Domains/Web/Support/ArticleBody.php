<?php

namespace App\Domains\Web\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Prepares a blog article's body for its page.
 *
 * The body is markup written by site editors in the admin, so it is printed as
 * it is. What this adds: an id on every main heading (h2) so the sidebar's
 * "In this article" list can link to it, a reading time, and the places where
 * the page puts an ad inside the text.
 */
final class ArticleBody
{
    /** An article shorter than this (in characters of text) gets no ad inside its text. */
    public const SPLIT_MIN_CHARS = 1500;

    /** An article with at least this much text gets two. */
    public const SPLIT_TWICE_CHARS = 5000;

    /** Words a reader gets through in a minute. */
    private const WORDS_PER_MINUTE = 200;

    /** How far from where a break should fall it may sit, as a share of the text. */
    private const REACH = 0.2;

    private const CONTAINERS = '(?:div|ul|ol|table|blockquote|section|figure|pre)';

    /**
     * @return array{
     *     parts: non-empty-list<HtmlString>,
     *     headings: list<array{id: string, text: string}>,
     *     minutes: int,
     * }
     */
    public static function read(?string $body): array
    {
        [$html, $headings] = self::withHeadingIds(trim((string) $body));

        $words = str_word_count(html_entity_decode(strip_tags($html)));

        return [
            'parts' => self::parts($html),
            'headings' => $headings,
            'minutes' => max(1, (int) round($words / self::WORDS_PER_MINUTE)),
        ];
    }

    /**
     * The body in the parts the page prints with an ad between each: one part
     * when it is short, two when it is long, three when it is very long.
     *
     * It breaks just above a heading near the place the break should fall, or
     * else between two paragraphs there. Never inside a list, a table or a
     * quote, and never between a heading and the text it introduces.
     *
     * @return non-empty-list<HtmlString>
     */
    public static function parts(string $html): array
    {
        $length = self::textLength($html);
        $wanted = $length < self::SPLIT_MIN_CHARS ? 0 : ($length >= self::SPLIT_TWICE_CHARS ? 2 : 1);

        $cuts = [];
        for ($n = 1; $n <= $wanted; $n++) {
            $cut = self::cut($html, $length, $n / ($wanted + 1), $cuts === [] ? 0 : end($cuts));

            if ($cut !== null) {
                $cuts[] = $cut;
            }
        }

        $parts = [];
        $from = 0;
        foreach ($cuts as $cut) {
            $parts[] = new HtmlString(substr($html, $from, $cut - $from));
            $from = $cut;
        }
        $parts[] = new HtmlString(substr($html, $from));

        return $parts;
    }

    /** Where to break near this share of the text, as an offset into the markup, after an earlier break. */
    private static function cut(string $html, int $length, float $target, int $after): ?int
    {
        // Above a heading first, between two paragraphs second.
        $kinds = [
            '/<h[2-4]\b/i',
            '/(?<=<\/p>)\s*(?=<p\b)/i',
        ];

        foreach ($kinds as $pattern) {
            preg_match_all($pattern, $html, $found, PREG_OFFSET_CAPTURE);

            $best = null;
            foreach ($found[0] as [, $offset]) {
                if ($offset <= $after) {
                    continue;
                }

                $before = substr($html, 0, $offset);
                $off = abs(self::textLength($before) / max(1, $length) - $target);

                if ($off > self::REACH || ! self::isTopLevel($before) || self::endsOnHeading($before)) {
                    continue;
                }
                if ($best === null || $off < $best[1]) {
                    $best = [$offset, $off];
                }
            }

            if ($best !== null) {
                return $best[0];
            }
        }

        return null;
    }

    /**
     * Give every h2 an id and list them, in page order.
     *
     * @return array{0: string, 1: list<array{id: string, text: string}>}
     */
    private static function withHeadingIds(string $html): array
    {
        $headings = [];
        $taken = [];

        $html = preg_replace_callback('/<h2\b([^>]*)>(.*?)<\/h2>/is', function (array $m) use (&$headings, &$taken): string {
            $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

            if ($text === '') {
                return $m[0];
            }

            $own = preg_match('/\bid\s*=\s*(["\'])([A-Za-z][\w:.-]*)\1/', $m[1], $id) === 1 ? $id[2] : null;
            $base = $own ?? (Str::slug(Str::limit($text, 60, '')) ?: 'section');
            $slug = $base;
            for ($n = 2; isset($taken[$slug]); $n++) {
                $slug = $base.'-'.$n;
            }
            $taken[$slug] = true;
            $headings[] = ['id' => $slug, 'text' => $text];

            return $own !== null && $slug === $own ? $m[0] : '<h2 id="'.$slug.'"'.preg_replace('/\s*\bid\s*=\s*(["\']).*?\1/', '', $m[1]).'>'.$m[2].'</h2>';
        }, $html) ?? $html;

        return [$html, $headings];
    }

    /** True when this markup stops straight after a heading, which must stay with what follows it. */
    private static function endsOnHeading(string $html): bool
    {
        return preg_match('/<\/h[1-6]\s*>\s*$/i', $html) === 1;
    }

    /** True when every list, table or wrapper opened in this markup is closed again. */
    private static function isTopLevel(string $html): bool
    {
        return preg_match_all('/<'.self::CONTAINERS.'\b/i', $html) === preg_match_all('/<\/'.self::CONTAINERS.'\s*>/i', $html);
    }

    private static function textLength(string $html): int
    {
        return mb_strlen(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))) ?? ''));
    }
}
