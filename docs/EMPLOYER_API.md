# Employer API — Stream C

Endpoints for **Modules 6–9** (company profiles, direct job posts, applications,
consent-gated contact unlock) plus the **§5.1 Embed Widget API**. All responses
use the shared envelope in [`API.md`](API.md); all JSON is `snake_case` with
ISO-8601 UTC dates. Auth is Sanctum Bearer unless noted.

> **Ownership (BACKEND_PLAN §5):** this stream owns `employer_profiles`,
> `job_posts`, `applications`, `application_notes`, `screening_questions`,
> `contact_unlock_requests`. All routes live in `routes/employer.php`. FKs point
> only at `users` — never at another stream's tables.

## Roles

Routes are guarded by the `EnsureRole` middleware. `admin` passes every role
check. A wrong role returns `403 FORBIDDEN`; no token returns `401 UNAUTHENTICATED`.

---

## 1. Company profile (employer)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/employer/profile` | The caller's profile (`404` if not created yet). |
| `POST` | `/api/employer/profile` | Create the single profile. `verification_status` starts `pending`. |
| `PATCH` | `/api/employer/profile` | Update editable fields. |

Verification (`verified` badge) is **admin-granted** (Stream D) — never
self-serviced. The opaque `embed_token` is **never** serialized here.

## 2. Job posts (employer)

Lifecycle: `draft → pending → live → closed/expired`. A client-supplied `status`
on create/update is ignored (always starts `draft`).

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/employer/job-posts` | Own posts, paginated. `?status=&per_page=`. |
| `POST` | `/api/employer/job-posts` | Create a draft. |
| `GET` | `/api/employer/job-posts/{jobPost}` | Own post + screening questions. |
| `PATCH` | `/api/employer/job-posts/{jobPost}` | Edit. |
| `DELETE` | `/api/employer/job-posts/{jobPost}` | Soft delete. |
| `POST` | `/api/employer/job-posts/{jobPost}/submit` | `draft → pending` (request approval). |
| `POST` | `/api/employer/job-posts/{jobPost}/close` | `→ closed`. |
| `POST` | `/api/employer/job-posts/{jobPost}/renew` | Re-open + extend an approved post. |

**Admin-only** approval transitions (guarded by the `admin` role):

| Method | Path | Notes |
|---|---|---|
| `POST` | `/api/employer/job-posts/{jobPost}/approve` | `pending → live` (+ approved/publish/expiry stamps). |
| `POST` | `/api/employer/job-posts/{jobPost}/reject` | `pending → draft`. |

### Screening questions (employer)

| Method | Path |
|---|---|
| `GET` | `/api/employer/job-posts/{jobPost}/screening-questions` |
| `POST` | `/api/employer/job-posts/{jobPost}/screening-questions` |
| `DELETE` | `/api/employer/screening-questions/{screeningQuestion}` |

## 3. Applications inbox (employer)

Pipeline: `new → reviewed → shortlisted → rejected → hired`.

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/employer/applications` | Inbox across own posts. `?job_post_id=&status=`. |
| `GET` | `/api/employer/applications/{application}` | One application + notes. |
| `PATCH` | `/api/employer/applications/{application}/status` | Move status; notifies the candidate. |
| `POST` | `/api/employer/applications/{application}/notes` | Private note (never shown to the candidate). |

> **Consent:** an application does **not** reveal the applicant's contact. Each
> inbox row carries `candidate.contact_unlocked` (bool); `candidate.contact` is
> `null` unless an **accepted** unlock exists for that candidate.

## 4. Candidate-facing actions (candidate)

| Method | Path | Notes |
|---|---|---|
| `POST` | `/api/job-posts/{jobPost}/apply` | Apply to a live post. Enforces required screening answers; one application per post. |
| `GET` | `/api/candidate/job-post-applications` | The candidate's own applications to direct posts. |
| `GET` | `/api/candidate/contact-unlocks` | Unlock requests awaiting this candidate. |
| `POST` | `/api/candidate/contact-unlocks/{contactUnlockRequest}/respond` | `{ "decision": "accept" \| "decline" }`. |

## 5. Candidate browse / search — discovery before unlock (employer)

The discovery step that precedes a contact-unlock (C-FU-1). Powers Session F's
`/talent` page.

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/employer/candidates` | Browse/search the **consenting** talent pool. Returns the **masked** candidate resource — no contact PII, no real name. |

**Consent + visibility (server-enforced):**

- A candidate appears **only** if they have published at least one CV with
  visibility `visible` or `anonymous`. Candidates with only `hidden` CVs, or no CV
  at all, are never listed — publishing a listable CV **is** the "open to
  employers" opt-in.
- Results are **always masked**: an anonymous `ref` handle (e.g. `ZW-1042`), never
  the real name, and there is **no `contact` key**. Contact is revealed only
  through the §6 accepted-unlock flow. Each row carries `candidate_user_id`, the
  handle you feed to `POST /api/employer/contact-unlocks`.
- `visibility` (the candidate's most permissive listable CV) and `identity_visible`
  (`true` only for `visible`) are returned so the UI can badge the row.

**Filters** (all optional, combine with AND; case-insensitive substring where noted):

| Param | Matches |
|---|---|
| `profession` | `category` **or** `headline` (substring) |
| `location` | `location` (substring) |
| `education` | `education` (substring) |
| `availability` | `availability` (exact) |
| `q` | `headline` **or** `summary` (substring) |
| `skills` | every listed skill present — `skills=php,laravel` or `skills[]=php` |
| `experience_min` / `experience_max` | `years_experience` range |
| `visibility` | narrow to `visible` **or** `anonymous` (never `hidden`) |
| `per_page` | page size, max 50 (default 15) |

Paginated via the standard `meta.pagination` envelope.

## 6. Contact unlock — the consent gate

**Employers never auto-receive candidate contact info (server-enforced).**

1. `POST /api/employer/contact-unlocks` `{ candidate_user_id, message? }` → creates a
   `pending` request and **notifies the candidate**. Nothing is revealed.
2. The candidate accepts/declines via §4.
3. Only while **accepted** does `candidate.contact` appear in the employer's
   `GET /api/employer/contact-unlocks` (and in the applications inbox).

Re-requesting the same candidate resets the request to `pending` (idempotent per
employer↔candidate pair).

---

## 7. §5.1 Embed Widget API

Employers list jobs here and drop a snippet on their own site to render their
live jobs. Every free embed shows a "Powered by" backlink → SEO fuel.

### Dashboard (employer)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/employer/embed` | Current token, resolved settings, and the public `embed_url`. |
| `POST` | `/api/employer/embed/token` | Generate **or rotate** the token (rotating instantly revokes the old one). |
| `DELETE` | `/api/employer/embed/token` | Revoke — the embed goes dark. |
| `PATCH` | `/api/employer/embed/settings` | `theme` (`auto\|light\|dark`), `max_jobs` (1–50), `hub`, `category`. |

`branding` is **not** editable here — Stream D (monetization) flips it off for
paid white-label tiers.

### Public endpoint (unauthenticated)

```
GET /api/embed/employers/{embed_token}/jobs
```

- **Unauthenticated.** Unknown/revoked token → `404 NOT_FOUND` (does not
  distinguish revoked from never-existed).
- Returns **only** that employer's `live`, non-expired posts, filtered by the
  employer's `hub`/`category` settings and capped at `max_jobs`, featured first.
- **PII-free:** public job fields + the company's public display block only.
  Never the embed token, employer contact fields, applicant data, or lifecycle
  timestamps.
- **Wildcard CORS on this route only** (`Access-Control-Allow-Origin: *`). The
  rest of the API keeps the strict origin allow-list. Designed for CORS
  *simple* GETs (a plain `fetch(url)`), so the widget works from any origin
  without a preflight.
- **Edge-cacheable:** `Cache-Control: public, max-age=300` + a strong `ETag`.
  A conditional GET with `If-None-Match` returns `304 Not Modified`.
- **Rate-limited:** `throttle:120,1` per IP.

Response shape:

```json
{
  "success": true,
  "data": [
    {
      "id": 1, "title": "Mining Site Engineer", "slug": "…",
      "description": "…", "location": "Harare, Zimbabwe",
      "employment_type": "full_time", "level": "mid", "mode": "onsite",
      "category": "Engineering", "hub": "zimbabwe",
      "salary": { "min": 50000, "max": 90000, "currency": "USD", "period": "year" },
      "apply_url": null, "is_featured": false, "published_at": "2026-07-24T…Z"
    }
  ],
  "meta": {
    "company": { "name": "Sunrise Mining Ltd", "slug": "…", "logo_path": null,
                 "website": "https://…", "is_verified": true },
    "count": 1,
    "branding": true,
    "powered_by": { "label": "Powered by Zimbabwe Jobs", "url": "https://zimbabwejobs.co.zw" }
  }
}
```

### Frontend loader (Session F owns this)

A plain `<script>` loader is enough — no iframe sizing issues:

```html
<script src="https://zimbabwejobs.co.zw/embed.js"
        data-token="YOUR_EMBED_TOKEN" data-theme="auto"></script>
```

`embed.js` fetches the public endpoint above and injects a responsive job list,
appending the "Powered by" backlink when `meta.branding` is true.

---

## Demo data

```bash
php artisan db:seed --class="Database\Seeders\EmployerSeeder"
```

Seeds a verified "Sunrise Mining Ltd" employer (with an embed token), four posts
across the lifecycle (two live), one applicant, and one pending unlock request.
