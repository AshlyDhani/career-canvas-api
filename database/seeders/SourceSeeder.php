<?php

namespace Database\Seeders;

use App\Domains\Aggregation\Enums\SourceAdapter;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Jobs\Enums\HubSlug;
use Illuminate\Database\Seeder;

/**
 * Stream A2 - the source registry (blueprint §6). Standalone and idempotent
 * (keyed by slug), NOT wired into the Session-0-owned DatabaseSeeder - run it
 * directly, exactly like JobSeeder (docs/BACKEND_PLAN.md §3):
 *
 *   php artisan db:seed --class="Database\Seeders\SourceSeeder"
 *
 * COMPLIANCE POSTURE: the operator has opted into FULL-CONTENT aggregation -
 * every crawlable source is enabled and its scraper opens each posting to read
 * the real job data (full description, salary, deadline), rather than mirroring
 * only an RSS snippet. Sources with a public feed use the `rss` adapter; sources
 * without one use the paginating `html` adapter. `fetch_detail` (default true)
 * controls the open-the-posting step per source.
 *
 * Government, council, commission and bank sources are the employer's own
 * vacancy pages. Many publish a vacancy as a PDF or a flyer picture and never
 * take an old notice down, so they carry the freshness rules of
 * ListingFreshness (closed and years-old notices are skipped) and the document
 * settings of JobDetailFetcher (the PDF or flyer is copied and shown).
 *
 * Left DISABLED on purpose: Parliament (robots.txt keeps crawlers out of its
 * vacancy pages) and the boards behind a Cloudflare bot challenge (ZimbaJob,
 * VacancyGap). Those need the site owner's leave, not a cleverer scraper.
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
                        'logoUrl' => "//div[contains(@class,'header-image')]//img",
                        'flyerUrl' => "//div[contains(@class,'content-right-offset')]//div[contains(@class,'single-page-section')][h3]//p//img",
                    ],
                ],
            ],
            [
                'slug' => 'vacancybox',
                'name' => 'VacancyBox',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Rss->value,
                // WP Job Manager's job feed (the site's main /feed/ is only its blog).
                'feed_url' => 'https://vacancybox.co.zw/?feed=job_feed&posts_per_page=50',
                'website_url' => 'https://vacancybox.co.zw',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows only one plugin file; the job feed and job pages are open. Verified 2026-12-27.',
                'tos_notes' => 'Public job feed (employer, town and job type are fields of the feed). Each posting is opened for the full text and employer logo. The advert states its closing date as "DUE: 25 JAN 2027" at the top: that is used as the deadline, and adverts already past it are skipped. Users are deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 180,
                'config' => [
                    // The feed carries the whole advert, contact details included
                    // (the job page hides email addresses from crawlers), so the
                    // page is opened only for the employer logo and any flyer.
                    'feed_content' => true,
                    'keep_feed_description' => true,
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'detect_document' => true,
                    'detect_flyer' => true,
                    'detail_selectors' => [
                        'description' => "//div[contains(@class,'job_description')]",
                        // Skip the job board plugin's stock "no logo" picture.
                        'logoUrl' => "//img[contains(@class,'company_logo') and not(contains(@src,'wp-job-manager'))]",
                    ],
                ],
            ],
            [
                'slug' => 'ihararejobs',
                'name' => 'iHarare Jobs',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Rss->value,
                'feed_url' => 'https://ihararejobs.com/feed/',
                'website_url' => 'https://ihararejobs.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Public RSS feed; robots.txt only disallows login, admin and apply paths. Verified 2026-12-18.',
                'tos_notes' => 'Each feed item is opened to read the full posting (JSON-LD JobPosting). Users are deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 180,
                'config' => [
                    // The page's JSON-LD is malformed (raw newlines), so read the markup.
                    'detail_selectors' => [
                        'company' => "//div[contains(@class,'single-candidate-box-right')]//a[starts-with(@href,'/employers/')]",
                        'location' => "//div[contains(@class,'job-details-meta')]//a[starts-with(@href,'/location/')]",
                        'category' => "//div[contains(@class,'single-candidate-box-right')]//a[starts-with(@href,'/categories/')]",
                        'employmentType' => "//div[contains(@class,'job-details-meta')]//i[contains(@class,'fa-calendar')]/..",
                        'logoUrl' => "//div[contains(@class,'single-candidate-img')]//img",
                        'description' => "//div[contains(@class,'single-candidate-bottom-left')]",
                        // "Click to Apply" usually points at the employer's own careers site.
                        'applyUrl' => "//a[contains(normalize-space(.),'Click to Apply')]",
                    ],
                ],
            ],
            [
                'slug' => 'prorecruit',
                'name' => 'Prorecruit Consultants',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://prorecruitconsultants.co.zw/jobs/',
                'website_url' => 'https://prorecruitconsultants.co.zw',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows only candidate, login, media and static paths; /jobs/ is open. Verified 2026-12-18.',
                'tos_notes' => 'Recruitment agency posting for its clients. Listing pages are read and each posting opened (JSON-LD). Users are deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    'link_selector' => "//a[starts-with(@href,'/jobs/') and string-length(translate(substring(@href,7,4),'0123456789',''))=0 and substring(@href,11,1)='/']",
                    'page_url_template' => 'https://prorecruitconsultants.co.zw/jobs/?page={page}',
                    'max_pages' => 3,
                    'detail_selectors' => [
                        'category' => "//a[contains(@href,'/jobs/job_category/')][1]",
                        'applyUrl' => "//a[contains(@href,'/jobs/apply_for_job/')]",
                    ],
                ],
            ],
            [
                'slug' => 'drjobpro-zimbabwe',
                'name' => 'Dr.Job Zimbabwe',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.drjobpro.com/zimbabwe/jobs',
                'website_url' => 'https://www.drjobpro.com/zimbabwe/jobs',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt: Allow / for all crawlers, no job paths disallowed. Verified 2026-12-18.',
                'tos_notes' => 'Zimbabwe listing pages are read and each posting opened (JSON-LD JobPosting). Users are deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    'link_selector' => "//a[contains(@href,'drjobpro.com/zimbabwe/jobs/') and contains(@href,'-MX')]",
                    'page_url_template' => 'https://www.drjobpro.com/zimbabwe/jobs?page={page}',
                    'max_pages' => 3,
                ],
            ],
            [
                'slug' => 'pri-careers',
                'name' => 'PRI Careers',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://pri.careers-page.com/?countries=Zimbabwe',
                'website_url' => 'https://pri.careers-page.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'No robots.txt is served (HTML fallback), so nothing is disallowed. Verified 2026-12-18.',
                'tos_notes' => 'Recruitment agency vacancies page (Manatal), filtered to Zimbabwe. Each posting is opened (JSON-LD JobPosting). Users are deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    'link_selector' => "//a[starts-with(@href,'/jobs/') and string-length(@href)=42]",
                    'page_url_template' => 'https://pri.careers-page.com/?countries=Zimbabwe&page={page}',
                    'max_pages' => 3,
                    // The host rate-limits bursts (HTTP 429), so read postings slowly.
                    'request_delay_ms' => 2500,
                    'detail_selectors' => [
                        'applyUrl' => "//a[contains(@href,'/apply')]",
                    ],
                ],
            ],
            [
                'slug' => 'stanbic-zimbabwe',
                'name' => 'Stanbic Bank Zimbabwe (SmartRecruiters)',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://api.smartrecruiters.com/v1/companies/StandardBankGroup/postings',
                'website_url' => 'https://careers.smartrecruiters.com/StandardBankGroup',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Uses the SmartRecruiters public Posting API, which exists for job boards. Filtered to country=zw.',
                'tos_notes' => 'Employer postings on the public Posting API. Users are deep-linked to the original SmartRecruiters posting to apply.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    'driver' => 'smartrecruiters',
                    'company_id' => 'StandardBankGroup',
                    'country' => 'zw',
                    'company' => 'Stanbic Bank Zimbabwe',
                ],
            ],
            [
                'slug' => 'recruitment263',
                'name' => 'Recruitment263',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://recruitment263.co.zw/jobs',
                'website_url' => 'https://recruitment263.co.zw',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows only /dashboard, /profile and /manage/; /jobs is open. Verified 2026-12-22.',
                'tos_notes' => 'Listing pages are read and each posting opened (JSON-LD JobPosting). Most postings apply by email (address is obfuscated), so users are deep-linked to the original posting to apply. International remote roles are left to the recruitment263-remote source.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    // Closed postings stay linked but lose their JobPosting JSON-LD.
                    'require_json_ld' => true,
                    // Job pages are /jobs/<slug>; skip the location/category filter
                    // links and the remote-international roles (Remote hub source).
                    'link_selector' => "//a[starts-with(@href,'https://recruitment263.co.zw/jobs/')"
                        ." and not(starts-with(@href,'https://recruitment263.co.zw/jobs/location/'))"
                        ." and not(starts-with(@href,'https://recruitment263.co.zw/jobs/category/'))"
                        ." and not(contains(@href,'-remote-international-'))]",
                    'page_url_template' => 'https://recruitment263.co.zw/jobs?page={page}',
                    'max_pages' => 5,
                    'detail_selectors' => [
                        'description' => "//section[@aria-labelledby='jp-desc']",
                        'category' => "//dt[contains(.,'Category')]/following-sibling::dd[1]",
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
                'slug' => 'workafro-zimbabwe',
                'name' => 'WorkAfro',
                'hub_slug' => HubSlug::Remote->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://workafro.com/remote-jobs-in-zimbabwe/',
                'website_url' => 'https://workafro.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt: Allow / for all crawlers. Verified 2026-12-22.',
                'tos_notes' => 'The "Remote jobs you can do from Zimbabwe" listing (open to people living in Zimbabwe). Each posting is opened (JSON-LD JobPosting); the apply link points at the employer\'s own vacancy. Attribute WorkAfro and link to the original posting.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    // Closed postings stay linked but lose their JobPosting JSON-LD.
                    'require_json_ld' => true,
                    // Only WorkAfro's own posting pages: rows that jump straight to an
                    // employer ATS (Lever, Ashby, ...) have no page to read.
                    'link_selector' => "//a[contains(concat(' ',normalize-space(@class),' '),' jrow ') and starts-with(@href,'/jobs/')]",
                    // Pagination is WordPress-style /page/N/ (the default).
                    'max_pages' => 5,
                    'eligibility' => 'Zimbabwe',
                    'detail_selectors' => [
                        'description' => "//div[contains(@class,'body-text')]",
                        'applyUrl' => "//a[contains(@class,'apply-top')]",
                    ],
                ],
            ],
            [
                'slug' => 'recruitment263-remote',
                'name' => 'Recruitment263 Remote',
                'hub_slug' => HubSlug::Remote->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://recruitment263.co.zw/remote-jobs',
                'website_url' => 'https://recruitment263.co.zw/remote-jobs',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows only /dashboard, /profile and /manage/. Verified 2026-12-22.',
                'tos_notes' => 'International remote roles listed for Zimbabwean applicants (JSON-LD applicantLocationRequirements: Zimbabwe). Users are deep-linked to the original posting to apply.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    // Closed postings stay linked but lose their JobPosting JSON-LD.
                    'require_json_ld' => true,
                    'link_selector' => "//a[starts-with(@href,'https://recruitment263.co.zw/jobs/') and contains(@href,'-remote-international-')]",
                    'page_url_template' => 'https://recruitment263.co.zw/remote-jobs?page={page}',
                    'max_pages' => 3,
                    'eligibility' => 'Zimbabwe',
                    'detail_selectors' => [
                        'description' => "//section[@aria-labelledby='jp-desc']",
                        'category' => "//dt[contains(.,'Category')]/following-sibling::dd[1]",
                    ],
                ],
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
                // only working jobs feed (https://iharare.com/tag/jobs/feed/) is dormant -
                // last post 2020. Re-enable + fix feed_url only if their jobs vertical revives.
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'WordPress category feed. robots.txt permits /feed/. Rate-limit to the configured frequency.',
                'tos_notes' => 'Verified 2026-12-18: category feed 404s; jobs vertical inactive.',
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
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'Emploi.cd/Jobartis network. Re-verify the RSS endpoint path + robots.txt before a production run.',
                'tos_notes' => 'Verified 2026-12-18: feed sits behind a Cloudflare bot challenge (HTTP 403 to crawlers). Not usable without the site owner allowing our crawler.',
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
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'Aggregator, HTML listing pages. Re-verify robots.txt + confirm link_selector/page_url_template against the live markup before a production run.',
                'tos_notes' => 'Verified 2026-12-18: an aggregator of other boards (duplicates VacancyMail-style content); listing markup yields no postings. Skipped on purpose.',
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
                'feed_url' => 'https://www.ipcconsultants.com/jobs',
                'website_url' => 'https://www.ipcconsultants.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt allows / (disallows /api/ and /account/). Verified 2026-12-18.',
                'tos_notes' => 'Real listing page is /jobs. Closed roles are skipped via their closing date. Users are deep-linked to the original posting.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    'company' => 'IPC Consultants',
                    'max_pages' => 1,
                    'link_selector' => "//a[@class='hover:underline'][starts-with(@href,'/jobs/')]",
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
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'Recruitment agency portal. Re-verify robots.txt + confirm the listing-page/pagination structure before a production run; tune config.link_selector / page_url_template if the defaults harvest no links.',
                'tos_notes' => 'Verified 2026-12-18: host unreachable from our servers. Re-check before enabling.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    'max_pages' => 10,
                    'page_url_template' => 'https://www.cvpeople.africa/jobs?page={page}',
                ],
            ],
            // ── Government, councils and commissions (the employer's own vacancy pages) ──
            [
                'slug' => 'psc-erecruitment',
                'name' => 'PSC e-Recruitment',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://erecruitment.psc.gov.zw/',
                'website_url' => 'https://erecruitment.psc.gov.zw',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Public Service Commission portal. Vacancies are public pages at /jobs/<id>; only applying needs an account. robots.txt disallows nothing. Verified 2026-12-27.',
                'tos_notes' => 'Each vacancy page is opened for the ministry, closing date and full text. Users are deep-linked to the PSC page to sign in and apply. Posts open only to serving government employees are labelled as such.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    // Employers here are government bodies: one without a logo of
                    // its own is shown with the coat of arms (PublicSector).
                    'public_sector' => true,
                    'link_selector' => "//a[starts-with(@href,'https://erecruitment.psc.gov.zw/jobs/')]",
                    'page_url_template' => 'https://erecruitment.psc.gov.zw/?page={page}',
                    'max_pages' => 5,
                    'skip_closed' => true,
                    'eligibility_explicit' => ['pattern' => '/government employees only/i', 'label' => 'Government employees only'],
                    // A post open across ministries names no ministry of its own.
                    'company_aliases' => ['SERVICE-WIDE' => 'Public Service Commission (PSC)'],
                    'detail_selectors' => [
                        'title' => '//main//h1',
                        // The ministry or department sits under the job title.
                        'company' => '//main//h1/following-sibling::div[1]',
                        'deadlineAt' => "//span[normalize-space()='Application Deadline']/following-sibling::span[1]",
                        'employmentType' => "//main//span[contains(.,'Employment type')]/..",
                        'notice' => "//main//div[@title][contains(.,'Government Employees Only')]",
                        'description' => "//main//div[contains(@class,'space-y-8')]",
                    ],
                ],
            ],
            [
                'slug' => 'recruitment263-government',
                'name' => 'Recruitment263 Government Jobs',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://recruitment263.co.zw/government-jobs',
                'website_url' => 'https://recruitment263.co.zw/government-jobs',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows only /dashboard, /profile and /manage/. Verified 2026-12-27.',
                'tos_notes' => 'The government, council and parastatal listing. Same pages as the recruitment263 source (a job seen by both is stored once); this listing is walked separately so public-sector posts are not missed when they fall off the first pages of /jobs.',
                'fetch_frequency_minutes' => 360,
                'config' => [
                    // Employers here are government bodies: one without a logo of
                    // its own is shown with the coat of arms (PublicSector).
                    'public_sector' => true,
                    // Closed postings stay linked but lose their JobPosting JSON-LD.
                    'require_json_ld' => true,
                    'link_selector' => "//a[starts-with(@href,'https://recruitment263.co.zw/jobs/')"
                        ." and not(starts-with(@href,'https://recruitment263.co.zw/jobs/location/'))"
                        ." and not(starts-with(@href,'https://recruitment263.co.zw/jobs/category/'))]",
                    'page_url_template' => 'https://recruitment263.co.zw/government-jobs?page={page}',
                    'max_pages' => 3,
                    'detail_selectors' => [
                        'description' => "//section[@aria-labelledby='jp-desc']",
                        'category' => "//dt[contains(.,'Category')]/following-sibling::dd[1]",
                    ],
                ],
            ],
            [
                'slug' => 'harare-city',
                'name' => 'City of Harare',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.hararecity.co.zw/resources/of/vacancies',
                'website_url' => 'https://www.hararecity.co.zw/resources/of/vacancies',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt allows all content. Verified 2026-12-27.',
                'tos_notes' => 'Every vacancy is a PDF notice. The file is copied to our storage, shown on the job page and its text read as the description. The council never removes old notices (the March 2023 ones are still listed), so a notice is only published when it is recent or states a closing date still ahead.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // Employers here are government bodies: one without a logo of
                    // its own is shown with the coat of arms (PublicSector).
                    'public_sector' => true,
                    // Posts a few times a year: having nothing open is not a fault.
                    'may_be_empty' => true,
                    // The council's own site: it is the employer too.
                    'employer_site' => true,
                    'company' => 'City of Harare',
                    'location' => 'Harare',
                    'page_url_template' => 'https://www.hararecity.co.zw/resources/of/vacancies?page={page}',
                    'max_pages' => 3,
                    'cards' => [
                        'selector' => "//a[contains(@class,'resource-doc-item')]",
                        // The card is the download link itself.
                        'document' => '.',
                        'title' => ".//*[contains(@class,'resource-doc-title')]",
                        'summary' => ".//*[contains(@class,'resource-doc-desc')]",
                        'publishedAt' => ".//span[starts-with(normalize-space(),'Uploaded')]",
                    ],
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'max_age_days' => 60,
                    'require_date' => true,
                ],
            ],
            [
                'slug' => 'mutare-city',
                'name' => 'City of Mutare',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://jobs.mutarecity.org/',
                'website_url' => 'https://jobs.mutarecity.org',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt allows / and disallows only the admin, employer, assessor and candidate account paths. Verified 2026-12-27.',
                'tos_notes' => 'Council recruitment portal. On 2026-12-27 it showed "No job opportunities available", so the link selector could not be checked against a live vacancy: it takes links to a job or vacancy page inside the results block. Until a vacancy has been seen, a posting is only published when it states a closing date still ahead. Check the first run that finds one.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // Employers here are government bodies: one without a logo of
                    // its own is shown with the coat of arms (PublicSector).
                    'public_sector' => true,
                    // Posts a few times a year: having nothing open is not a fault.
                    'may_be_empty' => true,
                    'employer_site' => true,
                    'company' => 'City of Mutare',
                    'location' => 'Mutare',
                    'max_pages' => 1,
                    'link_selector' => "//div[@*[name()='wire:loading.remove.delay']]//a[starts-with(@href,'https://jobs.mutarecity.org/')"
                        ." and (contains(@href,'/job') or contains(@href,'/vacanc'))"
                        ." and not(contains(@href,'/login')) and not(contains(@href,'/register'))]",
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'require_date' => true,
                    'detect_document' => true,
                    'detect_flyer' => true,
                ],
            ],
            [
                'slug' => 'parliament-of-zimbabwe',
                'name' => 'Parliament of Zimbabwe',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Manual->value,
                'feed_url' => 'https://e-portal.parlzim.gov.zw/recruitment',
                'website_url' => 'https://e-portal.parlzim.gov.zw/recruitment',
                'default_currency' => 'USD',
                'is_enabled' => false,
                'robots_allowed' => false,
                'robots_notes' => 'robots.txt disallows /recruitment/ (every vacancy page) to all crawlers. Verified 2026-12-27.',
                'tos_notes' => 'DISABLED: the portal asks crawlers to stay out of its vacancy pages, and it listed 0 open vacancies on 2026-12-27. Needs the portal owner to allow our crawler or give us a feed before it can be read.',
                'fetch_frequency_minutes' => 1440,
            ],
            [
                'slug' => 'zimbabwe-gender-commission',
                'name' => 'Zimbabwe Gender Commission',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://zgc.co.zw/?s=vacancies',
                'website_url' => 'https://zgc.co.zw/careers/',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows only /wp-admin/. Verified 2026-12-27.',
                'tos_notes' => 'The commission announces vacancies as ordinary news posts (the /job-vacancies/ post is its April 2023 advert), so the site search for "vacancies" is read and each matching post opened. One post usually lists several posts of work: it is published as one notice. Only a post that is recent, or states a closing date still ahead, is published.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // Employers here are government bodies: one without a logo of
                    // its own is shown with the coat of arms (PublicSector).
                    'public_sector' => true,
                    // Posts a few times a year: having nothing open is not a fault.
                    'may_be_empty' => true,
                    'employer_site' => true,
                    'company' => 'Zimbabwe Gender Commission',
                    'location' => 'Harare',
                    'max_pages' => 1,
                    'link_selector' => "//h2[contains(@class,'entry-title')]/a[contains(translate(.,'VACNIESJOB','vacniesjob'),'vacanc') or contains(translate(.,'VACNIESJOB','vacniesjob'),'job')]",
                    'published_from_meta' => true,
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'max_age_days' => 60,
                    'require_date' => true,
                    'detect_document' => true,
                    'detect_flyer' => true,
                ],
            ],

            // ── Banking (the bank's own vacancy pages) ───────────────────
            [
                'slug' => 'posb',
                'name' => 'POSB',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.posb.co.zw/vacancies/',
                'website_url' => 'https://www.posb.co.zw/vacancies/',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows nothing. Verified 2026-12-27.',
                'tos_notes' => "People's Own Savings Bank vacancies page. Each posting is opened; the closing date is read from its text and a PDF notice attached to it is copied and shown. The bank leaves closed notices up (April 2026 ones on 2026-12-27), so closed ones are skipped. CAUTION: the site sits behind Cloudflare, which on 2026-12-27 let a plain curl through but answered this app's HTTP client with a bot challenge (HTTP 403). A run that meets the challenge is recorded as failed and nothing is published; if that is what production sees, the bank has to allow our crawler.",
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // Posts a few times a year: having nothing open is not a fault.
                    'may_be_empty' => true,
                    'employer_site' => true,
                    'company' => 'POSB',
                    'max_pages' => 1,
                    'link_selector' => "//article[contains(@class,'job-preview')]//h5/a",
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'max_age_days' => 60,
                    'detect_document' => true,
                    'detect_flyer' => true,
                    // The plugin prints a label ("Description", "Responsibilities")
                    // beside each part and repeats the title: keep only the text.
                    'remove_selectors' => [
                        "//div[contains(@class,'jobs-row-label')]",
                        "//div[contains(@class,'position_title')]",
                    ],
                    'detail_selectors' => [
                        'description' => "//div[contains(@class,'job-post')]/div[contains(@class,'job-content')]",
                    ],
                ],
            ],
            [
                'slug' => 'nbs',
                'name' => 'National Building Society',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.nbs.co.zw/vacancy-notices/',
                'website_url' => 'https://www.nbs.co.zw/vacancy-notices/',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'robots.txt disallows nothing. Verified 2026-12-27.',
                'tos_notes' => 'NBS vacancy notices. The three notices listed on 2026-12-27 date from 2023 and 2024 and two carry no deadline, so a notice is only published when its page is recent or it gives a closing date still ahead.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // Posts a few times a year: having nothing open is not a fault.
                    'may_be_empty' => true,
                    'employer_site' => true,
                    'company' => 'National Building Society',
                    'max_pages' => 1,
                    'cards' => [
                        'selector' => "//div[contains(@class,'vacancy-flex')]/div[contains(@class,'vacancy')]",
                        'link' => ".//div[contains(@class,'v-title')]/a",
                        'title' => ".//div[contains(@class,'v-title')]/a",
                        'deadlineAt' => ".//div[contains(@class,'the-close-date')]",
                    ],
                    'published_from_meta' => true,
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'max_age_days' => 60,
                    'require_date' => true,
                    'detect_document' => true,
                    'detect_flyer' => true,
                    'detail_selectors' => [
                        'description' => "//div[contains(@class,'the-body-content')]/div[@class='container']/div[@class='row']",
                    ],
                ],
            ],
            [
                'slug' => 'fbc-holdings',
                'name' => 'FBC Holdings',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://fbc.co.zw/careers/vacancies',
                'website_url' => 'https://fbc.co.zw/careers/vacancies',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Standard Drupal robots.txt (admin, search and user paths only). Verified 2026-12-27.',
                'tos_notes' => 'FBC group vacancies. On 2026-12-27 the page read "There are currently no vacancies available", so the link selector could not be checked against a live vacancy: it takes every link inside the vacancies list (a PDF link is read as a document). Until a vacancy has been seen, a posting is only published when it states a closing date still ahead. Check the first run that finds one.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // Posts a few times a year: having nothing open is not a fault.
                    'may_be_empty' => true,
                    'employer_site' => true,
                    'company' => 'FBC Holdings',
                    'max_pages' => 1,
                    'link_selector' => "//div[contains(@class,'view-vacancies')]//a[@href][not(ancestor::*[contains(@class,'pager')])]",
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'require_date' => true,
                    'detect_document' => true,
                    'detect_flyer' => true,
                ],
            ],
            [
                'slug' => 'iobz',
                'name' => 'Institute of Bankers of Zimbabwe',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://iobz.co.zw/about-us/careers/',
                'website_url' => 'https://iobz.co.zw/about-us/careers/',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'No robots.txt is served (the address returns the site\'s "not found" page), so nothing is disallowed. Verified 2026-12-27.',
                'tos_notes' => 'The careers page writes each vacancy out in an accordion on the one page (some only as a flyer picture). Each panel is taken as a vacancy. The two there on 2026-12-27 closed in 2023, so a panel is only published when its text gives a closing date still ahead.',
                'fetch_frequency_minutes' => 1440,
                'config' => [
                    // Posts a few times a year: having nothing open is not a fault.
                    'may_be_empty' => true,
                    'employer_site' => true,
                    'company' => 'Institute of Bankers of Zimbabwe',
                    'location' => 'Harare',
                    'max_pages' => 1,
                    'cards' => [
                        'selector' => "//div[contains(@class,'eael-accordion-list')]",
                        'title' => ".//span[contains(@class,'eael-accordion-tab-title')]",
                        'description' => ".//div[contains(@class,'eael-accordion-content')]",
                        'flyer' => ".//div[contains(@class,'eael-accordion-content')]//img",
                        'anchor' => ".//div[contains(@class,'eael-accordion-header')]",
                    ],
                    'deadline_from_text' => true,
                    'skip_closed' => true,
                    'require_date' => true,
                ],
            ],
            [
                'slug' => 'vacancygap',
                'name' => 'VacancyGap',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://vacancygap.co.zw/index.php?category=Banking+%26+Financial+Services',
                'website_url' => 'https://vacancygap.co.zw',
                'default_currency' => 'USD',
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'Could not be read: the whole site answers our crawler with a Cloudflare "Just a moment" challenge (HTTP 403). Verified 2026-12-27.',
                'tos_notes' => 'DISABLED: sits behind a Cloudflare bot challenge, like ZimbaJob. Not usable unless the site owner allows our crawler.',
                'fetch_frequency_minutes' => 720,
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
                    // The homepage shows only the newest ~15, so walk every shipboard
                    // category (land-based and private-estate are left out), each
                    // paginated as /<category>-jobs/2/, /3/ ...
                    'listing_urls' => [
                        'https://www.allcruisejobs.com/administration-jobs/',
                        'https://www.allcruisejobs.com/beverages-jobs/',
                        'https://www.allcruisejobs.com/casino-jobs/',
                        'https://www.allcruisejobs.com/deck-jobs/',
                        'https://www.allcruisejobs.com/engine-jobs/',
                        'https://www.allcruisejobs.com/entertainment-jobs/',
                        'https://www.allcruisejobs.com/galley-jobs/',
                        'https://www.allcruisejobs.com/guest-services-jobs/',
                        'https://www.allcruisejobs.com/housekeeping-jobs/',
                        'https://www.allcruisejobs.com/it-jobs/',
                        'https://www.allcruisejobs.com/management-jobs/',
                        'https://www.allcruisejobs.com/medical-jobs/',
                        'https://www.allcruisejobs.com/other-jobs/',
                        'https://www.allcruisejobs.com/photography-jobs/',
                        'https://www.allcruisejobs.com/provisions-jobs/',
                        'https://www.allcruisejobs.com/restaurant-jobs/',
                        'https://www.allcruisejobs.com/retail-jobs/',
                        'https://www.allcruisejobs.com/shore-excursions-jobs/',
                        'https://www.allcruisejobs.com/spa-beauty-jobs/',
                        'https://www.allcruisejobs.com/sport-fitness-jobs/',
                    ],
                    'page_url_template' => '{base}{page}/',
                    'max_pages' => 4,
                    'max_jobs' => 150,
                    'request_delay_ms' => 400,
                    'location' => 'Cruise ship',
                    // Keep everything EXCEPT postings that say they are not open to
                    // Zimbabweans (or are limited to other nationalities).
                    'exclude_text' => [
                        "/(?:not|never)\\s+(?:open|available|eligible|accept\\w*|consider\\w*|recruit\\w*)[^.\\n]{0,80}zimbabw/i",
                        "/zimbabw\\w*[^.\\n]{0,60}(?:not\\s+(?:eligible|accepted|considered|open|allowed)|excluded|ineligible)/i",
                        "/(?:excluding|except|other than|apart from)[^.\\n]{0,80}zimbabw/i",
                        "/(?:do(?:es)? not|cannot|can't|will not|won't|unable to)\\s+(?:accept|consider|recruit|hire|process)[^.\\n]{0,80}zimbabw/i",
                    ],
                    'exclude_nationality_only' => [
                        "/\\b(?:nationals?|citizens?|passport\\s+holders?|residents?)\\s+only\\b/i",
                        "/\\bonly\\s+(?:open|available|for)\\b[^.\\n]{0,40}\\b(?:nationals?|citizens?|passport|residents?)\\b/i",
                        "/\\bmust\\s+(?:be|hold)\\s+(?:an?\\s+)?(?:eu|uk|us|european|british|american|canadian)\\b[^.\\n]{0,30}(?:citizen|national|passport)/i",
                    ],
                    'eligibility' => 'Check nationality requirements',
                    'eligibility_explicit' => ['pattern' => '/zimbabw/i', 'label' => 'Open to Zimbabweans'],
                    // The page's JSON-LD names All Cruise Jobs as the employer; the
                    // "Recruiter:" field names the real cruise line or agency.
                    'selector_overrides' => ['company'],
                    'detail_selectors' => [
                        'title' => '//h1',
                        'company' => "//dt[normalize-space()='Recruiter:']/following-sibling::dd[1]",
                        'category' => "//dt[normalize-space()='Category:']/following-sibling::dd[1]",
                        'salaryDisplay' => "//dt[normalize-space()='Salary:']/following-sibling::dd[1]",
                        'publishedAt' => "//dt[normalize-space()='Updated:']/following-sibling::dd[1]",
                        'description' => "//*[@id='job-details-description']",
                        'flyerUrl' => "//*[@id='job-details-description']//img[not(ancestor::*[contains(@class,'aslot')])]",
                    ],
                ],
            ],
            [
                'slug' => 'princess-cruises',
                'name' => 'Princess Cruises',
                'hub_slug' => HubSlug::CruiseShip->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://princesscruises.pinpointhq.com/postings.json',
                'website_url' => 'https://www.princess.com/careers/career-paths/shipboard-cruise-jobs',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Shipboard roles on the Pinpoint ATS that princess.com links to. robots.txt disallows only /mydata, /admin, /companies and a few named postings. Verified 2026-12-22.',
                'tos_notes' => 'Each role is repeated once per regional hiring partner; only the GLOBAL postings (open to any applicant) are kept. Users are deep-linked to the Pinpoint posting to apply.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // The cruise line's own careers site: it is the employer too.
                    'employer_site' => true,
                    'driver' => 'pinpoint',
                    'company' => 'Princess Cruises',
                    'locations' => ['GLOBAL'],
                    'location' => 'Cruise ship',
                    'eligibility' => 'Check nationality requirements',
                ],
            ],
            [
                'slug' => 'msc-cruises',
                'name' => 'MSC Cruises',
                'hub_slug' => HubSlug::CruiseShip->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://careers.msccruises.com/gb/en/msccruises/onboard-roles',
                'website_url' => 'https://careers.msccruises.com/gb/en/msccruises/onboard-roles',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Phenom career site. robots.txt disallows apply, job cart, chatbot and tracking paths; job pages are open. Verified 2026-12-22.',
                'tos_notes' => 'Onboard roles only (MSC Cruises and Explora Journeys). The site search endpoint lists postings; each posting page is opened for its JSON-LD. Users are deep-linked to the MSC posting to apply.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // The cruise line's own careers site: it is the employer too.
                    'employer_site' => true,
                    'driver' => 'phenom',
                    'widgets_url' => 'https://careers.msccruises.com/widgets',
                    'lang' => 'en_gb',
                    'country' => 'gb',
                    'job_url_template' => 'https://careers.msccruises.com/gb/en/job/{jobSeqNo}/{slug}',
                    'onboard_only' => true,
                    'page_size' => 50,
                    'max_jobs' => 150,
                    'request_delay_ms' => 400,
                    'location' => 'Cruise ship',
                    'eligibility' => 'Check nationality requirements',
                ],
            ],
            [
                'slug' => 'ncl-shipboard',
                'name' => 'Norwegian Cruise Line Holdings',
                'hub_slug' => HubSlug::CruiseShip->value,
                'adapter' => SourceAdapter::Api->value,
                'feed_url' => 'https://nclh.wd108.myworkdayjobs.com/wday/cxs/nclh/NCLH_Careers',
                'website_url' => 'https://www.ncl.com/about/careers',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Workday career site linked from ncl.com/about/careers. Read through its public JSON (CXS) endpoints.',
                'tos_notes' => 'Shipboard roles (Workday country "Maritime") across Norwegian, Oceania and Regent. Pride of America (US citizens) and the Belize and Bahamas island sites are left out. Users are deep-linked to the Workday posting to apply.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // The cruise line's own careers site: it is the employer too.
                    'employer_site' => true,
                    'driver' => 'workday',
                    'country' => 'Maritime',
                    'location' => 'Cruise ship',
                    'eligibility' => 'Check nationality requirements',
                ],
            ],
            [
                'slug' => 'carnival-shipjobs',
                'name' => 'Carnival Cruise Line',
                'hub_slug' => HubSlug::CruiseShip->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://shipjobs.carnival.com/search?available=1',
                'website_url' => 'https://shipjobs.carnival.com',
                'default_currency' => 'USD',
                'is_enabled' => true,
                'robots_allowed' => true,
                'robots_notes' => 'Carnival shipboard careers site. No robots.txt is served (HTML fallback), so nothing is disallowed. Verified 2026-12-22.',
                'tos_notes' => 'Only positions marked available are listed (most are "Job Unavailable" alerts). Users are deep-linked to the Carnival posting to apply.',
                'fetch_frequency_minutes' => 720,
                'config' => [
                    // The cruise line's own careers site: it is the employer too.
                    'employer_site' => true,
                    'link_selector' => "//a[starts-with(@href,'https://shipjobs.carnival.com/job/')]",
                    'max_pages' => 1,
                    'company' => 'Carnival Cruise Line',
                    'location' => 'Cruise ship',
                    'eligibility' => 'Check nationality requirements',
                    'detail_selectors' => [
                        'title' => "//div[contains(@class,'job-position-page')]//div[contains(@class,'job-name')]",
                        'category' => "//div[contains(@class,'job-position-page')]//div[contains(@class,'department-name')]",
                        'description' => "//div[contains(@class,'job-position-page')]//div[contains(@class,'description')]",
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
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'WordPress /feed/. Re-verify feed path + robots.txt before a production run.',
                'tos_notes' => 'Verified 2026-12-18: cruiseshipjob.com no longer resolves in DNS. Dead source.',
                'fetch_frequency_minutes' => 360,
            ],
        ];
    }
}
