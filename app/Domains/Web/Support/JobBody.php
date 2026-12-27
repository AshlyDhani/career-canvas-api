<?php

namespace App\Domains\Web\Support;

use App\Support\SafeHtml;
use Illuminate\Support\HtmlString;

/**
 * Renders a job description, whatever shape it arrives in.
 *
 * Aggregated listings carry structural HTML already sanitized at ingest, so
 * those render as markup. Older rows and plain-text employer posts arrive as
 * newline-delimited text and are rebuilt into headings, paragraphs and lists.
 *
 * Links are always removed: a candidate applies through the listing's resolved
 * apply route, never by being sent back to the site it was collected from.
 */
final class JobBody
{
    private const BULLETS = ['•', '●', '▪', '◦', '‣', '·', '*', '–', '-'];

    /** A description shorter than this (in characters of text) is never broken up. */
    public const SPLIT_MIN_CHARS = 1800;

    /** A description with at least this much text is broken twice. */
    public const SPLIT_TWICE_CHARS = 5000;

    /** How far from the start a break may sit and still count as "the middle". */
    private const SPLIT_BAND = [0.3, 0.72];

    /** The same, for when nothing better is found: a heading a little off the middle. */
    private const SPLIT_BAND_WIDE = [0.2, 0.8];

    /** Two breaks are at least this far apart, as a share of the text. */
    private const SPLIT_APART = 0.25;

    /** Kinds of place a description can break at, best first. */
    private const AT_HEADING = 0;

    private const AT_PARAGRAPH = 1;

    private const AT_ITEM = 2;

    /** http(s) and bare `www.` tokens, stopping before trailing punctuation. */
    public const URL_TOKEN = '/\b(?:https?:\/\/|www\.)[^\s<>"\'`)\]]+/i';

    public static function render(?string $body): HtmlString
    {
        $body = self::unescape(trim((string) $body));

        if ($body === '') {
            return new HtmlString('');
        }

        return new HtmlString(self::isHtml($body) ? self::unlink($body) : self::fromText(self::stripUrls($body)));
    }

    /**
     * A long description in two parts, so the page can put something (an ad)
     * between them. The second part is null when the description is short or
     * has no good place to break: it then renders whole, as render() gives it.
     *
     * @return array{0: HtmlString, 1: HtmlString|null}
     */
    public static function split(?string $body, int $minChars = self::SPLIT_MIN_CHARS): array
    {
        $parts = self::parts($body, $minChars, 1);

        return [$parts[0], $parts[1] ?? null];
    }

    /**
     * A long description in the parts the page prints with an ad between each:
     * one part when it is short, two when it is long, three when it is very
     * long (SPLIT_TWICE_CHARS).
     *
     * Where it breaks, in order of preference: just above a heading near the
     * place the break should fall, between two paragraphs there, above a
     * heading a little further off, and only then between two points of a long
     * list (the list is closed and opened again, a numbered one carrying on
     * from its number). A sentence is never interrupted.
     *
     * @return non-empty-list<HtmlString>
     */
    public static function parts(?string $body, int $minChars = self::SPLIT_MIN_CHARS, int $most = 2): array
    {
        $html = (string) self::render($body);
        $length = self::textLength($html);
        $wanted = $length < $minChars ? 0 : min($most, $length >= self::SPLIT_TWICE_CHARS ? 2 : 1);

        $cuts = [];
        if ($wanted > 0) {
            $places = self::places($html, $length);

            $cuts = self::cuts($places, $wanted);

            // Two were wanted and there is no room for both: one in the middle is better than one off to a side.
            if ($wanted > 1 && count($cuts) < $wanted) {
                $cuts = self::cuts($places, 1) ?: $cuts;
            }
        }

        $parts = [];
        $from = 0;
        $open = '';
        foreach ($cuts as $cut) {
            $parts[] = new HtmlString($open.substr($html, $from, $cut['offset'] - $from).$cut['close']);
            $from = $cut['offset'] + $cut['skip'];
            $open = $cut['open'];
        }
        $parts[] = new HtmlString($open.substr($html, $from));

        return $parts;
    }

    /**
     * The places for this many breaks, in page order: one near the middle, or
     * two near the thirds, never close together.
     *
     * @param  list<array{offset: int, share: float, kind: int, close: string, open: string, skip: int}>  $places
     * @return list<array{offset: int, share: float, kind: int, close: string, open: string, skip: int}>
     */
    private static function cuts(array $places, int $breaks): array
    {
        $cuts = [];

        foreach (range(1, $breaks) as $n) {
            $target = $n / ($breaks + 1);
            [$core, $outer] = $breaks === 1
                ? [self::SPLIT_BAND, self::SPLIT_BAND_WIDE]
                : [[$target - 0.12, $target + 0.12], [$target - 0.17, $target + 0.17]];
            $after = $cuts === [] ? 0.0 : end($cuts)['share'] + self::SPLIT_APART;

            $tiers = [
                [self::AT_HEADING, $core], [self::AT_PARAGRAPH, $core], [self::AT_HEADING, $outer],
                [self::AT_ITEM, $core], [self::AT_PARAGRAPH, $outer], [self::AT_ITEM, $outer],
            ];

            foreach ($tiers as [$kind, $band]) {
                $best = null;
                foreach ($places as $place) {
                    if ($place['kind'] !== $kind || $place['share'] < $band[0] || $place['share'] > $band[1] || $place['share'] < $after) {
                        continue;
                    }
                    if ($best === null || abs($place['share'] - $target) < abs($best['share'] - $target)) {
                        $best = $place;
                    }
                }
                if ($best !== null) {
                    $cuts[] = $best;

                    break;
                }
            }
        }

        return $cuts;
    }

    /**
     * Every place this markup could be broken without interrupting a sentence,
     * with how far into the text it sits (0 to 1) and what closes the first
     * part and opens the next when the break falls inside a list or paragraph.
     *
     * @return list<array{offset: int, share: float, kind: int, close: string, open: string, skip: int}>
     */
    private static function places(string $html, int $length): array
    {
        $places = [];
        $place = function (int $offset, int $kind, string $close = '', string $open = '', int $skip = 0) use (&$places, $html, $length): void {
            $places[] = [
                'offset' => $offset,
                'share' => self::textLength(substr($html, 0, $offset)) / max(1, $length),
                'kind' => $kind,
                'close' => $close,
                'open' => $open,
                'skip' => $skip,
            ];
        };

        // Headings: real ones, and what listings use instead of them: a bold
        // one-line paragraph, a short plain line with no full stop that leads
        // into a list or a paragraph, or a bold line straight above a list.
        preg_match_all(
            '/<h[1-6]\b[^>]*>'
            .'|<p\b[^>]*>\s*<(strong|b)\b[^>]*>[^<]{2,90}<\/\1>\s*:?\s*<\/p>'
            .'|<p\b[^>]*>(?!\s*<)[^<]{2,60}(?<![.,;!?])\s*<\/p>(?=\s*<(?:ul|ol|p)\b)'
            .'|<(strong|b)\b[^>]*>[^<]{2,90}(?:<br\s*\/?>\s*)?<\/\2>(?:\s*<br\s*\/?>)*\s*(?=<(?:ul|ol)\b)/i',
            $html,
            $found,
            PREG_OFFSET_CAPTURE,
        );
        foreach ($found[0] as [, $offset]) {
            $before = substr($html, 0, $offset);

            // Not under another heading: "Requirements" stays with the
            // "Essential requirements" line that follows it.
            if (self::isTopLevel($before) && preg_match('/<\/h[1-6]\s*>\s*$/i', $before) !== 1) {
                $place($offset, self::AT_HEADING);
            }
        }

        // Between two blocks, when the next one is running text, or both are
        // lists: never between a line that introduces something (a heading,
        // "You will:") and it.
        preg_match_all(
            '/<\/(?:p|ul|ol|blockquote|table)\s*>\s*(?=<(?:p|strong|b|em)\b|[^<\s])|<\/(?:ul|ol)\s*>\s*(?=<(?:ul|ol)\b)/i',
            $html,
            $found,
            PREG_OFFSET_CAPTURE,
        );
        foreach ($found[0] as [$match, $offset]) {
            $before = substr($html, 0, $offset + strlen($match));

            if (self::isTopLevel($before) && ! self::introduces($before)) {
                $place($offset + strlen($match), self::AT_PARAGRAPH);
            }
        }

        // A blank line inside one long paragraph of line-broken prose.
        preg_match_all('/(?:<br\s*\/?>\s*){2,}(?=[^<\s])/i', $html, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[0] as [$match, $offset]) {
            $before = substr($html, 0, $offset);

            if (self::isTopLevel($before) && self::insideParagraph($before) && preg_match('/:\s*$/', $before) !== 1) {
                $place($offset, self::AT_PARAGRAPH, '</p>', '<p>', strlen($match));
            }
        }

        // The last resort in such a paragraph: a line break after a full sentence.
        preg_match_all('/(?<=[.!?])\s*<br\s*\/?>\s*(?=[^<\s])/i', $html, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[0] as [$match, $offset]) {
            $before = substr($html, 0, $offset);

            if (self::isTopLevel($before) && self::insideParagraph($before)) {
                $place($offset, self::AT_ITEM, '</p>', '<p>', strlen($match));
            }
        }

        // Between two points of a list that stands on its own (not a nested
        // one), with at least two points on either side of the break.
        preg_match_all('/<(\/?)(div|ul|ol|table|blockquote|section|article|li)\b[^>]*>/i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $stack = [];
        $lists = [];
        foreach ($tags as $tag) {
            [$text, $offset] = $tag[0];
            $closing = $tag[1][0] === '/';
            $name = strtolower($tag[2][0]);

            if ($name === 'li') {
                if (! $closing && count($stack) === 1 && isset($stack[0]['list'])) {
                    $lists[$stack[0]['list']]['items'][] = $offset;
                }
            } elseif ($closing) {
                array_pop($stack);
            } else {
                $entry = ['name' => $name];
                if ($stack === [] && ($name === 'ul' || $name === 'ol')) {
                    $entry['list'] = count($lists);
                    $lists[] = ['name' => $name, 'tag' => $text, 'items' => []];
                }
                $stack[] = $entry;
            }
        }
        foreach ($lists as $list) {
            $first = preg_match('/\bstart\s*=\s*["\']?(\d+)/i', $list['tag'], $start) === 1 ? (int) $start[1] : 1;

            foreach ($list['items'] as $done => $offset) {
                if ($done < 2 || count($list['items']) - $done < 2) {
                    continue;
                }
                $place($offset, self::AT_ITEM, '</'.$list['name'].'>', $list['name'] === 'ol' ? '<ol start="'.($first + $done).'">' : '<ul>');
            }
        }

        return $places;
    }

    /** True when this markup ends on a line that leads into what follows it: a heading, or a paragraph ending in a colon. */
    private static function introduces(string $html): bool
    {
        return preg_match(
            '/(?:<p\b[^>]*>\s*<(strong|b)\b[^>]*>[^<]{2,90}<\/\1>\s*:?\s*<\/p>'
            .'|<p\b[^>]*>(?!\s*<)[^<]{2,60}(?<![.,;!?])\s*<\/p>'
            .'|:\s*(?:<\/(?:strong|b|em)\s*>\s*)*<\/p>)\s*$/i',
            $html,
        ) === 1;
    }

    /** True when this markup stops inside a paragraph, with nothing bold or italic left open. */
    private static function insideParagraph(string $html): bool
    {
        $open = fn (string $tag) => preg_match_all('/<'.$tag.'\b/i', $html) - preg_match_all('/<\/'.$tag.'\s*>/i', $html);

        return $open('p') === 1 && $open('(?:strong|b|em|i)') === 0;
    }

    /**
     * Some feeds send their markup entity-escaped, so it is stored as text full
     * of "&lt;div&gt;" and would print as raw tags. Turn it back into markup
     * and put it through the sanitizer.
     */
    private static function unescape(string $body): string
    {
        if (preg_match_all('/&lt;\/?(?:p|div|span|ul|ol|li|h[1-6]|b|strong|em|br)\b.*?&gt;/is', $body) < 3) {
            return $body;
        }

        return SafeHtml::clean(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function textLength(string $html): int
    {
        return mb_strlen(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))) ?? ''));
    }

    /** True when every list, table or wrapper opened in this markup is closed again. */
    private static function isTopLevel(string $html): bool
    {
        $container = '(?:div|ul|ol|table|blockquote|section|article)';

        return preg_match_all('/<'.$container.'\b/i', $html) === preg_match_all('/<\/'.$container.'\s*>/i', $html);
    }

    public static function stripUrls(string $text): string
    {
        $text = preg_replace(self::URL_TOKEN, '', $text) ?? $text;
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;

        return preg_replace('/[ \t]+([,.;:])/', '$1', $text) ?? $text;
    }

    private static function isHtml(string $body): bool
    {
        return preg_match('/<(p|div|ul|ol|li|h[1-6]|br|blockquote|strong|em)\b[^>]*>/i', $body) === 1;
    }

    /** Unwrap anchors to their text and drop URL tokens from text nodes only. */
    private static function unlink(string $html): string
    {
        $html = preg_replace('/<a\b[^>]*>|<\/a\s*>/i', '', $html) ?? $html;
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $parts[$i] = self::stripUrls($part);
            }
        }

        return implode('', $parts);
    }

    private static function fromText(string $body): string
    {
        $blocks = preg_split('/\n{2,}/', trim(str_replace(["\r\n", "\r"], "\n", $body))) ?: [];
        $out = '';

        foreach ($blocks as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn ($l) => $l !== ''));
            if ($lines === []) {
                continue;
            }

            $lead = [];
            $items = [];

            foreach ($lines as $line) {
                $bullet = self::stripBullet($line);

                if ($bullet !== null) {
                    $items[] = $bullet;
                } elseif ($items !== []) {
                    $items[count($items) - 1] .= ' '.$line; // wrapped tail of the item above
                } else {
                    $lead[] = $line;
                }
            }

            if ($lead !== []) {
                $isHeading = $items === [] && count($lead) === 1 && mb_strlen($lead[0]) < 60
                    && preg_match('/[.,;:]$/', $lead[0]) !== 1;

                $out .= $isHeading
                    ? '<h3>'.e($lead[0]).'</h3>'
                    : '<p>'.implode('<br>', array_map('e', self::joinWrapped($lead))).'</p>';
            }

            if ($items !== []) {
                $out .= '<ul>'.implode('', array_map(fn ($i) => '<li>'.e($i).'</li>', $items)).'</ul>';
            }
        }

        return $out;
    }

    private static function stripBullet(string $line): ?string
    {
        foreach (self::BULLETS as $glyph) {
            if (str_starts_with($line, $glyph.' ')) {
                return trim(substr($line, strlen($glyph)));
            }
        }

        return preg_match('/^\d{1,2}[.)]\s+(.*)$/', $line, $m) === 1 ? trim($m[1]) : null;
    }

    /**
     * Rejoin hard-wrapped sentences: a line continuing in lowercase after an
     * unterminated line belongs to it.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function joinWrapped(array $lines): array
    {
        $merged = [];

        foreach ($lines as $line) {
            $last = count($merged) - 1;

            if ($last >= 0 && preg_match('/[.!?:]$/', $merged[$last]) !== 1 && preg_match('/^[a-z(]/', $line) === 1) {
                $merged[$last] .= ' '.$line;
            } else {
                $merged[] = $line;
            }
        }

        return $merged;
    }
}
