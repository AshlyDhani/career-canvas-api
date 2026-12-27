# Jobs API - Stream A (Jobs core)

Public, read-only endpoints for hubs, listings, and the filter facets. Every
response uses the shared envelope in [docs/API.md](API.md). All routes are
declared in `routes/jobs.php` and answer under the `/api` prefix.

> **Table naming:** the business listing model `Job` is bound to the
> **`job_listings`** table, not `jobs`. Laravel's Foundation already owns a
> `jobs` table for the database queue driver, and streams never collide on
> tables (BACKEND_PLAN §3). The public API is unaffected - it's still `/api/jobs`.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/api/jobs` | Global listing: filters, full-text search, sort, "no results" suggestions |
| `GET` | `/api/jobs/{slug}` | Single listing, full detail |
| `GET` | `/api/jobs/{slug}/related` | Similar listings (same category, then hub) |
| `GET` | `/api/hubs` | The three hubs with live job counts |
| `GET` | `/api/hubs/{hub}` | A single hub (`zimbabwe` \| `cruise-ship` \| `remote`) |
| `GET` | `/api/hubs/{hub}/jobs` | Hub-scoped listing (same query params as `/api/jobs`) |
| `GET` | `/api/categories` | The fixed categories (`CategoryTaxonomy`) with live counts (filter dropdown) |
| `GET` | `/api/locations` | Locations that have live listings (filter dropdown) |
| `GET` | `/api/companies` | Companies that have live listings (filter dropdown) |
| `GET` | `/api/companies/{company}` | A company plus its live listings (paginated) |

## Query parameters (list endpoints)

| Param | Type | Notes |
|---|---|---|
| `q` | string | Full-text search. Postgres `tsvector` (title, company, category, tags, location, description); LIKE fallback on SQLite. |
| `category` | string \| string[] | By slug or name; old slugs and labels (`ict-technology`, `Finance`) resolve to the fixed category that absorbed them. The pseudo-value `Remote` matches `is_remote = true`. |
| `location` | string \| string[] | By city slug or name. |
| `company` | string \| string[] | By slug or name. |
| `type` | string \| string[] | Employment type: `Full-time`, `Contract`, `Part-time`, `Internship`. |
| `level` | string \| string[] | Experience: `Entry`, `Mid`, `Senior`, `Lead / Staff`. |
| `mode` | string \| string[] | Work mode: `Remote`, `Hybrid`, `On-site`. |
| `remote` | boolean | Remote-only filter. |
| `featured` | boolean | Featured-only filter. |
| `date` | enum | `past_24h`, `past_week`, `past_month`, `any`. |
| `sort` | enum | `newest` (default), `closing_soon`, `relevance` (default when `q` is set), `salary`. |
| `page`, `per_page` | int | `per_page` default 15, max 50. |

Multi-value filters accept either repeated params (`?category[]=a&category[]=b`)
or a single value (`?category=a`). Unknown `sort`/`date` values and an out-of-range
`per_page` return `422 VALIDATION_ERROR` rather than being silently ignored.

## Shapes

- **List item** (`JobListResource`) is deliberately close to the frontend
  `FeaturedJob` type (`src/lib/site-data.ts`) in snake_case: `slug`, `title`,
  `company`, `logo`, `logo_bg`, `logo_fg`, `logo_bordered`, `category`,
  `location`, `remote`, `type`, `level`, `work_mode`, `salary`, `competitive`,
  `tags`, `featured`, `posted`, `published_at`, `deadline_at`, `hub`.
- **Detail** (`JobResource`) adds `description`, structured `salary`
  (`min`/`max`/`currency`/`period` in minor units per API.md), `source`,
  `eligibility_labels`, nested `hub`/`company`/`category`/`location`, ISO dates,
  and a hub-specific `cruise` **or** `remote` block.
- **Empty result** adds `meta.suggestions` (`message`, top `categories`, top
  `locations`) scoped to the same hub.

## Owned tables (BACKEND_PLAN §5)

`hubs`, `job_listings`, `companies`, `categories`, `locations`, `job_tags`,
`job_eligibility_labels`.

## Demo data

`JobSeeder` (not wired into the shared `DatabaseSeeder`, which Session 0 owns -
run it directly) loads the Zimbabwe listings that mirror `featuredZimJobs`, plus
cruise-ship and remote-hub samples:

```bash
php artisan db:seed --class="Database\Seeders\JobSeeder"
```
