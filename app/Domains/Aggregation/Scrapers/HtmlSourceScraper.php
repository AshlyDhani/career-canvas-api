<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Scrapers\Support\Html;
use App\Domains\Aggregation\Support\DateText;
use App\Domains\Aggregation\Support\ListingFreshness;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Support\SafeHtml;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * HTML listing-page scraper with pagination - for sources that have no usable
 * RSS feed, and to pull FAR more than the ~10–50 newest items an RSS feed caps
 * at. It walks the listing pages (page 1, 2, 3, …), harvests every job link, and
 * hands each off to JobDetailFetcher to open and read the real posting.
 *
 * Per-source shaping via `sources.config`:
 *   - link_selector    XPath for the job-link anchors on a listing page
 *                      (default: anchors under common job-card containers).
 *   - page_url_template listing-page URL with a `{page}` placeholder
 *                      (default: WordPress `{feed_url}page/{page}/`).
 *   - max_pages        hard cap on pages to walk (default 20 - politeness + a
 *                      runaway guard). Walking also stops early on the first page
 *                      that yields no NEW links.
 *   - company / location / default_category  same fixed-value shaping as RSS.
 *   - listing_urls     several listing pages to walk (e.g. one per category),
 *                      each paginated; use `{base}` in page_url_template.
 *   - max_jobs         cap on postings opened per run.
 *   - require_json_ld  skip postings whose page has no JobPosting JSON-LD (for
 *                      boards that drop it once a vacancy closes).
 *   - cards            read each vacancy as a block ("card") on the listing page
 *                      instead of a bare link: `selector` is the XPath of a card,
 *                      every other key an XPath RELATIVE to it. Known keys:
 *                      title, link (the posting page), document (a PDF notice),
 *                      description, summary, company, location, publishedAt,
 *                      deadlineAt, flyer, anchor. A card with neither `link` nor
 *                      `document` is a vacancy written out on the listing page
 *                      itself (an accordion of notices): it is taken as it
 *                      stands and addressed as `<page>#<anchor>`.
 *   - deadline_from_text / skip_closed / max_age_days / require_date
 *                      freshness rules, see ListingFreshness.
 *
 * A link that ends in `.pdf` is a vacancy published as a document: its link
 * text is the job title and JobDetailFetcher reads the file itself.
 *
 * Fetching goes through Laravel's HTTP client so tests fake it with Http::fake().
 */
class HtmlSourceScraper implements SourceScraper
{
    /** Default anchors: links inside typical WP Job Manager / job-board cards. */
    private const DEFAULT_LINK_SELECTOR =
        "//*[contains(concat(' ', normalize-space(@class), ' '), ' job_listing ')]//a[@href]"
        ." | //*[contains(concat(' ', normalize-space(@class), ' '), ' job-listing ')]//a[@href]"
        ." | //*[contains(concat(' ', normalize-space(@class), ' '), ' job-card ')]//a[@href]"
        ." | //h2[contains(concat(' ', normalize-space(@class), ' '), ' entry-title ')]/a[@href]";

    private const DEFAULT_MAX_PAGES = 20;

    public function __construct(private readonly JobDetailFetcher $details) {}

    public function fetch(Source $source): array
    {
        if (empty($source->feed_url)) {
            throw new RuntimeException("Source [{$source->slug}] has no feed_url (listing URL).");
        }

        $config = (array) $source->config;
        $maxPages = max(1, (int) ($config['max_pages'] ?? self::DEFAULT_MAX_PAGES));
        $linkSelector = (string) ($config['link_selector'] ?? self::DEFAULT_LINK_SELECTOR);

        /** @var array<string, true> $seenLinks harvested job URLs across pages */
        $seenLinks = [];
        $listings = [];
        $maxJobs = isset($config['max_jobs']) ? max(1, (int) $config['max_jobs']) : PHP_INT_MAX;

        // Several listing pages (e.g. one per job category), each paginated.
        $bases = array_values(array_filter((array) ($config['listing_urls'] ?? [$source->feed_url])));

        foreach ($bases as $base) {
            for ($page = 1; $page <= $maxPages && count($listings) < $maxJobs; $page++) {
                $url = $this->pageUrl((string) $base, $config, $page);

                try {
                    $response = Http::withHeaders(['User-Agent' => RssSourceScraper::USER_AGENT])
                        ->timeout(20)
                        ->retry(2, 500, throw: false)
                        ->get($url);
                } catch (ConnectionException $e) {
                    // A slow host dropping a LATER page must not cost us the
                    // postings already harvested; the first page still fails loudly.
                    if ($page === 1 && count($bases) === 1) {
                        throw $e;
                    }

                    break;
                }

                // A 404 (or any client/server error) past page 1 just means we ran
                // off the end of the pagination - stop cleanly rather than throw.
                if ($response->failed()) {
                    if ($page === 1 && count($bases) === 1) {
                        $response->throw();
                    }
                    break;
                }

                $found = $this->harvest(new Html($response->body()), $config, $linkSelector, (string) $base, $url);
                $fresh = array_filter($found, fn (NormalizedListing $l) => ! isset($seenLinks[(string) $l->url]));

                // No new links on this page → we've reached the tail; stop paging.
                if ($fresh === []) {
                    break;
                }

                foreach ($fresh as $listing) {
                    $seenLinks[(string) $listing->url] = true;

                    // Closed or years old going by the listing page alone: never opened.
                    if (count($listings) < $maxJobs && ListingFreshness::precheck($listing, $config) !== null) {
                        $listings[] = $listing;
                    }
                }
            }
        }

        // Open every harvested posting and read its real data.
        // `request_delay_ms` spaces the detail fetches out for hosts that rate-limit bursts.
        $delayMs = max(0, (int) ($config['request_delay_ms'] ?? 0));
        // With `require_json_ld`, postings whose page has no JobPosting block are dropped.
        $enriched = array_values(array_filter(array_map(function (NormalizedListing $listing) use ($source, $config, $delayMs) {
            // Written out on the listing page itself: there is no posting to open.
            if (! empty($listing->raw['inline'])) {
                $flyer = $this->details->mirrorFlyer($listing->flyerUrl, 300);

                return ListingFreshness::check($listing->with(['flyerUrl' => $flyer]), $config);
            }

            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }

            $opened = $this->details->enrichOrDrop($source, $listing);

            return $opened !== null ? ListingFreshness::check($opened, $config) : null;
        }, $listings)));

        return $this->applyEligibility($enriched, $config);
    }

    /**
     * The vacancies on one listing page, as skeleton listings: from `cards` when
     * the source describes its listing blocks, otherwise one per job link.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, NormalizedListing>
     */
    private function harvest(Html $html, array $config, string $linkSelector, string $base, string $pageUrl): array
    {
        $cards = (array) ($config['cards'] ?? []);

        if (empty($cards['selector'])) {
            $listings = [];

            foreach ($html->anchors($linkSelector, $base) as $link => $text) {
                // A PDF has no page to read a title from: the link text is the title.
                $listings[] = $this->skeleton($link, $config, self::isPdfLink($link) ? ['title' => $text] : []);
            }

            return $listings;
        }

        $fields = array_map('strval', array_diff_key($cards, ['selector' => true]));
        $listings = [];

        foreach ($html->cards((string) $cards['selector'], $fields, $base) as $card) {
            $link = $card['document'] ?? $card['link'] ?? null;
            $inline = $link === null;

            if ($inline) {
                if (empty($card['title'])) {
                    continue;
                }

                $link = strtok($pageUrl, '#').'#'.($card['anchor'] ?? Str::slug($card['title']));
            }

            $description = $card['description'] ?? (isset($card['summary']) ? JobDetailFetcher::textToHtml($card['summary']) : null);

            $listings[] = $this->skeleton($link, $config, [
                'title' => rtrim($card['title'] ?? '', " .\t"),
                'company' => $card['company'] ?? null,
                'location' => $card['location'] ?? null,
                'description' => $description,
                'publishedAt' => DateText::parse($card['publishedAt'] ?? null),
                'deadlineAt' => DateText::deadline($card['deadlineAt'] ?? null),
                'flyerUrl' => $card['flyer'] ?? null,
                // An inline vacancy is applied for as its own text says.
                'applyUrl' => $inline ? strtok($pageUrl, '#') : $link,
                'raw' => ['card' => $card, 'inline' => $inline],
            ]);
        }

        return $listings;
    }

    private static function isPdfLink(string $url): bool
    {
        return preg_match('/\.pdf$/i', (string) parse_url($url, PHP_URL_PATH)) === 1;
    }

    /**
     * Optional per-source eligibility handling, driven by `sources.config`:
     *
     *  - `exclude_text`             regexes; a posting matching any is dropped
     *                               (e.g. "not open to Zimbabweans").
     *  - `exclude_nationality_only` regexes dropped UNLESS the text names Zimbabwe
     *                               (e.g. "EU nationals only").
     *  - `require_text`             regexes; if set, a posting must match one.
     *  - `eligibility`              label stored on every kept posting.
     *  - `eligibility_explicit`     {pattern, label}: a more specific label used
     *                               when the text matches (e.g. names Zimbabwe).
     *
     * @param  array<int, NormalizedListing>  $listings
     * @param  array<string, mixed>  $config
     * @return array<int, NormalizedListing>
     */
    private function applyEligibility(array $listings, array $config): array
    {
        $exclude = array_filter((array) ($config['exclude_text'] ?? []));
        $excludeUnlessZw = array_filter((array) ($config['exclude_nationality_only'] ?? []));
        $require = array_filter((array) ($config['require_text'] ?? []));
        $label = isset($config['eligibility']) ? (string) $config['eligibility'] : null;
        $explicit = (array) ($config['eligibility_explicit'] ?? []);

        if ($exclude === [] && $excludeUnlessZw === [] && $require === [] && $label === null && $explicit === []) {
            return $listings;
        }

        $matches = function (array $patterns, string $text): bool {
            foreach ($patterns as $pattern) {
                if (@preg_match((string) $pattern, $text) === 1) {
                    return true;
                }
            }

            return false;
        };

        $kept = [];

        foreach ($listings as $listing) {
            // `detail_selectors.notice` captures a banner outside the description
            // (PSC's "Government Employees Only") so it can be matched too.
            $text = $listing->title.' '.SafeHtml::toText((string) $listing->description).' '.($listing->raw['detail']['notice'] ?? '');
            $namesZimbabwe = (bool) preg_match('/zimbabw/i', $text);

            if ($matches($exclude, $text)) {
                continue;
            }

            if (! $namesZimbabwe && $matches($excludeUnlessZw, $text)) {
                continue;
            }

            if ($require !== [] && ! $matches($require, $text)) {
                continue;
            }

            $thisLabel = $label;
            if (! empty($explicit['pattern']) && @preg_match((string) $explicit['pattern'], $text) === 1) {
                $thisLabel = (string) ($explicit['label'] ?? $label);
            }

            $kept[] = $thisLabel !== null ? $listing->withEligibility($thisLabel) : $listing;
        }

        return $kept;
    }

    /**
     * A minimal listing carrying just the URL (and any fixed per-source shaping);
     * JobDetailFetcher fills title/company/description/etc. from the page itself.
     * `$known` holds what the listing page already told us (a card, or the link
     * text of a PDF); the source's fixed company and location still win.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $known
     */
    private function skeleton(string $link, array $config, array $known = []): NormalizedListing
    {
        $listing = new NormalizedListing(
            title: trim((string) ($known['title'] ?? '')),
            company: isset($config['company']) ? (string) $config['company'] : ($known['company'] ?? null),
            location: isset($config['location']) ? (string) $config['location'] : ($known['location'] ?? null),
            url: $link,
            applyUrl: $link,
            category: isset($config['default_category']) ? (string) $config['default_category'] : null,
            externalId: $link,
        );

        $extra = array_filter(
            array_intersect_key($known, array_flip(['description', 'publishedAt', 'deadlineAt', 'flyerUrl', 'applyUrl', 'raw'])),
            fn ($value) => $value !== null && $value !== '' && $value !== [],
        );

        return $extra === [] ? $listing : $listing->with($extra);
    }

    /**
     * Build the URL for listing page N. `{page}` in a configured template is
     * substituted; otherwise the WordPress `…/page/N/` convention is used (page 1
     * is the bare listing URL).
     *
     * @param  array<string, mixed>  $config
     */
    private function pageUrl(string $base, array $config, int $page): string
    {
        if (! empty($config['page_url_template'])) {
            $template = (string) $config['page_url_template'];

            // A `{base}` template paginates each listing URL; page 1 is the bare URL.
            if (str_contains($template, '{base}')) {
                return $page === 1 ? $base : str_replace(['{base}', '{page}'], [$base, (string) $page], $template);
            }

            return str_replace('{page}', (string) $page, $template);
        }

        if ($page === 1) {
            return $base;
        }

        return rtrim($base, '/')."/page/{$page}/";
    }
}
