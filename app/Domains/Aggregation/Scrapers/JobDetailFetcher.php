<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Scrapers\Support\Html;
use App\Domains\Aggregation\Scrapers\Support\JobPostingSchema;
use App\Support\SafeHtml;
use App\Domains\Aggregation\Support\NormalizedListing;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Opens a single job's posting URL and reads the ACTUAL job data off the page —
 * full description, salary, deadline, employment type, company and location —
 * rather than settling for the RSS feed's snippet. This is the "open the job and
 * take the real data" step both scrapers share.
 *
 * Extraction order, most-reliable first:
 *   1. schema.org JobPosting JSON-LD (see JobPostingSchema) — structured, exact.
 *   2. Per-source XPath selectors from `sources.config.detail_selectors`.
 *   3. Open Graph / meta + a content-body heuristic (WordPress `.entry-content`
 *      and friends) so a source with neither JSON-LD nor selectors still yields
 *      a full-text description.
 *
 * Resilient by design: a single unreachable or unparseable job page must never
 * fail the whole source run, so fetch() catches per-URL errors and returns the
 * un-enriched listing unchanged.
 */
class JobDetailFetcher
{
    /**
     * Specific job-body containers on common CMS/job-board themes, tried before
     * the broad article/main fallback. The richest (longest) match wins, so a
     * page carrying several description-classed nodes (related-job teasers, a
     * truncated JSON-LD summary) still resolves to the full posting body.
     */
    private const DESCRIPTION_XPATHS = [
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' single-page-section ')]",
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' job-description ')]",
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' job_description ')]",
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' job-listing-description ')]",
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' single-job-content ')]",
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' entry-content ')]",
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' content-right-offset ')]",
    ];

    /** Broad containers, used only if the specific ones above find nothing. */
    private const DESCRIPTION_FALLBACK_XPATHS = ['//article', '//main'];

    /**
     * Return a copy of $listing enriched with data read from its posting page.
     * Returns the listing unchanged when it has no URL, when detail fetching is
     * disabled for the source, or when the page can't be fetched/parsed.
     */
    public function enrich(Source $source, NormalizedListing $listing): NormalizedListing
    {
        $config = (array) $source->config;

        if (($config['fetch_detail'] ?? true) === false || empty($listing->url)) {
            return $listing;
        }

        try {
            $detail = $this->extract($listing->url, $config);
        } catch (\Throwable $e) {
            Log::warning('Aggregation: job detail fetch failed', [
                'source' => $source->slug,
                'url' => $listing->url,
                'error' => $e->getMessage(),
            ]);

            return $listing;
        }

        return $detail === [] ? $listing : $listing->mergeDetail($detail);
    }

    /**
     * Fetch and parse one job page into a flat detail array.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function extract(string $url, array $config = []): array
    {
        $body = Http::withHeaders(['User-Agent' => RssSourceScraper::USER_AGENT])
            ->timeout(20)
            ->retry(2, 500)
            ->get($url)
            ->throw()
            ->body();

        $detail = $this->parse($body, $config);

        foreach (['logoUrl', 'flyerUrl'] as $key) {
            if (isset($detail[$key])) {
                $abs = self::absoluteImageUrl($detail[$key], $url);

                if ($abs === null) {
                    unset($detail[$key]);
                } else {
                    $detail[$key] = $abs;
                }
            }
        }

        return $detail;
    }

    /**
     * Resolve an <img src> to an absolute http(s) URL, or null when it is not one
     * worth storing (data: URIs, site placeholders under /static/, over-long URLs).
     */
    public static function absoluteImageUrl(string $src, string $pageUrl): ?string
    {
        $src = trim($src);

        if ($src === '' || str_starts_with($src, 'data:') || strlen($src) > 1000) {
            return null;
        }

        if (str_starts_with($src, '//')) {
            $src = 'https:'.$src;
        } elseif (! preg_match('#^https?://#i', $src)) {
            $parts = parse_url($pageUrl);

            if (empty($parts['scheme']) || empty($parts['host'])) {
                return null;
            }

            $src = $parts['scheme'].'://'.$parts['host'].(str_starts_with($src, '/') ? '' : '/').$src;
        }

        if (! preg_match('#^https?://#i', $src) || str_contains($src, '/static/') || str_contains($src, 'placeholder')) {
            return null;
        }

        return $src;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function parse(string $body, array $config = []): array
    {
        $html = new Html($body);

        // 1. Structured JSON-LD provides most fields exactly.
        $detail = JobPostingSchema::fromBlocks($html->jsonLdBlocks()) ?? [];

        /** @var array<string, string> $selectors */
        $selectors = (array) ($config['detail_selectors'] ?? []);

        // 2. Per-source selectors fill any NON-description field JSON-LD omitted.
        foreach ($selectors as $field => $xpath) {
            if ($field !== 'description' && empty($detail[$field])) {
                // Image fields read the <img src>, everything else the node text.
                $value = in_array($field, ['logoUrl', 'flyerUrl'], true)
                    ? $html->attr($xpath, 'src')
                    : $html->text($xpath);

                if ($value !== null) {
                    $detail[$field] = $value;
                }
            }
        }

        // Boards label categories "Accounting & Finance Jobs"; the trailing noun
        // would otherwise create a duplicate category per board.
        if (! empty($detail['category'])) {
            $detail['category'] = trim(preg_replace('/\s+jobs?$/i', '', $detail['category']) ?? $detail['category']);
        }

        // 3. Description: take the RICHEST source, not the first. Many sites (e.g.
        //    VacancyMail) put only a short teaser in JSON-LD while the full body
        //    lives in the page markup — so a longer HTML body must beat a
        //    truncated JSON-LD summary. Broad article/main and meta are last-resort.
        $detail['description'] = $this->richestDescription($html, $detail['description'] ?? null, $selectors);

        // 4. Title fallback when JSON-LD lacked one.
        if (empty($detail['title'])) {
            $detail['title'] = $html->attr('//meta[@property="og:title"]', 'content')
                ?? $html->text('//h1');
        }

        return array_filter($detail, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Pick the fullest available job description, AS HTML.
     *
     * Preference is by visible-text length across: the per-source selector, the
     * specific body containers, the JSON-LD description, then (only if those are
     * empty) broad containers / meta tags. Keeping markup is deliberate — the
     * source pages carry the headings, paragraphs and bullets that make a
     * posting readable, and stripping them is what produced our wall-of-text
     * listings. `SafeHtml` decides what markup survives; JSON-LD and meta values
     * are plain text, so they are escaped and paragraphed before use.
     *
     * @param  array<string, string>  $selectors
     */
    private function richestDescription(Html $html, ?string $jsonLd, array $selectors): ?string
    {
        $candidates = [];

        if (! empty($selectors['description'])) {
            $candidates[] = $html->richestHtml($selectors['description']);
        }

        $candidates[] = $html->richestHtml(...self::DESCRIPTION_XPATHS);
        $candidates[] = $jsonLd !== null ? self::textToHtml($jsonLd) : null;

        $best = null;
        $bestLen = 0;

        foreach ($candidates as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }

            $len = mb_strlen(SafeHtml::toText($candidate));

            if ($len > $bestLen) {
                $best = $candidate;
                $bestLen = $len;
            }
        }

        // Nothing specific matched — fall back to broad containers, then meta.
        if ($best === null) {
            $meta = $html->attr('//meta[@property="og:description"]', 'content')
                ?? $html->attr('//meta[@name="description"]', 'content');

            $best = $html->richestHtml(...self::DESCRIPTION_FALLBACK_XPATHS)
                ?? ($meta !== null ? self::textToHtml($meta) : null);
        }

        return $this->trimBoilerplate($best);
    }

    /**
     * Wrap a plain-text description (JSON-LD, meta) in the same block markup the
     * scraped bodies use, so a source without a usable HTML body still renders
     * with paragraphs instead of one run-on line. Blank lines separate
     * paragraphs; single newlines are the source hard-wrapping and become `<br>`.
     */
    public static function textToHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));

        if ($text === '') {
            return '';
        }

        $paragraphs = [];

        foreach (preg_split('/\n{2,}/', $text) ?: [] as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn ($l) => $l !== ''));

            if ($lines === []) {
                continue;
            }

            $paragraphs[] = '<p>'.implode('<br>', array_map(
                fn (string $l) => htmlspecialchars($l, ENT_NOQUOTES | ENT_HTML5, 'UTF-8'),
                $lines,
            )).'</p>';
        }

        // Reuse the scraped-body pipeline so bullet runs become real lists here too.
        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>'.implode('', $paragraphs).'</body>', LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);

        return $body !== null ? SafeHtml::fromNode($body) : implode('', $paragraphs);
    }

    /**
     * Cut a "related/similar jobs" (or share-widget) tail off a description body.
     * Broad body containers often bundle a recommendations widget after the real
     * posting; these headings never appear mid-description, so truncating at the
     * first one drops the boilerplate without touching genuine content.
     *
     * Operates on top-level blocks now that bodies are HTML — a heading whose own
     * text is a marker ends the description, and everything after it goes.
     */
    private function trimBoilerplate(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return null;
        }

        static $markers = [
            'similar jobs', 'related jobs', 'related vacancies', 'more jobs',
            'recommended jobs', 'other jobs', 'latest jobs', 'you may also like',
            'share this job', 'share this', 'related posts',
        ];

        // Split into the top-level blocks SafeHtml emits, keeping the delimiters.
        $blocks = preg_split(
            '#(?=<(?:p|h3|ul|ol|blockquote)\b)|(?<=</h3>)#i',
            $html,
            -1,
            PREG_SPLIT_NO_EMPTY,
        ) ?: [$html];

        $kept = [];

        foreach ($blocks as $block) {
            $norm = rtrim(strtolower(SafeHtml::toText($block)), ':');

            if (in_array($norm, $markers, true)) {
                break;
            }

            $kept[] = $block;
        }

        $html = trim(implode('', $kept));

        return $html !== '' ? $html : null;
    }
}
