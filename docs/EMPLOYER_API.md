# Employer API - Stream C

Endpoints for **Modules 6–9** (company profiles, direct job posts, applications,
consent-gated contact unlock) plus the **§5.1 Embed Widget API**. All responses
use the shared envelope in [`API.md`](API.md); all JSON is `snake_case` with
ISO-8601 UTC dates. Auth is Sanctum Bearer unless noted.

> **Ownership (BACKEND_PLAN §5):** this stream owns `employer_profiles`,
> `job_posts`, `applications`, `application_notes`, `screening_questions`,
> `contact_unlock_requests`. All routes live in `routes/employer.php`. FKs point
> only at `users` - never at another stream's tables.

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

Verification (`verified` badge) is **admin-granted** (Stream D) - never
self-serviced. The opaque `embed_token` is **never** serialized here.

The profile also returns `company` (`{slug, name}`: the public company page the
employer's jobs are filed under, `null` until one exists) and `company_claim`
(`{status, company, email, email_confirmed, awaits_email}` or `null`): a request
to be linked to a company that was already listed. `awaits_email` is true while
the confirmation link sent to the work email has not been opened. How a claim
is proven and decided is in `WEBSITE.md` ("Company ownership").

`POST /api/employer/profile` takes two extra fields for that request:
`claim_company_id` (a listed company's id, or `null` for "mine is not listed")
and `claim_email` (the work email; the account email when left out). Without
`claim_company_id` in the body, a claim opens by itself when `company_name` is
exactly a listed company's name.

Linking a listed company (the picker on `/employer/dashboard`; `/recruit` has
the same flow in its own form):

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/employer/companies?q=` | Listed companies whose name contains `q` (2+ characters), busiest first, as `{id, name, label}`. With `exact=1`: only the company carrying exactly that name. |
| `GET` | `/api/employer/company-claim/outlook?company_id=&email=` | What a claim with that work email will take: `{outlook: instant\|review\|personal, text}`. |
| `POST` | `/api/employer/company-claim` | `{company_id, email?}`. Ask to be linked (needs a profile). Returns the profile. |
| `POST` | `/api/employer/company-claim/resend` | Email the confirmation link again. 3 per 10 minutes per employer profile (shared with `/recruit`), then `429`. |
| `DELETE` | `/api/employer/company-claim` | Withdraw the request ("This is not my company"). |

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

## 5. Contact unlock - the consent gate

**Employers never auto-receive candidate contact info (server-enforced).**

1. `POST /api/employer/contact-unlocks` `{ candidate_user_id, message? }` → creates a
   `pending` request and **notifies the candidate**. Nothing is revealed.
2. The candidate accepts/declines via §4.
3. Only while **accepted** does `candidate.contact` appear in the employer's
   `GET /api/employer/contact-unlocks` (and in the applications inbox).

Re-requesting the same candidate resets the request to `pending` (idempotent per
employer↔candidate pair).

---

## 6. §5.1 Embed Widget API

Employers list jobs here and drop a snippet on their own site to render their
live jobs. Every free embed shows a "Powered by" backlink → SEO fuel.

### Dashboard (employer)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/employer/embed` | Current token, resolved settings, and the public `embed_url`. |
| `POST` | `/api/employer/embed/token` | Generate **or rotate** the token (rotating instantly revokes the old one). |
| `DELETE` | `/api/employer/embed/token` | Revoke - the embed goes dark. |
| `PATCH` | `/api/employer/embed/settings` | `theme` (`auto\|light\|dark`), `max_jobs` (1–50), `hub`, `category`. |

`branding` is **not** editable here - Stream D (monetization) flips it off for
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

A plain `<script>` loader is enough - no iframe sizing issues:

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
