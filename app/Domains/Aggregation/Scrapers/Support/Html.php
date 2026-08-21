<?php

namespace App\Domains\Aggregation\Scrapers\Support;

use App\Support\SafeHtml;
use DOMDocument;
use DOMNode;
use DOMXPath;

/**
 * A thin, defensive wrapper around PHP's core DOM extension for scraping HTML
 * job pages. Uses DOMDocument/DOMXPath (bundled with PHP — no headless browser,
 * no new composer dependency, consistent with the SimpleXML choice in
 * RssSourceScraper) so it runs on the plain VPS/Windows setup.
 *
 * All queries are XPath. Malformed real-world markup is expected, so parsing
 * errors are swallowed (libxml internal errors) rather than thrown.
 */
final class Html
{
    private DOMXPath $xpath;

    public function __construct(string $body)
    {
        $doc = new DOMDocument;

        $previous = libxml_use_internal_errors(true);
        // Force UTF-8: without the meta hint DOMDocument assumes ISO-8859-1 and
        // mangles accented characters common in job titles/company names.
        $doc->loadHTML(
            '<?xml encoding="utf-8"?>'.$body,
            LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->xpath = new DOMXPath($doc);
    }

    /**
     * First trimmed text content matching any of the given XPath expressions,
     * or null. Accepts several selectors so callers can list fallbacks.
     */
    public function text(string ...$xpaths): ?string
    {
        foreach ($xpaths as $query) {
            $node = $this->first($query);

            if ($node !== null) {
                $text = trim(preg_replace('/\s+/u', ' ', (string) $node->textContent) ?? '');

                if ($text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    /**
     * Cleaned text of the FIRST node matching any expression — block-level tags
     * become newlines so paragraphs/list items don't run together.
     */
    public function richText(string ...$xpaths): ?string
    {
        foreach ($xpaths as $query) {
            $node = $this->first($query);

            if ($node !== null) {
                $text = $this->cleanBlockText($node);

                if ($text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    /**
     * Cleaned text of the LONGEST node matching ANY expression. Job pages routinely
     * carry several nodes that share a "description"-ish class (related-jobs
     * sidebars, teaser cards), and some sources emit a truncated JSON-LD summary;
     * taking the richest candidate reliably lands on the full posting body rather
     * than a teaser. Ties and empties are ignored.
     */
    public function richestText(string ...$xpaths): ?string
    {
        $best = null;
        $bestLen = 0;

        foreach ($xpaths as $query) {
            foreach ($this->all($query) as $node) {
                $text = $this->cleanBlockText($node);
                $len = mb_strlen($text);

                if ($len > $bestLen) {
                    $best = $text;
                    $bestLen = $len;
                }
            }
        }

        return $best;
    }

    /**
     * Sanitized structural HTML of the LONGEST node matching any expression.
     *
     * The text-only sibling below is what a description USED to be stored as,
     * and it cost us every heading, paragraph break and bullet the source page
     * had. Callers that render the body should prefer this; `SafeHtml` decides
     * what markup is safe to keep. Length is compared on visible text so a
     * tag-heavy wrapper cannot outrank a longer, plainer body.
     */
    public function richestHtml(string ...$xpaths): ?string
    {
        $best = null;
        $bestLen = 0;

        foreach ($xpaths as $query) {
            foreach ($this->all($query) as $node) {
                $html = SafeHtml::fromNode($node);
                $len = mb_strlen(SafeHtml::toText($html));

                if ($len > $bestLen) {
                    $best = $html;
                    $bestLen = $len;
                }
            }
        }

        return $best;
    }

    /** Strip a node to normalized plain text, block tags → newlines. */
    private function cleanBlockText(DOMNode $node): string
    {
        $html = $this->innerHtml($node);
        // Drop <script>/<style> WITH their contents first — strip_tags removes
        // only the tags, leaving inline ad/analytics code (e.g. adsbygoogle) as text.
        $html = preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(/p|/li|/h[1-6]|br\s*/?|/div)\s*>#i', "$0\n", $html) ?? $html;
        $text = strip_tags($html);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;   // collapse runs of spaces/tabs
        $text = preg_replace('/ *\n */', "\n", $text) ?? $text;   // trim spaces around newlines
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text; // cap blank runs at one
        $text = trim($text);

        return $text !== '' ? html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    }

    /**
     * The `content` attribute of the first matching `<meta>` — for Open Graph /
     * article metadata (e.g. `//meta[@property="og:description"]`).
     */
    public function attr(string $xpath, string $attribute): ?string
    {
        $node = $this->first($xpath);

        if ($node instanceof \DOMElement && $node->hasAttribute($attribute)) {
            $value = trim($node->getAttribute($attribute));

            return $value !== '' ? $value : null;
        }

        return null;
    }

    /**
     * Absolute-ish href values for every anchor matching the expression, in
     * document order, de-duplicated. Relative hrefs are resolved against $base.
     *
     * @return array<int, string>
     */
    public function links(string $xpath, ?string $base = null): array
    {
        $links = [];

        foreach ($this->all($xpath) as $node) {
            if (! $node instanceof \DOMElement || ! $node->hasAttribute('href')) {
                continue;
            }

            $href = trim($node->getAttribute('href'));

            if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'javascript:')) {
                continue;
            }

            $links[$this->resolve($href, $base)] = true;
        }

        return array_keys($links);
    }

    /** Raw text of every `<script type="application/ld+json">` block. */
    public function jsonLdBlocks(): array
    {
        $blocks = [];

        foreach ($this->all('//script[@type="application/ld+json"]') as $node) {
            $raw = trim((string) $node->textContent);

            if ($raw !== '') {
                $blocks[] = $raw;
            }
        }

        return $blocks;
    }

    private function first(string $xpath): ?DOMNode
    {
        $nodes = $this->all($xpath);

        return $nodes[0] ?? null;
    }

    /** @return array<int, DOMNode> */
    private function all(string $xpath): array
    {
        $result = @$this->xpath->query($xpath);

        if ($result === false) {
            return [];
        }

        return iterator_to_array($result);
    }

    private function innerHtml(DOMNode $node): string
    {
        $html = '';

        foreach ($node->childNodes as $child) {
            $html .= $node->ownerDocument?->saveHTML($child) ?? '';
        }

        return $html;
    }

    /** Resolve a possibly-relative href against a base URL. */
    private function resolve(string $href, ?string $base): string
    {
        if ($base === null || preg_match('#^https?://#i', $href)) {
            return $href;
        }

        $parts = parse_url($base);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return $href;
        }

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($href, '//')) {
            return $parts['scheme'].':'.$href;
        }

        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }

        $path = isset($parts['path']) ? rtrim(dirname($parts['path'].'x'), '/') : '';

        return $origin.$path.'/'.$href;
    }
}
