# Candidate API — Stream B (Modules 3, 4, 5)

Endpoints for the candidate experience: profile, CV builder + ATS PDF export,
private document storage, saved jobs, the application tracker, and per-hub job
alerts. Every response uses the shared envelope and conventions in
[`docs/API.md`](API.md). All paths are prefixed with `/api`.

> **Owned tables (Stream B):** `candidate_profiles`, `cvs`, `cv_sections`,
> `cv_templates`, `documents`, `saved_jobs`, `applications_tracker`, `job_alerts`.
> A referenced job is polymorphic `(job_source, job_id)` — `job_source` is
> `listing` (Stream A `job_listings`, aggregated) or `post` (Stream C `job_posts`,
> direct employer posts). Referenced by value only, no cross-stream FK. `hub`
> likewise references Stream A's fixed hubs by value.

## Auth & roles

- All endpoints require `Authorization: Bearer <token>` (Sanctum).
- Everything except the CV **preview** additionally requires the `candidate`
  role (enforced by `EnsureCandidate`). A non-candidate gets `403 FORBIDDEN`.
- `GET /api/candidate/cvs/{cv}/preview` is role-agnostic (an employer viewing a
  consenting candidate, or the owner). Visibility masking is enforced regardless.

## Consent model (consent-critical)

Contact details (`name`, `email`, `phone`, `whatsapp`) are stored on
`candidate_profiles` but are hidden from default serialization and are returned
**only** by the owner's own `GET /api/candidate/profile`. They are **never**
serialized in any public/anonymous response — including the CV preview, for any
visibility. Releasing contact is Stream C's contact-unlock flow, not this API.

CV visibility:

| Visibility  | Non-owner preview | Name shown | Contact shown |
|-------------|-------------------|------------|---------------|
| `visible`   | yes               | yes        | never (here)  |
| `anonymous` | yes (ref handle)  | no         | never         |
| `hidden`    | `404`             | —          | —             |

## Profile (Module 3)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/candidate/profile` | Owner profile incl. private `contact` block. Auto-creates an empty profile. |
| `PUT` | `/candidate/profile` | Upsert. Body may include a nested `contact: { name, email, phone, whatsapp }`. |

## CV builder + templates (Module 4)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/candidate/cv-templates` | Active ATS templates (`ats-classic`, `ats-modern`, `ats-minimal`). |
| `GET` | `/candidate/cvs` | Owner's CVs. |
| `POST` | `/candidate/cvs` | `title`, `template_id` **or** `template_key`, `visibility?`, `is_primary?`. |
| `GET` | `/candidate/cvs/{cv}` | Owner CV incl. ordered sections. |
| `PUT` | `/candidate/cvs/{cv}` | Update title/template/visibility/is_primary. |
| `DELETE` | `/candidate/cvs/{cv}` | |
| `GET` | `/candidate/cvs/{cv}/preview` | Visibility-aware public projection (see table above). |
| `GET` | `/candidate/cvs/{cv}/download` | **Owner-only PDF** (`application/pdf`), rendered from the CV's template. |
| `POST` | `/candidate/cvs/{cv}/sections` | `type`, `heading?`, `content?` (JSON), `sort_order?`. |
| `PUT` | `/candidate/cvs/{cv}/sections/reorder` | `section_ids: [..]` in the new order. |
| `PUT` | `/candidate/cvs/{cv}/sections/{section}` | |
| `DELETE` | `/candidate/cvs/{cv}/sections/{section}` | |

Section `content` is flexible JSON keyed by `type`:
`summary` → `{ text }`; `skills`/`languages` → `{ items: [string] }`; everything
else → `{ items: [{ title, subtitle|company|institution, period|start/end, location, text, bullets: [] }] }`.

At most one CV per candidate is `is_primary`; setting one demotes the rest.

## Documents — private disk (Module 3)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/candidate/documents` | Owner's documents (metadata only; no disk path). |
| `POST` | `/candidate/documents` | multipart `file` (pdf/doc/docx/jpg/png, ≤10 MB), `type?`. Stored on the private `local` disk. |
| `GET` | `/candidate/documents/{document}/download` | Owner-only binary stream. |
| `DELETE` | `/candidate/documents/{document}` | Removes the row and the file. |

## Saved jobs (Module 5)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/candidate/saved-jobs?hub=&job_source=` | Optional hub / source filter. |
| `POST` | `/candidate/saved-jobs` | `job_id`, `hub`, `job_source?` (`listing`\|`post`, default `listing`), optional snapshot (`job_title`, `company_name`, `location`). Idempotent per `(user, job_source, job)`. |
| `DELETE` | `/candidate/saved-jobs/{savedJob}` | |

## Application tracker (Module 5)

Pipeline: `saved → applied → interview → offer → rejected`.
Moving out of `saved` stamps `applied_at` automatically (once).

| Method | Path | Notes |
|---|---|---|
| `GET` | `/candidate/applications?status=&hub=` | |
| `POST` | `/candidate/applications` | `job_title` required; `job_source?`, `job_id?` (both null ⇒ off-platform), `hub?`, `status?`, snapshot + `notes?`, `applied_at?`. |
| `PUT` | `/candidate/applications/{application}` | Change status / edit. |
| `DELETE` | `/candidate/applications/{application}` | |

## Job alerts (Module 5)

| Method | Path | Notes |
|---|---|---|
| `GET` | `/candidate/job-alerts` | |
| `POST` | `/candidate/job-alerts` | `hub`, `keywords?`, `filters?` (JSON), `frequency?` (`instant\|daily\|weekly`), `is_active?`. |
| `PUT` | `/candidate/job-alerts/{alert}` | |
| `DELETE` | `/candidate/job-alerts/{alert}` | |

Alert **delivery** (email) is a scheduled worker job (blueprint §7) built on this
storage; this stream owns the CRUD surface only.

## Hubs

`hub` is validated against the three fixed platform hubs: `zimbabwe`,
`cruise-ship`, `remote` (Stream A owns the canonical `hubs` table).
