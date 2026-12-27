<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Scrapers\Support\Html;
use App\Domains\Aggregation\Scrapers\Support\JobPostingSchema;
use App\Domains\Aggregation\Services\ListingMedia;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Aggregation\Support\PdfText;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Opens a single job's posting URL and reads the ACTUAL job data off the page -
 * full description, salary, deadline, employment type, company and location -
 * rather than settling for the RSS feed's snippet. This is the "open the job and
 * take the real data" step both scrapers share.
 *
 * Extraction order, most-reliable first:
 *   1. schema.org JobPosting JSON-LD (see JobPostingSchema) - structured, exact.
 *   2. Per-source XPath selectors from `sources.config.detail_selectors`.
 *   3. Open Graph / meta + a content-body heuristic (WordPress `.entry-content`
 *      and friends) so a source with neither JSON-LD nor selectors still yields
 *      a full-text description.
 *
 * A posting is not always a web page. Councils and banks publish vacancies as a
 * PDF notice, or attach one (or a flyer picture) to a short page. Those files
 * are copied into our own storage (ListingMedia) so the job page can show them,
 * and a PDF's text becomes the description when the page itself says less:
 *   - a posting URL that IS a PDF is read as a document;
 *   - `detail_selectors.documentUrl` names the link to an attached PDF, or
 *     `detect_document` finds the first PDF link inside the posting body;
 *   - `detail_selectors.flyerUrl` names the flyer picture, or `detect_flyer`
 *     takes the first real picture inside the posting body;
 *   - `mirror_media: false` leaves a source's pictures hotlinked as before.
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

    /** A guessed flyer must be at least this many pixels on its shorter side. */
    private const MIN_FLYER_SIDE = 400;

    /** Pictures inside a posting body that are never the flyer. */
    private const NOT_A_FLYER = '#emoji|gravatar|avatar|logo|icon|spinner|placeholder|wp-job-manager|s\.w\.org|fbcdn|^data:#i';

    /** Shown where a source hides an email address from crawlers. */
    public const HIDDEN_EMAIL = '(email address shown on the original advert)';

    public function __construct(private readonly ListingMedia $media) {}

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

        $detail = $this->tryExtract($source, $listing->url, $config);

        // The feed already carries the full advert (with the contact details a
        // protected page hides): the page is opened only for its logo and flyer.
        if (! empty($config['keep_feed_description']) && filled($listing->description)) {
            unset($detail['description']);
        }

        return $detail === [] ? $listing : $listing->mergeDetail($detail);
    }

    /**
     * Like enrich(), but for a source with `config.require_json_ld` it returns
     * null (drop the listing) when the posting page has no JobPosting JSON-LD or
     * cannot be fetched. Some boards (Recruitment263, WorkAfro) remove that block
     * once a vacancy closes yet keep linking the closed page from their listings,
     * so a missing block is the reliable "this role is closed" signal.
     */
    public function enrichOrDrop(Source $source, NormalizedListing $listing): ?NormalizedListing
    {
        $config = (array) $source->config;

        if (empty($config['require_json_ld'])) {
            return $this->enrich($source, $listing);
        }

        if (empty($listing->url)) {
            return null;
        }

        $detail = $this->tryExtract($source, $listing->url, $config);

        return $detail === [] ? null : $listing->mergeDetail($detail);
    }

    /**
     * extract(), logging and swallowing a per-URL failure as "no data".
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    private function tryExtract(Source $source, string $url, array $config): array
    {
        try {
            return $this->extract($url, $config);
        } catch (\Throwable $e) {
            Log::warning('Aggregation: job detail fetch failed', [
                'source' => $source->slug,
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Fetch and parse one job page into a flat detail array.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function extract(string $url, array $config = []): array
    {
        $response = Http::withHeaders(['User-Agent' => RssSourceScraper::USER_AGENT])
            ->timeout(20)
            ->retry(2, 500)
            ->get($url)
            ->throw();

        $body = $response->body();

        // The posting is itself a PDF notice (a council's "download" link).
        if (str_contains(strtolower((string) $response->header('Content-Type')), 'application/pdf') || ListingMedia::looksLikePdf($body)) {
            return $this->fromDocument($url, $body);
        }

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

        if (isset($detail['applyUrl'])) {
            $resolved = self::absoluteLinkUrl($detail['applyUrl'], $url);

            if ($resolved === null) {
                unset($detail['applyUrl']);
            } else {
                $detail['applyUrl'] = $resolved;
            }
        }

        return $this->attachMedia($detail, $url, $config);
    }

    /**
     * A posting that is a PDF: keep a copy to show on the job page and read its
     * text as the description. The listing page supplies the title; the
     * "POSITION : ..." line of the notice is the fallback.
     *
     * @return array<string, string>
     */
    private function fromDocument(string $url, string $bytes): array
    {
        $detail = [];
        $stored = $this->media->pdf($url, $bytes);

        if ($stored !== null) {
            $detail['flyerUrl'] = $stored['url'];
        }

        $text = PdfText::extract($bytes);

        if ($text !== null) {
            $detail['description'] = PdfText::toHtml($text);

            if (preg_match('/^(?:position|job\s+title|post|title)\s*:\s*(.{3,120})$/mi', $text, $m) === 1) {
                $detail['title'] = trim($m[1]);
            }
        }

        return $detail;
    }

    /**
     * Copy a posting's attached PDF or flyer picture into our storage.
     *
     * A PDF outranks a picture (it is the full notice), and its text replaces
     * the page's description when the page says less than the document does.
     * A flyer named by the source's own selector stays hotlinked if the copy
     * fails; a guessed one (`detect_flyer`) is dropped unless it really is a
     * flyer-sized picture.
     *
     * @param  array<string, string>  $detail
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    private function attachMedia(array $detail, string $pageUrl, array $config): array
    {
        $document = isset($detail['documentUrl']) ? self::absoluteLinkUrl($detail['documentUrl'], $pageUrl) : null;
        $guessed = ! empty($detail['flyerGuessed']);
        unset($detail['documentUrl'], $detail['flyerGuessed']);

        if (($config['mirror_media'] ?? true) === false) {
            return $guessed ? array_diff_key($detail, ['flyerUrl' => true]) : $detail;
        }

        $pdf = $document !== null ? $this->media->pdf($document) : null;

        if ($pdf !== null) {
            $detail['flyerUrl'] = $pdf['url'];
            $text = PdfText::extract($pdf['bytes']);

            if ($text !== null && mb_strlen($text) > mb_strlen(SafeHtml::toText($detail['description'] ?? ''))) {
                $detail['description'] = PdfText::toHtml($text);
            }

            return $detail;
        }

        if (isset($detail['flyerUrl'])) {
            $local = $this->mirrorFlyer($detail['flyerUrl'], $guessed ? self::MIN_FLYER_SIDE : 0);

            if ($local !== null) {
                $detail['flyerUrl'] = $local;
            } elseif ($guessed) {
                unset($detail['flyerUrl']);
            }
        }

        return $detail;
    }

    /** Our own copy of a flyer picture, or null when it could not be copied. */
    public function mirrorFlyer(?string $url, int $minSide = 0): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        // WordPress links a small "-231x300" rendition in the page: the file
        // without that suffix is the full-size flyer, so try it first.
        $original = preg_replace('/-\d{2,4}x\d{2,4}(\.(?:jpe?g|png|webp))$/i', '$1', $url) ?? $url;

        try {
            return ($original !== $url ? $this->media->image($original, $minSide) : null)
                ?? $this->media->image($url, $minSide);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Resolve an href (absolute, protocol-relative, root-relative or "../x") to an
     * absolute http(s) URL. mailto:, javascript:, tel: and bare anchors are
     * rejected: this is only ever used to deep-link the Apply button.
     */
    public static function absoluteLinkUrl(string $href, string $pageUrl): ?string
    {
        $href = trim(html_entity_decode($href));
        $page = parse_url($pageUrl);

        if ($href === '' || strlen($href) > 1000 || empty($page['scheme']) || empty($page['host'])) {
            return null;
        }

        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href) || str_starts_with($href, '#')) {
            return null;
        }

        if (str_starts_with($href, '//')) {
            return $page['scheme'].':'.$href;
        }

        $origin = $page['scheme'].'://'.$page['host'].(isset($page['port']) ? ':'.$page['port'] : '');

        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }

        // Relative path: resolve against the page's directory, collapsing ./ and ../
        $base = explode('/', trim(dirname($page['path'] ?? '/'), '/'));
        $base = $base === [''] ? [] : $base;
        [$path, $suffix] = array_pad(preg_split('/(?=[?#])/', $href, 2) ?: [$href], 2, '');

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($base);
            } elseif ($segment !== '.' && $segment !== '') {
                $base[] = $segment;
            }
        }

        return $origin.'/'.implode('/', $base).$suffix;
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

        // Cloudflare hides every email address on a protected site behind a
        // script and leaves "[email protected]" in the markup. We do not undo
        // that; say where the address is instead of printing the placeholder.
        $html->replaceWithText("//*[contains(concat(' ', normalize-space(@class), ' '), ' __cf_email__ ')]", self::HIDDEN_EMAIL);

        // Field labels and widgets a source wraps around the posting text.
        foreach ((array) ($config['remove_selectors'] ?? []) as $unwanted) {
            $html->remove((string) $unwanted);
        }

        // 1. Structured JSON-LD provides most fields exactly.
        $detail = JobPostingSchema::fromBlocks($html->jsonLdBlocks()) ?? [];

        // A source that always marks open roles with JSON-LD: no block = closed.
        if ($detail === [] && ! empty($config['require_json_ld'])) {
            return [];
        }

        /** @var array<string, string> $selectors */
        $selectors = (array) ($config['detail_selectors'] ?? []);

        // 2. Per-source selectors fill any NON-description field JSON-LD omitted,
        //    or replace it for fields in `selector_overrides` (a board whose
        //    JSON-LD names the board itself as the employer, say).
        $overrides = (array) ($config['selector_overrides'] ?? []);
        foreach ($selectors as $field => $xpath) {
            if ($field !== 'description' && (empty($detail[$field]) || in_array($field, $overrides, true))) {
                // Image fields read the <img src>, the apply button its href,
                // everything else the node text.
                $value = match (true) {
                    in_array($field, ['logoUrl', 'flyerUrl'], true) => $html->attr($xpath, 'src'),
                    in_array($field, ['applyUrl', 'documentUrl'], true) => $html->attr($xpath, 'href'),
                    default => $html->text($xpath),
                };

                if ($value !== null) {
                    $detail[$field] = $value;
                }
            }
        }

        // A label the site prints where the employer goes ("SERVICE-WIDE" on a
        // government portal) is swapped for the real employer name.
        if (! empty($detail['company'])) {
            foreach ((array) ($config['company_aliases'] ?? []) as $label => $name) {
                if (strcasecmp(trim($detail['company']), (string) $label) === 0) {
                    $detail['company'] = (string) $name;
                }
            }
        }

        // Boards label categories "Accounting & Finance Jobs"; the trailing noun
        // would otherwise create a duplicate category per board.
        if (! empty($detail['category'])) {
            $detail['category'] = trim(preg_replace('/\s+jobs?$/i', '', $detail['category']) ?? $detail['category']);
        }

        // An attached PDF notice or flyer picture inside the posting body, for
        // sources that ask for it (a selector above always wins).
        // A source that names its own description container is searched there
        // only: the wider page wrappers also hold the employer logo and sidebar
        // pictures, which are not part of the advert.
        $bodies = ! empty($selectors['description']) ? [$selectors['description']] : self::DESCRIPTION_XPATHS;

        if (empty($detail['documentUrl']) && ! empty($config['detect_document'])) {
            $detail['documentUrl'] = $html->attrWithin($bodies, './/a[@href]', 'href', fn (string $href) => preg_match('/\.pdf(?:[?#].*)?$/i', $href) === 1);
        }

        if (empty($detail['flyerUrl']) && ! empty($config['detect_flyer'])) {
            // Never the employer logo: not by its class, its address, nor by
            // being the same file the logo selector already picked.
            $logo = $detail['logoUrl'] ?? null;
            $class = "translate(@class, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')";
            $detail['flyerUrl'] = $html->attrWithin(
                $bodies,
                ".//img[@src][not(contains({$class}, 'logo'))][not(contains({$class}, 'avatar'))]",
                'src',
                fn (string $src) => preg_match(self::NOT_A_FLYER, $src) !== 1 && $src !== $logo,
            );
            $detail['flyerGuessed'] = $detail['flyerUrl'] !== null ? '1' : null;
        }

        // The page's own publish date, for sources that give no JSON-LD date and
        // must prove a notice is recent (`published_from_meta`).
        if (empty($detail['publishedAt']) && ! empty($config['published_from_meta'])) {
            $detail['publishedAt'] = $html->attr('//meta[@property="article:published_time"]', 'content')
                ?? $html->attr('//meta[@property="article:modified_time"]', 'content');
        }

        // 3. Description: take the RICHEST source, not the first. Many sites (e.g.
        //    VacancyMail) put only a short teaser in JSON-LD while the full body
        //    lives in the page markup - so a longer HTML body must beat a
        //    truncated JSON-LD summary. Broad article/main and meta are last-resort.
        $detail['description'] = $this->richestDescription($html, $detail['description'] ?? null, $selectors);

        // 4. Title fallback when JSON-LD lacked one.
        if (empty($detail['title'])) {
            $detail['title'] = $html->attr('//meta[@property="og:title"]', 'content')
                ?? $html->text('//h1');
        }

        // A title field that kept its own label ("TITLE : DIRECTOR, ...").
        if (! empty($detail['title'])) {
            $detail['title'] = trim(preg_replace('/^(?:job\s+)?title\s*:\s*/i', '', $detail['title']) ?? $detail['title']);
        }

        return array_filter($detail, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Pick the fullest available job description, AS HTML.
     *
     * Preference is by visible-text length across: the per-source selector, the
     * specific body containers, the JSON-LD description, then (only if those are
     * empty) broad containers / meta tags. Keeping markup is deliberate - the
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

        // Nothing specific matched - fall back to broad containers, then meta.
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
     * Operates on top-level blocks now that bodies are HTML - a heading whose own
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
