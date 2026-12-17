<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Scrapers\Support\Html;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HTML listing-page scraper with pagination — for sources that have no usable
 * RSS feed, and to pull FAR more than the ~10–50 newest items an RSS feed caps
 * at. It walks the listing pages (page 1, 2, 3, …), harvests every job link, and
 * hands each off to JobDetailFetcher to open and read the real posting.
 *
 * Per-source shaping via `sources.config`:
 *   - link_selector    XPath for the job-link anchors on a listing page
 *                      (default: anchors under common job-card containers).
 *   - page_url_template listing-page URL with a `{page}` placeholder
 *                      (default: WordPress `{feed_url}page/{page}/`).
 *   - max_pages        hard cap on pages to walk (default 20 — politeness + a
 *                      runaway guard). Walking also stops early on the first page
 *                      that yields no NEW links.
 *   - company / location / default_category  same fixed-value shaping as RSS.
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

        for ($page = 1; $page <= $maxPages; $page++) {
            $url = $this->pageUrl($source->feed_url, $config, $page);

            $response = Http::withHeaders(['User-Agent' => RssSourceScraper::USER_AGENT])
                ->timeout(20)
                ->retry(2, 500)
                ->get($url);

            // A 404 (or any client/server error) past page 1 just means we ran
            // off the end of the pagination — stop cleanly rather than throw.
            if ($response->failed()) {
                if ($page === 1) {
                    $response->throw();
                }
                break;
            }

            $links = (new Html($response->body()))->links($linkSelector, $source->feed_url);
            $fresh = array_values(array_filter($links, fn (string $l) => ! isset($seenLinks[$l])));

            // No new links on this page → we've reached the tail; stop paging.
            if ($fresh === []) {
                break;
            }

            foreach ($fresh as $link) {
                $seenLinks[$link] = true;
                $listings[] = $this->skeleton($link, $config);
            }
        }

        // Open every harvested posting and read its real data.
        $enriched = array_map(
            fn (NormalizedListing $listing) => $this->details->enrich($source, $listing),
            $listings,
        );

        return $this->applyEligibility($enriched, $config);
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
            $text = $listing->title.' '.SafeHtml::toText((string) $listing->description);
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
     *
     * @param  array<string, mixed>  $config
     */
    private function skeleton(string $link, array $config): NormalizedListing
    {
        return new NormalizedListing(
            title: '',
            company: isset($config['company']) ? (string) $config['company'] : null,
            location: isset($config['location']) ? (string) $config['location'] : null,
            url: $link,
            applyUrl: $link,
            category: isset($config['default_category']) ? (string) $config['default_category'] : null,
            externalId: $link,
        );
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
            return str_replace('{page}', (string) $page, (string) $config['page_url_template']);
        }

        if ($page === 1) {
            return $base;
        }

        return rtrim($base, '/')."/page/{$page}/";
    }
}
