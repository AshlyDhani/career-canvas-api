# Backend Plan — Zimbabwe Opportunities Platform

**Status:** Approved scope (blueprint v1.0) · **Backend:** Laravel API (greenfield)
**This doc is the coordination source of truth. Every parallel session reads it before writing code.**

> Copy this file into the API repo (`career-canvas-api`) once it's created. It lives here for now
> because the frontend repo is where the team currently works.

---

## 1. Decisions (locked)

| Decision | Choice | Consequence |
|---|---|---|
| Backend framework | **Laravel (API-only, headless)** | Frontend stays on Cloudflare, untouched |
| Repo layout | **Separate repo** — `career-canvas-api` | Each session clones the API repo; frontend unaffected |
| Database | **PostgreSQL** | Full-text search, JSON eligibility labels, dedup workload |
| Auth | **Sanctum token / Bearer** | Cross-origin (Cloudflare ↔ Laravel); token in `Authorization: Bearer` header |
| Structure | **Modular monolith** | One codebase, per-domain folders + route files → parallel-safe |
| Hosting | **VPS (Forge/DO/Hetzner) — committed** | Enables persistent queue workers + real cron; see §7 |

## 2. Why the frontend needs almost no backend "integration" work

The frontend renders 100% from mock arrays (`src/lib/site-data.ts`, `src/lib/talent-data.ts`) and a
`localStorage` auth stub (`src/lib/use-account.ts`). There is nothing to retrofit — the backend is
built standalone, then the frontend swaps mock arrays for `fetch()` against these APIs. Keep the API
response shapes aligned to the existing TS types (`Job`, `Candidate`, etc.) to make that swap trivial.

---

## 3. Session model — how we parallelize safely

Laravel parallel work collides in a few known places. Rules that prevent it:

1. **One domain = one owner session.** A session only creates/alters tables it *owns* (see §5).
   Cross-domain reads go through the owner's models/services, never by altering their tables.
2. **No shared route file.** `routes/api.php` only loads per-domain route files. Each session edits
   **only its own** `routes/<domain>.php`.
3. **`User` model + auth is owned by Session 0 only.** Everyone FKs to `users`, nobody alters it.
4. **`composer.json` / global config** changes are announced in the shared channel and pulled before
   anyone else continues (rare after Foundation).
5. **Migrations are timestamp-prefixed** → safe in parallel as long as rule #1 holds.

### Ordering

```
Session 0 (Foundation)  ──►  A  Jobs core        ┐
                             B  Candidate        ├─ run in parallel
                             C  Employer         │
                             E  SEO & content    ┘
                             A2 Aggregation  (starts ~1 day behind A)
                             D  Monetization/Admin/Trust (starts after A/B/C models land)
```

---

## 4. Session 0 — Foundation (BLOCKS everything; do first, alone)

**Goal:** a runnable API skeleton every other session builds on. Keep it small and merge fast.

- [ ] `laravel new career-canvas-api`, API-only, PHP 8.3+, Postgres connection, Docker/Sail or Forge env
- [ ] Sanctum installed; token issuance on login; `auth:sanctum` middleware
- [ ] `User` model with `role` enum: `candidate | employer | admin`; registration + login endpoints
- [ ] **Route convention:** `routes/api.php` loads `routes/{jobs,candidate,employer,seo,monetization,admin}.php` via `RouteServiceProvider`. Create empty stubs for each so sessions never touch `api.php`.
- [ ] **Domain folder convention:** `app/Domains/{Jobs,Candidate,Employer,Seo,Monetization,Admin,Shared}` (Models, Http/Controllers, Http/Requests, Services, Actions)
- [ ] **API conventions doc** (in repo `docs/API.md`): success/error envelope, pagination shape, validation error shape, `camelCase` vs `snake_case` (recommend `snake_case` JSON), date format (ISO-8601)
- [ ] `Resource` base class + example; global exception → JSON handler
- [ ] Testing harness (Pest/PHPUnit), factory + seeder scaffold, `.env.example`
- [ ] CORS: allow the Cloudflare frontend origin(s)
- [ ] CI (GitHub Actions): install, migrate, test

**Definition of done:** a session can register a user, log in, hit an authenticated `/api/me`, and add a
new domain route file without touching another session's files.

---

## 5. Parallel streams — table ownership & scope

Each stream below is a self-contained session brief. **"Owns"** = the only session allowed to
create/alter those tables.

### Stream A — Jobs core (Modules 1, 2) — *highest priority, start first*
- **Owns:** `hubs`, `jobs`, `companies`, `categories`, `locations`, `job_eligibility_labels`, `job_tags`
- Hub model with the three fixed hubs (`zimbabwe`, `cruise-ship`, `remote`)
- Job listing schema: title, company, location, description, source attribution, published/deadline dates, hub, eligibility labels; cruise fields (line, contract duration, certs, ZW-eligible); remote fields (eligibility label, time zone, salary currency)
- **APIs:** list/detail with filters (location, category, type, level, mode, date), hub-scoped + global search (Postgres full-text), sort (newest / closing-soon), "no results" suggestions, related/similar jobs
- Match response shape to frontend `Job` type
- **DoD:** frontend `jobs.tsx` / `index.tsx` can drop mock arrays for these endpoints

### Stream A2 — Aggregation pipeline (Module 1 ingest, Module 10 attribution) — *starts ~1 day after A*
- **Owns:** `sources`, `source_runs`, `raw_listings` (staging), plus writes into A's `jobs` via a service A exposes
- Source registry (blueprint §6 list); per-source scraper (queue jobs), scheduler entries
- Dedup (title+company+location hash), expiry/last-checked, source attribution, robots.txt/ToS compliance notes
- **Hosting-aware:** if VPS → persistent `queue:work` + Supervisor. If shared hosting → cron-driven `queue:work --stop-when-empty`; document the degradation.
- **DoD:** one source scraped end-to-end into live listings with attribution + dedup

### Stream B — Candidate (Modules 3, 4, 5) — *independent*
- **Owns:** `candidate_profiles`, `cvs`, `cv_sections`, `cv_templates`, `documents`, `saved_jobs`, `applications_tracker`, `job_alerts`
- Profile (title, skills, education, experience, availability), CV upload + document storage (private disk)
- CV builder model: step sections, ≥3 ATS templates, PDF generation (dompdf/Browsershot), preview/save/edit
- CV visibility: `visible | anonymous | hidden`; saved/recently-viewed by hub; application tracker (Saved→Applied→Interview→Offer→Rejected); per-hub email alerts
- **Consent-critical:** contact details stored separately; never serialized in public/anonymous responses (mirror the `talent-data.ts` masking model)
- **DoD:** register → build CV → download PDF → save jobs

### Stream C — Employer (Modules 6, 7, 8, 9) — *reads candidate CVs via consent only*
- **Owns:** `employer_profiles`, `job_posts` (direct posts, distinct from aggregated), `applications`, `application_notes`, `screening_questions`, `contact_unlock_requests`
- Company profile + verification + verified badge + admin approval
- **CV search + consent flow:** browse consenting candidates, filter, anonymous preview, request contact → candidate notified, accept/decline. **Employers never auto-receive contact info** (enforced server-side).
- Direct job posting: draft→pending→live→closed/expired, admin approval, edit/close/renew, free vs paid, featured upgrade
- Applications inbox: New→Reviewed→Shortlisted→Rejected→Hired, notes, screening Qs, candidate notifications
- **DoD:** post a job (pending approval) + unlock a consenting candidate end-to-end

### Stream E — SEO & content (Module 11) — *mostly independent read APIs*
- **Owns:** `articles`, `article_categories`, plus read-only aggregations over A's data
- JobPosting structured-data endpoint, XML sitemap data, canonical/meta/breadcrumb data
- Category / location / company pages per hub; blog with initial articles (CV guide, interview prep, graduate/NGO/Harare, cruise guides)
- Noindex flags for expired/low-value; feeds the AdSense application
- **DoD:** valid JobPosting JSON-LD for a live job + sitemap output

### Stream D — Monetization + Admin + Trust (Modules 10, 12, 13) — *starts after A/B/C models exist*
- **Owns:** `payments`, `credits`, `featured_placements`, `contact_access_purchases`, `ad_placements`, `moderation_queue`, `job_reports`, `admin_actions`, `analytics_events`
- Monetization: AdSense slots config, featured/sponsored, paid postings, contact-access purchases, premium templates, CV-writing service lead, banner ads; manual payment-confirmation workflow, employer credits
- Admin: user/employer/approval management, source management (hooks into A2), moderation queue, reported jobs, featured/ad management, template & pricing management
- Analytics: visits, job views, searches, applications, CV registrations/downloads, employer regs, conversions — segmented by hub
- Trust & safety: report-job, scam warnings, privacy/terms/cookie, data-consent + deletion, role/permission checks
- **DoD:** mark a job featured after a confirmed payment; admin approves a pending employer + job

---

## 6. Build-first priority (matches blueprint §8)

1. Foundation (Session 0)
2. **Jobs supply** (A + A2) — creates traffic + SEO surface; nothing works without listings
3. **SEO** (E) — needed early to apply for AdSense
4. **Candidate value** (B) — CV builder = first revenue
5. **Employer value** (C) — paid postings, contact-access
6. **Monetization / Admin / Trust** (D) — revenue plumbing + hardening

## 7. Hosting note — VPS (committed)

Aggregation needs **queue workers** (always-on `queue:work`) + **scheduler** (`schedule:run` per minute).
- **Committed:** VPS (Hetzner/Contabo/DO ~$5–10/mo) + Laravel Forge → Postgres, Supervisor for workers,
  real cron for the scheduler, Horizon for queue monitoring.
- A2 (aggregation) is therefore designed with **persistent workers** — no cron-only fallback needed.

## 8. Session kickoff checklist (paste into each new session)

```
You are working on Stream <X> of career-canvas-api (Laravel modular monolith).
- Read docs/BACKEND_PLAN.md and docs/API.md first.
- You OWN only the tables listed for your stream in §5. Do not alter another stream's tables.
- Edit ONLY routes/<your-domain>.php. Never touch routes/api.php or the User model.
- Follow the API envelope + pagination conventions in docs/API.md.
- Announce any composer.json / shared config change before merging.
- Deliver: migrations + models + requests + controllers + resources + tests for your DoD.
```
