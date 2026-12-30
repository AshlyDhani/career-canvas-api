# Aggregation Pipeline - Stream A2

**Module 1 (ingest) + Module 10 (source attribution).** Scrapes external job
sources, normalizes and de-duplicates them, and promotes them into Stream A's
`job_listings` with source attribution. See `docs/BACKEND_PLAN.md` §5 (Stream A2)
and §7 (VPS hosting).

---

## 1. Ownership & boundaries

Stream A2 **owns** three tables: `sources`, `source_runs`, `raw_listings`
(staging). It **writes into** Stream A's `job_listings` but never alters A's
tables, migrations, or models.

The one integration seam is **`JobIngestionService`** - the *only* place A2
writes to `job_listings`. Stream A shipped no dedicated ingest service, so this
service treats A's public `Job` model API as the contract (its `$fillable`, the
hub/company/category/location relations, and `refreshSearchDocument()`). If A
later publishes a formal ingest contract, swap the body of
`JobIngestionService::upsert()` - nothing else in A2 touches `job_listings`.

**Everything else lives in `app/Domains/Aggregation`.** The only shared-file
touches are:
- one line in `bootstrap/providers.php` registering `AggregationServiceProvider`
  (which self-contains command + scheduler registration), and
- a minimal admin/source route block appended to `routes/jobs.php`
  (per the Stream A2 brief - A2 does not own a route file).

## 2. Data flow

```
 scheduler (every 15 min)
        │  aggregation:run  → for each DUE source
        ▼
 ScrapeSource (QUEUED job, "scrapers" queue)   ← persistent Supervisor/Horizon workers
        │
        ▼
 SourceIngestor::run(Source)                     ── records a SourceRun (observability)
        │
        ├─ ScraperFactory→for(source)→fetch()    raw HTTP (Laravel HTTP client) → NormalizedListing[]
        │     ├─ rss  → RssSourceScraper          feed items → listings
        │     └─ html → HtmlSourceScraper         walk paginated listing pages → job links
        │        │
        │        └─ JobDetailFetcher::enrich()    OPEN each posting; read the real job data
        │              (JSON-LD JobPosting → per-source XPath selectors → content-body heuristic)
        │              merged onto the listing: full description, salary, employment type, deadline
        │
        ├─ stage → raw_listings                  (upsert by source_id+fingerprint; last-checked)
        │
        ├─ dedup → fingerprint = sha1(title|company|location)
        │
        └─ promote → JobIngestionService::upsert → job_listings   (+ source attribution)
```

**Full-content fetch.** Both scrapers open each job's posting URL (via
`JobDetailFetcher`) and read the actual page rather than trusting an RSS snippet.
Extraction prefers schema.org `JobPosting` JSON-LD, falls back to per-source
XPath selectors (`config.detail_selectors`), then to a content-body heuristic.
A single unreachable/unparseable posting is logged and skipped - it never fails
the run; the base (snippet-level) listing survives. Disable per source with
`config.fetch_detail = false`.

**Descriptions keep their structure.** The body is stored as HTML, not plain
text. Source pages carry the headings, paragraphs and bullet lists that make a
posting readable, and flattening them to text produced wall-of-text listings once
the frontend rendered the body as markup. `Support\SafeHtml` rebuilds the scraped
node from an allow-list (`p`, `br`, `ul`/`ol`/`li`, `h1`-`h6` → `h3`, `strong`,
`em`, `blockquote`, `a`), drops every attribute except a scheme-checked `href`,
and removes ads/scripts/styles with their contents - nothing is passed through,
so the body is safe for the frontend to render directly. Sources that paste
bulleted blocks as one `<p>` full of `<br>`s with literal "•" glyphs are rebuilt
into real `<ul>/<li>`, folding hard-wrapped tails back into their item. Plain-text
values (JSON-LD, meta) go through `JobDetailFetcher::textToHtml()` so they get the
same block treatment. Description candidates are ranked by VISIBLE-TEXT length, so
a tag-heavy wrapper can't outrank a longer, plainer body.

**Volume.** RSS feeds only expose the newest ~10–50 items. To harvest more, the
`html` adapter walks listing pages (`/page/N/` by default, or
`config.page_url_template` with a `{page}` placeholder) up to `config.max_pages`,
stopping early on the first page that yields no new links.

Expiry runs on its own hourly schedule (`aggregation:expire`).

## 3. Tables

| Table | Purpose |
|---|---|
| `sources` | The registry - one row per site/feed, with adapter, feed URL, hub, schedule, and robots/ToS compliance notes. |
| `source_runs` | One row per scrape execution: status, timestamps, and outcome counters (found / created / updated / duplicated / error). |
| `raw_listings` | Staging - the raw fetched item, its dedup `fingerprint`, and a loose `job_listing_id` back-link to the promoted listing. |

## 4. De-duplication

The dedup identity is **`sha1(normalized title | company | location)`**
(`Support\Fingerprint`). Normalization lowercases, strips punctuation, and
collapses whitespace so trivial formatting differences collapse to one listing.

Dedup happens at four layers:
1. **Within a run** - a fingerprint seen twice in one feed is counted once.
2. **Across runs** - `raw_listings` is unique per `(source_id, fingerprint)`, so
   a re-seen item *updates* its `fetched_at` rather than duplicating.
3. **Across sources** - the promoted listing's slug is
   `slug(title-company)-agg-<fp10>`. Identical listings from two different
   sources resolve to the same slug and collapse onto one `job_listings` row.

4. **Across sources that spell differently** - the fingerprint only joins
   copies spelled alike, and boards do not spell alike: one names the employer,
   the next leaves it out or writes "The ... (RCZ)". So before a new row is
   made, the listing is compared with the others of the same title in its hub
   (`Services\DuplicateListings`, title read by `Support\ListingText::titleKey`):
   - different towns: two vacancies;
   - both name an employer: one vacancy when the names are one employer
     (`Jobs\Support\CompanyName::same`: "The", legal endings, a short name in
     brackets and initials aside), unless the adverts read nothing alike
     (under 25% shared wording). Two different employers are two vacancies
     whatever the adverts say, because an agency's template is the same for
     every client;
   - either has no employer: one vacancy only when the adverts are the same
     text (60% or more of the shorter is in the longer, as runs of four words).

   A copy makes no row. It fills in what the first listing lacked (employer,
   town, job type, pay, flyer) and its `raw_listings` row is staged as
   `duplicate`, tied to that listing. A later re-scrape that knows less never
   blanks what a copy filled in.

   `aggregation:merge-duplicates` (hourly, `--dry-run` to list) does the same
   for listings already on the site. The copy that stays is an employer's own
   post, then one from the employer's own site or a government portal, then
   the one that names the employer, then the fuller advert. The dropped
   copy's address gets a 301 to the one kept (`seo_redirects`), and saved
   jobs, tracker entries, reports and social posts move with it.

The employer's name is read from the advert when the source gives none
(`Support\CompanyNameExtractor`): "X is hiring", "X (ABC) invites applications",
"X seeks to recruit", "X has a vacancy", a legal-entity line at the top. It
never names an employer for "a leading company" or "our client". When no
statement names one, an advert headed with the name of a company already on the
site ("BAKER'S INN" on a line of its own among the first twelve, or after a
"Company:" label) is filed under that company (`Services\KnownEmployers`); a
name in a sentence is never enough. `aggregation:extract-companies` (hourly,
`--dry-run` to list) does both for listings that came in without an employer.

**One employer, one company.** Sources escape names ("Baker&#039;s Inn"), so
title, employer and place are stored as plain text (`App\Support\SafeHtml::line`).
A listing that came in under the escaped spelling keeps its address. A name is
filed with the company it belongs to (`Company::findByName`,
`Jobs\Support\CompanyName::key`: no "The", legal ending, short name in
brackets, apostrophe or trailing "Zimbabwe"). `companies:merge-duplicates`
(hourly, `--dry-run` to list; `Jobs\Services\DuplicateCompanies`) tidies the
names already stored and folds companies that carry one name into one page
(`CompanyMerger`, so the old address forwards). A company an employer runs or
has asked for is never merged by name, and names that are only alike ("Econet"
and "Econet Wireless Zimbabwe") are left to Admin, Companies, Merge.

The `-agg-` slug suffix also **confines A2's writes**: aggregated slugs never
collide with Stream A/C's human slugs, so A2 can only ever create/update rows it
created - it can never overwrite a direct/employer post.

## 5. Expiry & last-checked

- **Last-checked:** `sources.last_run_at` / `last_success_at` (per source) and
  `raw_listings.fetched_at` (per item).
- **Expiry:** `aggregation:expire` (`ListingExpiry::sweep()`) marks *aggregated*
  published listings past their `deadline_at` as `expired`. It only touches
  listings referenced from `raw_listings.job_listing_id` - direct/employer posts
  are never affected.
- **Retention and purge:** an expired listing stays viewable (marked closed)
  for `Job::CLOSED_RETENTION_DAYS` (90). `jobs:purge-expired` then deletes it
  with its tags, saved-job rows and featured placements. Its `raw_listings`
  row is kept as a tombstone (`status = purged`, `purged_at`), so a source
  that never takes old adverts down cannot bring the job back as new. A
  re-advert (closing date in the future, or a posting date after the purge)
  clears the tombstone and is ingested normally.
- **Categories:** ingestion never creates a category. Every listing is filed
  under one of the fixed categories in `CategoryTaxonomy` by
  `CategoryClassifier` (title first, then the source's own label, then the
  description). The source's label is kept in `job_listings.source_category`.
  `jobs:recategorize` re-files every listing after the rules change.

## 6. Hosting - persistent workers (VPS committed, §7)

A2 assumes always-on workers; there is **no cron-only fallback**.

**Supervisor** (`/etc/supervisor/conf.d/career-canvas-worker.conf`):

```ini
[program:career-canvas-scrapers]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/career-canvas-api/artisan queue:work --queue=scrapers,default --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopwaitsecs=3600
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/career-canvas-api/storage/logs/worker.log
```

**Scheduler** - one system cron entry drives Laravel's scheduler; the schedule
itself is defined in `AggregationServiceProvider` (no `routes/console.php` edit):

```cron
* * * * * cd /var/www/career-canvas-api && php artisan schedule:run >> /dev/null 2>&1
```

Registered schedule:
- `aggregation:run` - every 15 minutes (dispatches due sources onto the queue).
- `aggregation:expire` - hourly.
- `jobs:send-it-alerts` (every 15 minutes): emails new Technology jobs to the alert inboxes.
- `jobs:purge-expired` (daily, 03:30): deletes listings closed for more than 90 days.

**Horizon** (optional, recommended for monitoring): install
`laravel/horizon`, point a `scrapers` supervisor at the queue, and replace the
Supervisor `queue:work` with `horizon`. This is an ops choice; A2's code is
Horizon-agnostic.

> **Shared-hosting degradation (not used here):** if the VPS commitment were ever
> reversed, replace the persistent worker with a cron-driven
> `php artisan queue:work --stop-when-empty` every few minutes. A2 is built for
> persistent workers, so this is documented only for completeness.

## 7. Source registry & compliance (blueprint §6)

Seeded by `SourceSeeder` (standalone, idempotent - **not** wired into the shared
`DatabaseSeeder`):

```bash
php artisan db:seed --class="Database\Seeders\SourceSeeder"
```

Every source carries `robots_notes` + `tos_notes` and two gates: `is_enabled`
and `robots_allowed`. **`robots_allowed = false` short-circuits scheduling** -
such a source is never fetched even if an operator flips `is_enabled`. Operators
must re-verify `/robots.txt` before enabling any source.

| Source | Hub | Adapter | Enabled | Compliance posture |
|---|---|---|---|---|
| VacancyMail | zimbabwe | rss | ✅ | Public WordPress `/feed/`. Crawl feed only; deep-link to apply. **Reference source, scraped end-to-end.** |
| iHarare Jobs | zimbabwe | rss | ✅ | WordPress category feed; robots permits `/feed/`. |
| ZimbaJob | zimbabwe | rss | ⛔ | Disabled pending feed-path + ToS confirmation. |
| AllJobsPo Zimbabwe | zimbabwe | rss | ⛔ | Aggregator; disabled pending verification. Dedup carefully. |
| IPC Consultants | zimbabwe | html | ⛔ | Agency; no confirmed feed. Needs partnership + the (unimplemented) HTML adapter. Single-employer (`config.company`). |
| CV People Africa | zimbabwe | html | ⛔ (`robots_allowed=false`) | Agency portal; crawl-restricted until ToS review. |
| PSC e-Recruitment | zimbabwe | html | ✅ | Government portal. Vacancy pages are public (only applying needs an account). See §12. |
| All Cruise Jobs | cruise-ship | rss | ⛔ | International board; disabled pending verification. Flag ZW-eligibility on curation. |
| Cruise Ship Jobs | cruise-ship | rss | ⛔ | Disabled pending feed + robots verification. |

**Attribution (Module 10):** every promoted listing carries `source_name`,
`source_url`, and `apply_url`. Users are always deep-linked to the original
posting to apply; A2 stores a snippet + link, not a full-content mirror.

**Crawler identity:** requests send
`User-Agent: CareerCanvasBot/1.0 (+https://careercanvas.co.zw/aggregation; …)`
and honour each source's `fetch_frequency_minutes` rate limit.

## 8. Admin & source endpoints

Admin-only (`auth:sanctum` + `EnsureAdmin`), under `/api/aggregation`, using the
shared envelope (`docs/API.md`):

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/api/aggregation/sources` | List the registry with status, `is_due`, and counts. |
| `GET` | `/api/aggregation/sources/{source}` | Source detail + 10 most recent runs. |
| `GET` | `/api/aggregation/sources/{source}/runs` | Recent run history (25). |
| `POST` | `/api/aggregation/sources/{source}/scrape` | Queue an on-demand scrape (`202`; `409` if disabled/crawl-restricted). |

## 9. Commands

```bash
php artisan aggregation:run                              # dispatch all DUE sources (queued)
php artisan aggregation:run --source=vacancymail         # one source
php artisan aggregation:run --force                      # ignore per-source frequency
php artisan aggregation:run --sync --source=vacancymail  # run inline (debug / DoD)
php artisan aggregation:expire                           # expire aggregated listings past deadline
php artisan jobs:purge-expired --dry-run                 # list listings closed 90+ days (omit flag to delete)
php artisan jobs:recategorize --dry-run                  # re-file every listing under the fixed categories
php artisan jobs:send-it-alerts --dry-run                # list Technology jobs not yet emailed
php artisan aggregation:prune-media --dry-run            # list copied PDFs/flyers no listing uses (daily at 04:00)
```

## 10. Adding a source

1. Add a row to `SourceSeeder` (or insert via the DB) - set `adapter`, `feed_url`,
   `hub_slug`, `fetch_frequency_minutes`, and the compliance notes/gates.
2. For RSS, shape parsing via `config` (`company_separator`, `company`,
   `location`, `default_category`).
3. For a non-RSS format, add a `SourceScraper` implementation and wire it into
   `ScraperFactory` (the `html` adapter is reserved but not yet implemented).
4. Verify `/robots.txt` and ToS; set `is_enabled` / `robots_allowed` accordingly.

## 11. Testing

All scraping goes through Laravel's HTTP client, so tests use `Http::fake()` with
an XML fixture (`tests/Fixtures/Aggregation/vacancymail.xml`) and
`Http::preventStrayRequests()` - **no network in CI**. Coverage:
`tests/Feature/Aggregation/*` (end-to-end DoD, dedup, queue/command, admin API,
expiry) and `tests/Unit/Aggregation/FingerprintTest.php`.

## 12. Government, council and bank sites; PDF notices and flyers

Added 2026-12-27. These are employer sites, not job boards: they post rarely,
often as a PDF or a picture, and usually never take an old notice down.

| Source (slug) | Adapter | Enabled | What the site gives |
|---|---|---|---|
| `psc-erecruitment` | html | yes | One page per vacancy with ministry and deadline. |
| `recruitment263-government` | html | yes | The government section of Recruitment263. |
| `harare-city` | html (cards) | yes | A list of PDF notices with an upload date. |
| `mutare-city` | html | yes | Job portal; empty when checked, selector unverified. |
| `zimbabwe-gender-commission` | html | yes | Vacancy posts found through the site search. |
| `posb` | html | yes | Posting pages, some with a PDF attached. Cloudflare answers our crawler with a challenge (403), so runs fail until POSB allows it. |
| `nbs` | html (cards) | yes | Vacancy notices with a closing date on the card. |
| `fbc-holdings` | html | yes | "No vacancies" when checked, selector unverified. |
| `iobz` | html (inline cards) | yes | Notices written on the careers page itself, some flyer only. |
| `vacancybox` | rss | yes | WP Job Manager job feed (`?feed=job_feed`). |
| `parliament-of-zimbabwe` | manual | no (`robots_allowed=false`) | robots.txt disallows `/recruitment/`. |
| `vacancygap` | html | no | Cloudflare challenge on every page. |

We do not get round a bot challenge or a robots.txt rule, and we do not decode
email addresses a site hides from crawlers: the advert says "(email address
shown on the original advert)" and the reader is linked to the source.

### Never publish a closed notice

`ListingFreshness` runs before a posting is opened (so an old PDF is never even
downloaded) and again after its text is read. Per-source `config` keys:

| Key | Effect |
|---|---|
| `deadline_from_text` | Read the closing date from the advert text ("Closing date: 15 January 2027", "DUE: 25 JAN 2027", "not later than ...") via `DateText`. |
| `skip_closed` | Drop a listing whose deadline has passed. |
| `max_age_days` | Drop a listing published longer ago than this. |
| `require_date` | Drop a listing with neither a deadline nor a recent publish date (default window 60 days). For sites that leave old notices up. |
| `published_from_meta` | Take the publish date from the page's `article:published_time`. |

### Listing pages

| Key | Effect |
|---|---|
| `cards` | `selector` plus relative XPaths per field (`link`, `document`, `flyer`, `title`, `summary`, `description`, `publishedAt`, `deadlineAt`, `anchor`). A card with no `link`/`document` is an inline vacancy: it is published from the card alone, addressed as `<page>#<anchor>`. |
| `link_selector` | Plain mode: every matching link is a posting. A link to a `.pdf` takes the link text as its title. |
| `remove_selectors` | Nodes deleted from a posting before it is read (labels, share buttons). |
| `company_aliases` | Map a label printed in the employer slot to the real employer (`SERVICE-WIDE` to the PSC). |
| `public_sector` | Employers first seen on this source are filed under the industry "Government" (an industry already set is kept). |
| `may_be_empty` | `aggregation:health` does not flag the source for having no live jobs (a council or bank that posts a few times a year). It is still flagged when its runs fail. |
| `feed_content`, `keep_feed_description` | RSS: use the feed's full `content:encoded` and keep it over the page text. |

### PDF notices and flyers

`ListingMedia` copies the file to the public disk as
`job-media/<2 hex>/<sha1 of the source URL>.<ext>` and the listing stores the
site-relative path `/storage/job-media/...` in `flyer_url`. Limits: 8 MB per
PDF, 5 MB per image. Downloads go through the guarded `RemoteImage` fetcher
(public addresses only).

- A posting URL that IS a PDF: the copy is kept and its text (`PdfText`, using
  `smalot/pdfparser`) becomes the description. A scanned PDF has no text; the
  listing then shows the PDF itself with the card summary.
- `detect_document`: a `.pdf` link inside the posting body is copied and shown.
  `detail_selectors.documentUrl` names the link exactly.
- `detect_flyer`: a picture inside the advert text is copied and shown, if it is
  at least 400 px on its shorter side. Logos are never taken (by class, address
  or being the logo file), and when the source names its description container
  only that container is searched. `detail_selectors.flyerUrl` names it exactly.
- `mirror_media: false` keeps the remote address instead of copying.

On the job page `<x-job-flyer>` shows an image flyer as a picture and a PDF in a
pdf.js viewer (`resources/js/pages/job-pdf.js`, loaded only on pages that have a
PDF, first 6 pages) with an "Open the PDF" button. `aggregation:prune-media`
deletes copies no listing references once they are 2 days old.

### Coat of arms for public sector employers

`App\Domains\Jobs\Support\PublicSector`: a government, ministry or other public
sector employer with no logo of its own is shown with the national coat of arms
(`public/images/zimbabwe-coat-of-arms.webp`) instead of the initials tile: on
job cards, job and company pages, in the API (`logo_url`) and on social flyers.
A real logo always wins. An employer counts when its industry says
"Government" or "Public sector" (set by a `public_sector` source, or by hand in
the admin under Companies), or when its name is plainly a Zimbabwean state body
(ministry, service commission, Parliament, city, town or rural district
council). State companies and universities are matched by industry only.

### Keeping the listings current

Nothing extra to run: the scheduler's `aggregation:run --sync` (every 15
minutes) re-fetches each enabled source once its `fetch_frequency_minutes` has
passed (VacancyBox 3 h, PSC and Recruitment263 government 6 h, councils and
banks 12 to 24 h). A failed run is simply tried again at the next cycle, and
`aggregation:health` (daily) logs any source that keeps failing.

Deployment needs: `composer install` (adds `smalot/pdfparser`), `npm run build`
(adds `pdfjs-dist`; `public/.htaccess` serves `.mjs` as JavaScript for the
worker), `php artisan storage:link`, and the `SourceSeeder` command from §7.
