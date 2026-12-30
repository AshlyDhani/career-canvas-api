<?php

namespace App\Support;

use DOMDocument;
use DOMNode;
use DOMText;

/**
 * Rebuilds untrusted HTML as a small, safe subset.
 *
 * Job descriptions are worth keeping as markup: the source pages carry real
 * headings, paragraphs and line breaks, and flattening them to plain text is
 * what turned our listings into a wall of prose. But the same markup also
 * carries ad units, tracking scripts, inline styles and arbitrary attributes,
 * and the frontend renders the result with `dangerouslySetInnerHTML` - so this
 * never passes source markup through. It walks the DOM and EMITS a fresh
 * fragment containing only allow-listed tags, with every attribute dropped
 * except a scheme-checked `href`. Anything unrecognised is unwrapped (children
 * kept) or dropped outright.
 *
 * Deliberately shared rather than domain-owned: a job body reaches the database
 * from two directions - scraped by Aggregation and typed by an employer - and
 * both must land on the same stored contract, or the safe one lulls us into
 * rendering the unsafe one.
 */
final class SafeHtml
{
    /** Tags kept, mapped to the tag we emit. */
    private const ALLOWED = [
        'p' => 'p', 'br' => 'br', 'ul' => 'ul', 'ol' => 'ol', 'li' => 'li',
        'strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em',
        'blockquote' => 'blockquote', 'a' => 'a',
        // Every heading level collapses to h3: inside a job body these are
        // section labels, and the page already owns h1/h2.
        'h1' => 'h3', 'h2' => 'h3', 'h3' => 'h3', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3',
    ];

    /** Dropped WITH their subtree - ads, scripts, chrome, media. */
    private const DROPPED = [
        'script', 'style', 'noscript', 'ins', 'iframe', 'object', 'embed', 'svg',
        'canvas', 'form', 'input', 'button', 'select', 'textarea', 'nav', 'aside',
        'header', 'footer', 'figure', 'img', 'video', 'audio', 'template',
    ];

    /** Bullet glyphs that start a list item in `<br>`-separated prose. */
    private const BULLETS = ['•', '●', '▪', '◦', '‣', '·', '*', '-', '–', '—'];

    /**
     * Sanitize an untrusted HTML string.
     *
     * The string entry point, for input that did not come from a scrape: parses
     * the fragment and runs it through the same allow-list rebuild.
     */
    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument;

        $previous = libxml_use_internal_errors(true);
        // Force UTF-8: without the hint DOMDocument assumes ISO-8859-1 and
        // mangles accented characters.
        $doc->loadHTML(
            '<?xml encoding="utf-8"?><body>'.$html.'</body>',
            LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);

        return $body !== null ? self::fromNode($body) : '';
    }

    /** Sanitize one node's children into structural HTML. */
    public static function fromNode(DOMNode $node): string
    {
        return self::tidy(self::bulletsToLists(self::children($node)));
    }

    /** Plain text of a fragment, for length comparisons and boilerplate matching. */
    public static function toText(string $html): string
    {
        $text = preg_replace('#<(br|/p|/li|/h3|/blockquote)\s*/?>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */', "\n", $text) ?? $text;

        return trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? $text);
    }

    /**
     * A title, name or place as one line of plain text. Sources send these
     * escaped, some of them twice: "Baker&#039;s Inn", "Fitter &amp;amp; Plumber".
     */
    public static function line(?string $text): string
    {
        $text = (string) $text;

        for ($i = 0; $i < 3 && str_contains($text, '&'); $i++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if ($decoded === $text) {
                break;
            }

            $text = $decoded;
        }

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
    }

    private static function children(DOMNode $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            $out .= self::node($child);
        }

        return $out;
    }

    private static function node(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            // Text content, not an attribute: escaping the markup characters is
            // enough, and ENT_QUOTES would turn every apostrophe into &apos;.
            return htmlspecialchars((string) $node->textContent, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
        }

        if (! $node instanceof \DOMElement) {
            return ''; // comments, processing instructions, doctype
        }

        $name = strtolower($node->nodeName);

        if (in_array($name, self::DROPPED, true)) {
            return '';
        }

        $tag = self::ALLOWED[$name] ?? null;

        // Unknown wrapper (div, section, span, table...): keep content, lose the box.
        if ($tag === null) {
            return self::children($node);
        }

        if ($tag === 'br') {
            return '<br>';
        }

        if ($tag === 'a') {
            $href = self::safeHref($node->getAttribute('href'));

            // A link we cannot vouch for still has readable text worth keeping.
            return $href === null
                ? self::children($node)
                : '<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'" target="_blank" rel="nofollow noreferrer">'.self::children($node).'</a>';
        }

        return "<{$tag}>".self::children($node)."</{$tag}>";
    }

    /** Only absolute web/mail links survive - no javascript:, data:, or relative paths. */
    private static function safeHref(string $href): ?string
    {
        $href = trim($href);

        return preg_match('#^(https?://|mailto:)#i', $href) === 1 ? $href : null;
    }

    /**
     * Promote `<br>`-separated bullet runs into real lists.
     *
     * Sources routinely paste a bulleted block as one `<p>` full of `<br>`s with
     * literal bullet glyphs, hard-wrapped mid-sentence. Splitting on `<br>`,
     * starting a new `<li>` at each glyph and folding unmarked continuation lines
     * into the item above reconstructs the list the author meant.
     */
    private static function bulletsToLists(string $html): string
    {
        return (string) preg_replace_callback('#<p>(.*?)</p>#is', function (array $m): string {
            $lines = preg_split('#<br\s*/?>#i', $m[1]) ?: [];

            if (! self::anyBulleted($lines)) {
                return $m[0]; // nothing bulleted here - leave the paragraph alone
            }

            $blocks = [];
            $lead = [];   // non-bullet lines before the first bullet
            $items = [];  // the list being accumulated

            foreach ($lines as $line) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                $stripped = self::stripBullet($line);

                if ($stripped !== null) {
                    $items[] = $stripped;
                } elseif ($items !== []) {
                    $items[count($items) - 1] .= ' '.$line; // hard-wrapped tail
                } else {
                    $lead[] = $line;
                }
            }

            if ($lead !== []) {
                $blocks[] = '<p>'.implode('<br>', $lead).'</p>';
            }

            if ($items !== []) {
                $blocks[] = '<ul><li>'.implode('</li><li>', $items).'</li></ul>';
            }

            return implode('', $blocks);
        }, $html);
    }

    /** @param  array<int, string>  $lines */
    private static function anyBulleted(array $lines): bool
    {
        foreach ($lines as $line) {
            if (self::stripBullet(trim($line)) !== null) {
                return true;
            }
        }

        return false;
    }

    /** The line without its leading bullet glyph, or null when it has none. */
    private static function stripBullet(string $line): ?string
    {
        foreach (self::BULLETS as $glyph) {
            if (str_starts_with($line, $glyph.' ') || str_starts_with($line, $glyph.'&nbsp;')) {
                return trim(mb_substr($line, mb_strlen($glyph)));
            }
        }

        return null;
    }

    /** Drop empty blocks and collapse the whitespace the DOM walk leaves behind. */
    private static function tidy(string $html): string
    {
        $html = preg_replace('/\s+/u', ' ', $html) ?? $html;
        $html = preg_replace('#(<br>\s*)+(?=</(p|li|h3)>)#i', '', $html) ?? $html;
        $html = preg_replace('#<(p|li|h3|ul|ol|blockquote|strong|em)>\s*(<br>\s*)*</\1>#i', '', $html) ?? $html;
        $html = preg_replace('#>\s+<#', '><', $html) ?? $html;

        return trim($html);
    }
}
