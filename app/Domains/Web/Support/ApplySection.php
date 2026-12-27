<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Support\ApplicationInstructions;

/**
 * Takes the "How to apply" section out of a rendered job description.
 *
 * A listing's description usually ends with the employer's own "How to Apply"
 * block. The job page prints that block in its apply box, so left in the
 * description it would be on the page twice. This cuts the description at the
 * heading: what comes before stays the description, what comes after is the
 * section, with its paragraphs, line breaks and lists as the employer set them.
 *
 * The heading is found the way ApplicationInstructions finds it at ingest (a
 * whole short line that says "How to apply", "To apply", "Application
 * procedure" and so on), so the section is the same text the instructions were
 * lifted from.
 */
final class ApplySection
{
    /** Tags that end a line of text. */
    private const BLOCKS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'table', 'tr', 'td', 'th'];

    /** A cut may fall inside these: they are closed before it and opened again after it. */
    private const SPLITTABLE = ['p', 'div', 'strong', 'b', 'em', 'i', 'u', 'span'];

    private const VOID = ['br', 'hr', 'img', 'wbr'];

    /** Spaces, no-break spaces and the invisible marks some sources leave behind. */
    private const BLANK = '(?:\s|&nbsp;|&#160;|\x{00A0}|\x{200B}|\x{FEFF})';

    /**
     * A heading under the apply heading that still belongs to applying
     * ("Closing date", "Documents to attach"). Any other heading starts a new
     * part of the description.
     */
    private const APPLY_WORDS = '/appl|closing|deadline|due date|submi|note|contact|e-?mail|address|subject|document|attach|send|deliver|enquir|interview|shortlist|disclaimer/i';

    /**
     * What a source's own buttons leave in the text once their links are gone.
     */
    private const LEFTOVERS = [
        '/\bApply now\s+Refer\s+Share\s*:?/iu',
        '/(?<=>)\s*(?:please\s+)?click(?:\s+here)?\s+to\s+apply(?:\s*\/\s*view more information)?\s*\.?\s*(?=<)/iu',
    ];

    /** How a source prints an email address it hides from robots. */
    private const HIDDEN_EMAIL = '/\[email(?:\s|&nbsp;|&#160;|\x{00A0})protected\]/iu';

    /**
     * The description without its apply section, and the section (null when
     * the description has none, or the heading has nothing under it).
     *
     * The section stops at the next heading that is about something else
     * ("Requirements", "Benefits"): that heading and what follows it go back
     * to the end of the description.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function split(string $html): array
    {
        $cut = self::locate($html);

        if ($cut === null) {
            return [$html, null];
        }

        $body = substr($html, 0, $cut['start']).$cut['close'];
        $section = $cut['open'].substr($html, $cut['end']);

        // Sources repeat the heading: their own "How to Apply" over the employer's "HOW TO APPLY".
        while (($again = self::locate($section)) !== null && $again['first']) {
            $section = $again['open'].substr($section, $again['end']);
        }

        $rest = self::nextPart($section);
        if ($rest !== null) {
            $body .= substr($section, $rest);
            $section = substr($section, 0, $rest);

            // What went back may end on a second apply heading with nothing under it.
            $last = self::locate($body);
            if ($last !== null && self::text(substr($body, $last['end'])) === '') {
                $body = substr($body, 0, $last['start']).$last['close'];
            }
        }

        foreach (self::LEFTOVERS as $leftover) {
            $section = preg_replace($leftover, '', $section) ?? $section;
        }

        $section = self::tidy($section);

        return [self::tidy($body), $section === '' ? null : $section];
    }

    /**
     * Instructions typed as plain text (by an admin, say) as markup: a blank
     * line starts a paragraph, a line break stays a line break, and lines that
     * start with a bullet or a number become a list.
     */
    public static function fromText(string $text): string
    {
        $out = '';

        foreach (preg_split('/\n\s*\n/', trim(str_replace(["\r\n", "\r"], "\n", $text))) ?: [] as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn (string $line) => $line !== ''));
            $prose = [];
            $items = [];

            foreach ($lines as $line) {
                if (preg_match('/^(?:[•●▪◦‣·*–-]|\d{1,2}[.)])\s+(.+)$/u', $line, $item) === 1) {
                    $items[] = $item[1];
                } elseif ($items !== []) {
                    $items[count($items) - 1] .= ' '.$line;
                } else {
                    $prose[] = $line;
                }
            }

            if ($prose !== []) {
                $out .= '<p>'.implode('<br>', array_map('e', $prose)).'</p>';
            }
            if ($items !== []) {
                $out .= '<ul>'.implode('', array_map(fn (string $item) => '<li>'.e($item).'</li>', $items)).'</ul>';
            }
        }

        return $out;
    }

    /** Markup as the lines of text a reader sees. */
    public static function text(?string $html): string
    {
        $text = preg_replace('~<br\s*/?>|</(?:p|div|li|h[1-6]|tr)>~i', "\n", (string) $html) ?? '';
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_filter(array_map(fn (string $line) => trim(preg_replace('/'.self::BLANK.'+/u', ' ', $line) ?? $line), explode("\n", $text)), fn (string $line) => $line !== '');

        return implode("\n", $lines);
    }

    /** True when the text prints an email address the source hid from robots ("[email protected]"). */
    public static function hidesEmail(string $html): bool
    {
        return preg_match(self::HIDDEN_EMAIL, $html) === 1;
    }

    /** The same markup with each hidden address replaced by these words. */
    public static function nameHiddenEmail(string $html, string $words): string
    {
        return preg_replace(self::HIDDEN_EMAIL, $words, $html) ?? $html;
    }

    /**
     * Where the first apply heading sits: the line it is on (start to end),
     * what must be closed before the cut and opened after it, and whether it
     * is the first line of text.
     *
     * @return array{start: int, end: int, close: string, open: string, first: bool}|null
     */
    private static function locate(string $html): ?array
    {
        $tokens = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE) ?: [];

        // Open tags, as [name, tag].
        $stack = [];
        $lineStart = 0;
        $lineStack = [];
        $text = '';
        $first = true;

        // The line read so far ends here. Gives the cut when it is an apply heading.
        $ends = function (int $end) use (&$stack, &$lineStart, &$lineStack, &$text, &$first): ?array {
            $line = trim(preg_replace('/'.self::BLANK.'+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            $start = $lineStart;
            $before = $lineStack;
            $text = '';
            $lineStart = $end;
            $lineStack = $stack;

            if ($line === '') {
                return null;
            }

            if (ApplicationInstructions::isHeading($line) && self::splittable($before) && self::splittable($stack)) {
                return [
                    'start' => $start,
                    'end' => $end,
                    'close' => implode('', array_map(fn (array $tag) => '</'.$tag[0].'>', array_reverse($before))),
                    'open' => implode('', array_column($stack, 1)),
                    'first' => $first,
                ];
            }

            $first = false;

            return null;
        };

        foreach ($tokens as $i => [$token, $offset]) {
            if ($i % 2 === 0) {
                $text .= $token;

                continue;
            }

            if (preg_match('/^<(\/?)([a-z][a-z0-9]*)\b/i', $token, $tag) !== 1) {
                continue;
            }

            $name = strtolower($tag[2]);
            $closing = $tag[1] === '/';
            $block = in_array($name, self::BLOCKS, true);

            if ($name === 'br') {
                if (($cut = $ends($offset + strlen($token))) !== null) {
                    return $cut;
                }
            } elseif ($closing) {
                for ($at = count($stack) - 1; $at >= 0; $at--) {
                    if ($stack[$at][0] === $name) {
                        $stack = array_slice($stack, 0, $at);

                        break;
                    }
                }
                if ($block && ($cut = $ends($offset + strlen($token))) !== null) {
                    return $cut;
                }
            } else {
                // A block that opens ends the line before it, and the next line starts at its tag.
                if ($block && ($cut = $ends($offset)) !== null) {
                    return $cut;
                }
                if (! in_array($name, self::VOID, true) && ! str_ends_with($token, '/>')) {
                    $stack[] = [$name, $token];
                }
            }
        }

        return $ends(strlen($html));
    }

    /**
     * Where, in an apply section, the description picks up again: the first
     * heading (a real one, or a bold line on its own) that is not about
     * applying and has something above it. Null when the section runs to the end.
     */
    private static function nextPart(string $section): ?int
    {
        preg_match_all(
            '/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]\s*>|<p\b[^>]*>\s*<(strong|b)\b[^>]*>([^<]{2,60})<\/\2>\s*:?\s*<\/p>/is',
            $section,
            $found,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        foreach ($found as $match) {
            $offset = $match[0][1];
            $before = substr($section, 0, $offset);
            $title = trim(html_entity_decode(strip_tags($match[3][0] ?? $match[1][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $container = '(?:ul|ol|table|blockquote)';

            if ($title === ''
                || self::text($before) === ''
                || preg_match('/[\d@]|[.!?]$/', $title) === 1
                || preg_match(self::APPLY_WORDS, $title) === 1
                || preg_match_all('/<'.$container.'\b/i', $before) !== preg_match_all('/<\/'.$container.'\s*>/i', $before)) {
                continue;
            }

            return $offset;
        }

        return null;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $stack
     */
    private static function splittable(array $stack): bool
    {
        foreach ($stack as [$name]) {
            if (! in_array($name, self::SPLITTABLE, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Drops what a cut leaves behind: empty paragraphs and list points, line
     * breaks at the edge of a paragraph, and a heading with nothing under it.
     */
    private static function tidy(string $html): string
    {
        $blank = self::BLANK;
        $html = preg_replace('/\x{FEFF}|\x{200B}/u', '', $html) ?? $html;

        do {
            $before = $html;
            $html = preg_replace('/(<(?:p|div|li)\b[^>]*>)(?:'.$blank.'|<br\s*\/?>)+/iu', '$1', $html) ?? $html;
            $html = preg_replace('/(?:'.$blank.'|<br\s*\/?>)+(<\/(?:p|div|li)\s*>)/iu', '$1', $html) ?? $html;
            $html = preg_replace('/<(p|div|li|ul|ol|strong|b|em|i|u|span|h[1-6])\b[^>]*>\s*<\/\1\s*>/i', '', $html) ?? $html;
            $html = preg_replace('/(?:'.$blank.'|<br\s*\/?>)+$/iu', '', $html) ?? $html;
            $html = preg_replace('/<h[1-6]\b[^>]*>[^<]*<\/h[1-6]\s*>$/i', '', $html) ?? $html;
        } while ($html !== $before);

        return trim($html);
    }
}
