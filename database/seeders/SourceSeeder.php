<?php

namespace Database\Seeders;

use App\Domains\Aggregation\Enums\SourceAdapter;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Jobs\Enums\HubSlug;
use Illuminate\Database\Seeder;

/**
 * Stream A2 — the source registry (blueprint §6). Standalone and idempotent
 * (keyed by slug), NOT wired into the Session-0-owned DatabaseSeeder — run it
 * directly, exactly like JobSeeder (docs/BACKEND_PLAN.md §3):
 *
 *   php artisan db:seed --class="Database\Seeders\SourceSeeder"
 *
 * COMPLIANCE POSTURE: the operator has opted into FULL-CONTENT aggregation —
 * every crawlable source is enabled and its scraper opens each posting to read
 * the real job data (full description, salary, deadline), rather than mirroring
 * only an RSS snippet. Sources with a public feed use the `rss` adapter; sources
 * without one use the paginating `html` adapter. `fetch_detail` (default true)
 * controls the open-the-posting step per source. The only source left DISABLED
 * is the government PSC portal, which is login-gated with no crawlable listing
 * surface (`manual`) — it needs an official feed/API, not a scraper.
 *
 * `robots_allowed = false` still short-circuits scheduling
 * (Source::scopeCrawlable / isDue); operators should re-verify each site's
 * /robots.txt and ToS before a production run and flip the flag back if a site
 * disallows crawling.
 */
class SourceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->sources() as $data) {
            Source::updateOrCreate(['slug' => $data['slug']], $data);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sources(): array
    {
        return [
            // ── Zimbabwe hub ─────────────────────────────────────────────
            [
                'slug' => 'vacancymail',
                'name' => 'VacancyMail',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Rss->value,
                'feed_url' => 'https://vacancymail.co.zw/feed/',
                'website_url' => 'https://vacancymail.co.zw',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'WordPress site; /feed/ RSS is publicly served and not disallowed in robots.txt (re-verify before each enable).',
                'tos_notes' => 'Public RSS feed; each item is opened to read the full posting (JSON-LD JobPosting when present). Attribution shown via source_name + source_url; users are always deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 180,
                'config' => [
                    'company_separator' => ' at ',
                    // The posting header carries category, location and type; the
                    // feed and (absent) JSON-LD do not.
                    'detail_selectors' => [
                        'category' => '//h1/following-sibling::h5[1]/a',
                        'location' => "//li[i[contains(@class,'location-on')]]",
                        'employmentType' => "//li[i[contains(@class,'business-center')]]",
                    ],
                ],
            ],
            // ── Remote hub (public APIs; only roles open to Zimbabweans are kept) ──
            [
                'slug' => 'remotive',
                'name' => 'Remotive',
                'hub_slug' => HubSlug::Remote->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://remotive.com/api/remote-jobs?limit=100',
                'website_url' => 'https://remotive.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Public job API/feed intended for third-party use.',
                'tos_notes' => 'Attribution + link back to the original posting required. API asks for at most 4 requests per day. Do not resubmit to third-party job aggregators.',
                'fetch_frequency_minutes' => 480,
                'config' => ['driver' => 'remotive'],
            ],
            [
                'slug' => 'jobicy',
                'name' => 'Jobicy',
                'hub_slug' => HubSlug::Remote->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://jobicy.com/api/v2/remote-jobs?count=100&geo=anywhere',
                'website_url' => 'https://jobicy.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Public job API/feed intended for third-party use.',
                'tos_notes' => 'Public API; credit Jobicy and link to the original posting.',
                'fetch_frequency_minutes' => 360,
                'config' => ['driver' => 'jobicy'],
            ],
            [
                'slug' => 'remoteok',
                'name' => 'Remote OK',
                'hub_slug' => HubSlug::Remote->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://remoteok.com/api',
                'website_url' => 'https://remoteok.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Public job API/feed intended for third-party use.',
                'tos_notes' => 'Must link back to the Remote OK posting and name Remote OK as the source.',
                'fetch_frequency_minutes' => 480,
                'config' => ['driver' => 'remoteok'],
            ],
            [
                'slug' => 'himalayas',
                'name' => 'Himalayas',
                'hub_slug' => HubSlug::Remote->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://himalayas.app/jobs/api?limit=100',
                'website_url' => 'https://himalayas.app',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Public job API/feed intended for third-party use.',
                'tos_notes' => 'Public API; attribute Himalayas and link to the original posting.',
                'fetch_frequency_minutes' => 360,
                'config' => ['driver' => 'himalayas'],
            ],
            [
                'slug' => 'we-work-remotely',
                'name' => 'We Work Remotely',
                'hub_slug' => HubSlug::Remote->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://weworkremotely.com/remote-jobs.rss',
                'website_url' => 'https://weworkremotely.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Public job API/feed intended for third-party use.',
                'tos_notes' => 'Public RSS; attribute We Work Remotely and link to the original posting.',
                'fetch_frequency_minutes' => 360,
                'config' => ['driver' => 'wwr'],
            ],
            [
                'slug' => 'iharare-jobs',
                'name' => 'iHarare Jobs',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Rss->value,
                'feed_url' => 'https://iharare.com/category/jobs/feed/',
                'website_url' => 'https://iharare.com/jobs',
                'default_currency' => 'USD',
                // DISABLED 2026-07-24: the category feed 404s (WP slug changed) and the
                // only working jobs feed (https://iharare.com/tag/jobs/feed/) is dormant —
                // last post 2020. Re-enable + fix feed_url only if their jobs vertical revives.
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'WordPress category feed. robots.txt permits /feed/. Rate-limit to the configured frequency.',
                'tos_notes' => 'Editorial/news + jobs. Link back to original article; do not mirror full body content.',
                'fetch_frequency_minutes' => 240,
            ],
            [
                'slug' => 'zimbajob',
                'name' => 'ZimbaJob',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Rss->value,
                'feed_url' => 'https://www.zimbajob.com/rss',
                'website_url' => 'https://www.zimbajob.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Emploi.cd/Jobartis network. Re-verify the RSS endpoint path + robots.txt before a production run.',
                'tos_notes' => 'Enabled for full-content aggregation. Each item is opened for full data. Confirm feed path if runs report zero items.',
                'fetch_frequency_minutes' => 360,
            ],
            [
                'slug' => 'alljobspo-zimbabwe',
                'name' => 'AllJobsPo Zimbabwe',
                'hub_slug' => HubSlug::Zimbabwe->value,
                // HTML adapter: this site is HTML-only (its /feed is a JS widget,
                // not RSS), so we walk the listing pages and open each posting.
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.alljobspo.com/zimbabwe-jobs',
                'website_url' => 'https://www.alljobspo.com/zimbabwe-jobs',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Aggregator, HTML listing pages. Re-verify robots.txt + confirm link_selector/page_url_template against the live markup before a production run.',
                'tos_notes' => 'Enabled with the paginating HTML adapter. Aggregator-of-aggregators — cross-source dedup (title|company|location fingerprint) collapses overlap with other ZW sources.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    'max_pages' => 10,
                    'page_url_template' => 'https://www.alljobspo.com/zimbabwe-jobs?page={page}',
                ],
            ],
            [
                'slug' => 'ipc-consultants',
                'name' => 'IPC Consultants',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.ipcconsultants.com/category/jobs/',
                'website_url' => 'https://www.ipcconsultants.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'WordPress recruitment-agency category page; paginated via /page/N/. Re-verify robots.txt before a production run.',
                'tos_notes' => 'Enabled with the paginating HTML adapter — listing pages harvested, then each posting opened for full data. Single-employer feed: config.company pins the agency as employer.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    'company' => 'IPC Consultants',
                    'max_pages' => 15,
                ],
            ],
            [
                'slug' => 'cv-people-africa',
                'name' => 'CV People Africa',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.cvpeople.africa/jobs',
                'website_url' => 'https://www.cvpeople.africa',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Recruitment agency portal. Re-verify robots.txt + confirm the listing-page/pagination structure before a production run; tune config.link_selector / page_url_template if the defaults harvest no links.',
                'tos_notes' => 'Enabled with the paginating HTML adapter. If the site is a JS-rendered SPA, the static HTML adapter may return no links — verify on first run and switch to an official feed/API if so.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    'max_pages' => 10,
                    'page_url_template' => 'https://www.cvpeople.africa/jobs?page={page}',
                ],
            ],
            [
                'slug' => 'psc-erecruitment',
                'name' => 'PSC e-Recruitment',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Manual->value,
                'feed_url' => null,
                'website_url' => 'https://erecruitment.psc.gov.zw',
                'default_currency' => 'USD',
                'is_enabled' => false,
                'robots_allowed' => false,
                'robots_notes' => 'Government Public Service Commission portal. No feed and no public listing surface — login-gated application flow. Nothing for a scraper to open. robots_allowed=false.',
                'tos_notes' => 'DISABLED / MANUAL — the one source full-content aggregation cannot cover: there is no crawlable posting to open. Needs an official data feed/API or manual curation.',
                'fetch_frequency_minutes' => 1440,
            ],

            // ── Cruise-ship hub ──────────────────────────────────────────
            [
                'slug' => 'all-cruise-jobs',
                'name' => 'All Cruise Jobs',
                'hub_slug' => HubSlug::CruiseShip->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.allcruisejobs.com/',
                'website_url' => 'https://www.allcruisejobs.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'International cruise board. No public feed, so listing pages are read. robots.txt does not disallow job pages.',
                'tos_notes' => 'Only postings whose text explicitly names Zimbabwe as an accepted nationality are kept. Users are deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    // Job pages are /i<5-digit id>/slug/; skip nav and category links.
                    'link_selector' => "//a[starts-with(@href,'https://www.allcruisejobs.com/i') and string-length(translate(substring(@href,32,5),'0123456789',''))=0]",
                    'max_pages' => 1,
                    'location' => 'At sea',
                    // Keep only postings that explicitly name Zimbabwe as an accepted nationality.
                    'require_text' => ['/zimbabw/i'],
                    'eligibility' => 'Open to Zimbabweans',
                    'detail_selectors' => [
                        'title' => '//h1',
                        'company' => "//dt[normalize-space()='Recruiter:']/following-sibling::dd[1]",
                        'category' => "//dt[normalize-space()='Category:']/following-sibling::dd[1]",
                        'salaryDisplay' => "//dt[normalize-space()='Salary:']/following-sibling::dd[1]",
                        'publishedAt' => "//dt[normalize-space()='Updated:']/following-sibling::dd[1]",
                        'description' => "//*[@id='job-details-description']",
                    ],
                ],
            ],
            [
                'slug' => 'cruise-ship-jobs',
                'name' => 'Cruise Ship Jobs',
                'hub_slug' => HubSlug::CruiseShip->value,
                'adapter' => SourceAdapter::Rss->value,
                'feed_url' => 'https://www.cruiseshipjob.com/feed/',
                'website_url' => 'https://www.cruiseshipjob.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'WordPress /feed/. Re-verify feed path + robots.txt before a production run.',
                'tos_notes' => 'Enabled for full-content aggregation; each item opened for full data.',
                'fetch_frequency_minutes' => 360,
            ],
        ];
    }
}
