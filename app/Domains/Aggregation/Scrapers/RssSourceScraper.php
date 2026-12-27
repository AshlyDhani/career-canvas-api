<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\ListingFreshness;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Support\SafeHtml;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Generic RSS/Atom scraper (SimpleXML - a core PHP extension, so no new composer
 * dependency and no headless browser; fits the VPS/Windows setup). Handles the
 * bulk of Zimbabwe job boards, which publish WordPress-style RSS feeds.
 *
 * Per-source shaping via `sources.config`:
 *   - company            fixed company for single-employer sources (e.g. IPC Consultants)
 *   - company_separator  split "Title <sep> Company" out of the item title (e.g. " at ", " – ")
 *   - location           fixed location label when the feed omits one
 *   - default_category   category to apply when the feed has no <category>
 *   - feed_content       take the full advert from the feed's `content:encoded`
 *                        (with `keep_feed_description`, the opened page then
 *                        adds only what the feed lacks, e.g. the logo)
 *   - deadline_from_text / skip_closed / max_age_days / require_date
 *                        freshness rules, see ListingFreshness
 *
 * A WP Job Manager job feed (`?feed=job_feed`) names the employer, town and job
 * type in its own `job_listing:` fields; those are read when present.
 */
class RssSourceScraper implements SourceScraper
{
    /** Identifies our crawler to sites (robots/ToS good citizenship). */
    public const USER_AGENT = 'CareerCanvasBot/1.0 (+https://careercanvas.co.zw/aggregation; jobs aggregator)';

    public function __construct(private readonly JobDetailFetcher $details) {}

    public function fetch(Source $source): array
    {
        if (empty($source->feed_url)) {
            throw new RuntimeException("Source [{$source->slug}] has no feed_url.");
        }

        $body = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(20)
            ->retry(2, 500)
            ->get($source->feed_url)
            ->throw()
            ->body();

        $config = (array) $source->config;
        $listings = [];

        foreach ($this->parse($body, $config) as $listing) {
            // Already closed going by the feed alone: do not open the posting.
            if (ListingFreshness::precheck($listing, $config) === null) {
                continue;
            }

            // Each feed item carries only a snippet; open the actual posting and pull
            // the full job data (unless the source disables it via config.fetch_detail).
            $listing = ListingFreshness::check($this->details->enrich($source, $listing), $config);

            if ($listing !== null) {
                $listings[] = $listing;
            }
        }

        return $listings;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, NormalizedListing>
     */
    public function parse(string $body, array $config = []): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            throw new RuntimeException('Failed to parse RSS feed: malformed XML.');
        }

        // RSS 2.0 (<rss><channel><item>) or Atom (<feed><entry>).
        $items = $xml->channel->item ?? $xml->entry ?? [];

        $listings = [];
        foreach ($items as $item) {
            $listing = $this->mapItem($item, $config);
            if ($listing !== null) {
                $listings[] = $listing;
            }
        }

        return $listings;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function mapItem(\SimpleXMLElement $item, array $config): ?NormalizedListing
    {
        $title = trim((string) ($item->title ?? ''));

        if ($title === '') {
            return null;
        }

        // Boards such as VacancyMail append "- Expiry Date: YYYY-MM-DD" to every
        // title. That is the real closing date: lift it out of the title so the
        // listing reads cleanly and carries an honest deadline.
        $deadline = null;
        if (preg_match('/\s*[-\x{2013}\x{2014}|]\s*(?:expiry|closing)\s+date\s*:\s*(\d{4}-\d{2}-\d{2})\s*$/iu', $title, $m, PREG_OFFSET_CAPTURE)) {
            $deadline = $this->date($m[1][0]." 23:59:59");
            $title = trim(substr($title, 0, $m[0][1]));
        }

        $company = $config['company'] ?? null;

        // Split "Title <sep> Company" when configured and present.
        if (! empty($config['company_separator']) && str_contains($title, (string) $config['company_separator'])) {
            [$title, $company] = array_map('trim', explode((string) $config['company_separator'], $title, 2));
        }

        // WP Job Manager's job feed carries the employer, town and job type.
        $board = $item->children('job_listing', true);
        $company ??= trim((string) ($board->company ?? '')) ?: null;
        $location = isset($config['location']) ? (string) $config['location'] : (trim((string) ($board->location ?? '')) ?: null);
        $jobType = trim((string) ($board->job_type ?? '')) ?: null;

        $link = $this->link($item);
        $description = trim(strip_tags((string) ($item->description ?? $item->summary ?? '')));

        // The full advert, when the feed carries it (`content:encoded`), keeps
        // its headings and lists; the plain snippet is the fallback.
        $full = trim((string) ($item->children('content', true)->encoded ?? ''));
        if ($full !== '' && ! empty($config['feed_content'])) {
            $description = SafeHtml::clean($full) ?: $description;
        }
        $category = trim((string) ($item->category ?? '')) ?: ($config['default_category'] ?? null);
        $pubDate = $this->date((string) ($item->pubDate ?? $item->published ?? $item->updated ?? ''));
        $externalId = trim((string) ($item->guid ?? $item->id ?? $link ?? ''));

        return new NormalizedListing(
            title: $title,
            company: $company !== null ? trim((string) $company) : null,
            location: $location,
            url: $link,
            applyUrl: $link,
            description: $description !== '' ? $description : null,
            category: $category !== null ? (string) $category : null,
            employmentType: $jobType,
            salaryDisplay: null,
            publishedAt: $pubDate,
            deadlineAt: $deadline,
            externalId: $externalId !== '' ? $externalId : null,
            raw: $this->rawArray($item),
        );
    }

    private function link(\SimpleXMLElement $item): ?string
    {
        // RSS: <link>text</link>. Atom: <link href="..."/>.
        $link = trim((string) $item->link);

        if ($link === '' && isset($item->link['href'])) {
            $link = trim((string) $item->link['href']);
        }

        return $link !== '' ? $link : null;
    }

    private function date(string $value): ?Carbon
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function rawArray(\SimpleXMLElement $item): array
    {
        $decoded = json_decode((string) json_encode($item), true);

        return is_array($decoded) ? $decoded : ['title' => (string) $item->title];
    }
}
