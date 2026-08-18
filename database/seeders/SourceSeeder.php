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
 * COMPLIANCE POSTURE (docs/AGGREGATION.md §Compliance): every source carries
 * robots.txt / ToS notes and an enabled flag. Sites that publish a public feed
 * and permit crawling are enabled with the `rss` adapter; recruitment agencies
 * and government portals whose ToS restrict automated access are seeded
 * DISABLED (and/or `robots_allowed = false`) pending a data-sharing agreement or
 * an official API. `robots_allowed = false` also short-circuits scheduling
 * (Source::scopeCrawlable / isDue), so a disallowed source is never fetched even
 * if an operator flips `is_enabled`. Operators must re-verify /robots.txt before
 * enabling any source.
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
                'robots_notes' => 'WordPress site; /feed/ RSS is publicly served and not disallowed in robots.txt (re-verify before each enable). Crawl only the feed, not listing HTML.',
                'tos_notes' => 'Public RSS feed. Attribution shown via source_name + source_url; users are always deep-linked to the original posting to apply. No republishing of full descriptions beyond snippet + link.',
                'fetch_frequency_minutes' => 180,
                'config' => ['default_category' => null],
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
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'Emploi.cd/Jobartis network. Confirm the RSS endpoint path and robots.txt before enabling.',
                'tos_notes' => 'DISABLED pending confirmation of feed availability + ToS review. Enable once verified.',
                'fetch_frequency_minutes' => 360,
            ],
            [
                'slug' => 'alljobspo-zimbabwe',
                'name' => 'AllJobsPo Zimbabwe',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Rss->value,
                'feed_url' => 'https://www.alljobspo.com/zimbabwe-jobs/feed',
                'website_url' => 'https://www.alljobspo.com/zimbabwe-jobs',
                'default_currency' => 'USD',
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'Aggregator. Verify feed path + robots.txt. Prefer their feed over HTML scraping.',
                'tos_notes' => 'DISABLED pending verification. Aggregator-of-aggregators — dedup carefully against other sources.',
                'fetch_frequency_minutes' => 360,
            ],
            [
                'slug' => 'ipc-consultants',
                'name' => 'IPC Consultants',
                'hub_slug' => HubSlug::Zimbabwe->value,
                'adapter' => SourceAdapter::Html->value,
                'feed_url' => 'https://www.ipcconsultants.com/category/jobs/',
                'website_url' => 'https://www.ipcconsultants.com',
                'default_currency' => 'USD',
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'Recruitment agency. No confirmed public feed; would require the HTML adapter (not yet implemented).',
                'tos_notes' => 'DISABLED. Agency listings — seek a data-sharing/partnership agreement before automated ingest. Single-employer: set config.company = "IPC Consultants" when enabled.',
                'fetch_frequency_minutes' => 720,
                'config' => ['company' => 'IPC Consultants'],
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
                'robots_allowed' => false,
                'robots_notes' => 'Recruitment agency portal. Treat as crawl-restricted until robots.txt + ToS are reviewed; robots_allowed=false blocks scheduling.',
                'tos_notes' => 'DISABLED. Requires explicit permission / partner API. Do not scrape candidate-facing pages.',
                'fetch_frequency_minutes' => 720,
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
                'robots_notes' => 'Government Public Service Commission portal. No feed; login-gated application flow. robots_allowed=false.',
                'tos_notes' => 'DISABLED / MANUAL. Government ToS restricts automated access. Curate notable openings manually or via an official data feed if one is provided.',
                'fetch_frequency_minutes' => 1440,
            ],

            // ── Cruise-ship hub ──────────────────────────────────────────
            [
                'slug' => 'all-cruise-jobs',
                'name' => 'All Cruise Jobs',
                'hub_slug' => HubSlug::CruiseShip->value,
                'adapter' => SourceAdapter::Rss->value,
                'feed_url' => 'https://www.allcruisejobs.com/rss/',
                'website_url' => 'https://www.allcruisejobs.com',
                'default_currency' => 'USD',
                'is_enabled' => false,
                'robots_allowed' => true,
                'robots_notes' => 'International cruise board with per-category RSS. Verify feed URL + robots.txt. Tag ZW-eligibility downstream.',
                'tos_notes' => 'DISABLED pending verification. Cruise listings are international; flag cruise_zw_eligible during curation where possible.',
                'fetch_frequency_minutes' => 360,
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
                'robots_notes' => 'Confirm feed path + robots.txt before enabling.',
                'tos_notes' => 'DISABLED pending verification.',
                'fetch_frequency_minutes' => 360,
            ],
        ];
    }
}
