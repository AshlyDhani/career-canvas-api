# Aggregation Pipeline — Stream A2

**Module 1 (ingest) + Module 10 (source attribution).** Scrapes external job
sources, normalizes and de-duplicates them, and promotes them into Stream A's
`job_listings` with source attribution. See `docs/BACKEND_PLAN.md` §5 (Stream A2)
and §7 (VPS hosting).

---

## 1. Ownership & boundaries

Stream A2 **owns** three tables: `sources`, `source_runs`, `raw_listings`
(staging). It **writes into** Stream A's `job_listings` but never alters A's
tables, migrations, or models.

The one integration seam is **`JobIngestionService`** — the *only* place A2
writes to `job_listings`. Stream A shipped no dedicated ingest service, so this
service treats A's public `Job` model API as the contract (its `$fillable`, the
hub/company/category/location relations, and `refreshSearchDocument()`). If A
later publishes a formal ingest contract, swap the body of
`JobIngestionService::upsert()` — nothing else in A2 touches `job_listings`.

**Everything else lives in `app/Domains/Aggregation`.** The only shared-file
touches are:
- one line in `bootstrap/providers.php` registering `AggregationServiceProvider`
  (which self-contains command + scheduler registration), and
- a minimal admin/source route block appended to `routes/jobs.php`
  (per the Stream A2 brief — A2 does not own a route file).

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
A single unreachable/unparseable posting is logged and skipped — it never fails
the run; the base (snippet-level) listing survives. Disable per source with
`config.fetch_detail = false`.

**Descriptions keep their structure.** The body is stored as HTML, not plain
text. Source pages carry the headings, paragraphs and bullet lists that make a
posting readable, and flattening them to text produced wall-of-text listings once
the frontend rendered the body as markup. `Support\SafeHtml` rebuilds the scraped
node from an allow-list (`p`, `br`, `ul`/`ol`/`li`, `h1`-`h6` → `h3`, `strong`,
`em`, `blockquote`, `a`), drops every attribute except a scheme-checked `href`,
and removes ads/scripts/styles with their contents — nothing is passed through,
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
| `sources` | The registry — one row per site/feed, with adapter, feed URL, hub, schedule, and robots/ToS compliance notes. |
| `source_runs` | One row per scrape execution: status, timestamps, and outcome counters (found / created / updated / duplicated / error). |
| `raw_listings` | Staging — the raw fetched item, its dedup `fingerprint`, and a loose `job_listing_id` back-link to the promoted listing. |

## 4. De-duplication

The dedup identity is **`sha1(normalized title | company | location)`**
(`Support\Fingerprint`). Normalization lowercases, strips punctuation, and
collapses whitespace so trivial formatting differences collapse to one listing.

Dedup happens at three layers:
1. **Within a run** — a fingerprint seen twice in one feed is counted once.
2. **Across runs** — `raw_listings` is unique per `(source_id, fingerprint)`, so
   a re-seen item *updates* its `fetched_at` rather than duplicating.
3. **Across sources** — the promoted listing's slug is
   `slug(title-company)-agg-<fp10>`. Identical listings from two different
   sources resolve to the same slug and collapse onto one `job_listings` row.

The `-agg-` slug suffix also **confines A2's writes**: aggregated slugs never
collide with Stream A/C's human slugs, so A2 can only ever create/update rows it
created — it can never overwrite a direct/employer post.

## 5. Expiry & last-checked

- **Last-checked:** `sources.last_run_at` / `last_success_at` (per source) and
  `raw_listings.fetched_at` (per item).
- **Expiry:** `aggregation:expire` (`ListingExpiry::sweep()`) marks *aggregated*
  published listings past their `deadline_at` as `expired`. It only touches
  listings referenced from `raw_listings.job_listing_id` — direct/employer posts
  are never affected.

## 6. Hosting — persistent workers (VPS committed, §7)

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

**Scheduler** — one system cron entry drives Laravel's scheduler; the schedule
itself is defined in `AggregationServiceProvider` (no `routes/console.php` edit):

```cron
* * * * * cd /var/www/career-canvas-api && php artisan schedule:run >> /dev/null 2>&1
```

Registered schedule:
- `aggregation:run` — every 15 minutes (dispatches due sources onto the queue).
- `aggregation:expire` — hourly.

**Horizon** (optional, recommended for monitoring): install
`laravel/horizon`, point a `scrapers` supervisor at the queue, and replace the
Supervisor `queue:work` with `horizon`. This is an ops choice; A2's code is
Horizon-agnostic.

> **Shared-hosting degradation (not used here):** if the VPS commitment were ever
> reversed, replace the persistent worker with a cron-driven
> `php artisan queue:work --stop-when-empty` every few minutes. A2 is built for
> persistent workers, so this is documented only for completeness.

## 7. Source registry & compliance (blueprint §6)

Seeded by `SourceSeeder` (standalone, idempotent — **not** wired into the shared
`DatabaseSeeder`):

```bash
php artisan db:seed --class="Database\Seeders\SourceSeeder"
```

Every source carries `robots_notes` + `tos_notes` and two gates: `is_enabled`
and `robots_allowed`. **`robots_allowed = false` short-circuits scheduling** —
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
| PSC e-Recruitment | zimbabwe | manual | ⛔ (`robots_allowed=false`) | Government portal; login-gated, ToS restricts automation. Curate manually. |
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
```

## 10. Adding a source

1. Add a row to `SourceSeeder` (or insert via the DB) — set `adapter`, `feed_url`,
   `hub_slug`, `fetch_frequency_minutes`, and the compliance notes/gates.
2. For RSS, shape parsing via `config` (`company_separator`, `company`,
   `location`, `default_category`).
3. For a non-RSS format, add a `SourceScraper` implementation and wire it into
   `ScraperFactory` (the `html` adapter is reserved but not yet implemented).
4. Verify `/robots.txt` and ToS; set `is_enabled` / `robots_allowed` accordingly.

## 11. Testing

All scraping goes through Laravel's HTTP client, so tests use `Http::fake()` with
an XML fixture (`tests/Fixtures/Aggregation/vacancymail.xml`) and
`Http::preventStrayRequests()` — **no network in CI**. Coverage:
`tests/Feature/Aggregation/*` (end-to-end DoD, dedup, queue/command, admin API,
expiry) and `tests/Unit/Aggregation/FingerprintTest.php`.
