# Monetization, Admin & Trust API — Stream D

Modules 10, 12, 13 of the Zimbabwe Opportunities Platform. Every endpoint follows
the shared envelope, pagination, and error conventions in [API.md](API.md) — this
doc only covers Stream D's surface. All money is **integer minor units** with a
separate ISO-4217 `currency` (docs/API.md §2).

Kept separate from the shared `docs/API.md` (like `CANDIDATE_API.md`,
`JOBS_API.md`, …) so streams document their own surface without touching a shared file.

## Ownership & boundaries

Stream D **owns** these tables only: `payments`, `credits`, `featured_placements`,
`contact_access_purchases`, `ad_placements`, `moderation_queue`, `job_reports`,
`admin_actions`, `analytics_events`. It edits only `routes/monetization.php` and
`routes/admin.php` (never `api.php` or the `User` model).

It **references** other streams' rows **by value** (no FK, no schema change,
docs/BACKEND_PLAN.md §3): `job_posts` / `job_listings` (featured placements,
reports), `cv_templates` (premium templates), and Stream C's
`contact_unlock_requests` (the consent gate). Three cross-stream **row** writes
are performed through the owner's Eloquent model — never their schema — and are
deliberate Stream D responsibilities per the plan:

- `employer_profiles.verification_status` — admin employer approval.
- `job_posts.status` / `is_featured` — admin job approval + featuring.
- `employer_profiles.embed_settings.branding` — §5.1 white-label flip (the
  `EmployerProfile` model documents that "Stream D flips this").

---

## The manual payment-confirmation workflow (Module 10)

Zimbabwe lacks a reliable card rail, so every paid feature is human-confirmed:

1. **Payer submits** a payment (`POST /api/payments`) as `pending`, quoting a
   reference (bank transfer / mobile money / cash).
2. **Admin confirms** it (`POST /api/admin/payments/{id}/confirm`). Confirmation
   **fulfils** the purchase by `purpose`:

| purpose | fulfilment on confirm |
|---|---|
| `credit_topup` | grants `metadata.credits` credits to the payer |
| `featured_placement` | activates a `featured_placements` row + flips a direct post's `is_featured` |
| `contact_access` | activates the linked `contact_access_purchases` row (iff consent still stands) |
| `white_label` | flips the payer's embed `branding` flag off (§5.1) |
| `premium_template` · `paid_posting` · `cv_writing` · `ad_placement` | no side effect — the confirmed payment **is** the entitlement / order record |

Status is one-way: only a `pending` payment can be confirmed or rejected
(`INVALID_STATE` / 422 otherwise). Every admin decision is written to
`admin_actions`.

### Payer endpoints (auth: any role)

| Method | Path | Body | Returns |
|---|---|---|---|
| `GET` | `/api/payments` | — | the caller's own payments (paginated) |
| `POST` | `/api/payments` | `purpose`, `method`, `amount`, `reference?`, `currency?`, `payable_type?`, `payable_id?`, `metadata?` | `201` pending payment |
| `GET` | `/api/payments/{payment}` | — | one of the caller's payments (403 otherwise) |
| `GET` | `/api/me/premium-templates` | — | `cv_template` ids unlocked via confirmed payments |

### Admin payment endpoints (auth: admin)

| Method | Path | Body | Returns |
|---|---|---|---|
| `GET` | `/api/admin/payments?status=` | — | confirmation worklist |
| `POST` | `/api/admin/payments/{payment}/confirm` | `admin_note?` | confirmed + fulfilled |
| `POST` | `/api/admin/payments/{payment}/reject` | `admin_note?` | rejected |

---

## Employer credits (Module 10)

An append-only ledger; `balance_after` carries the running total. Spends are
transactional and can never overdraw (`INSUFFICIENT_CREDITS` / 422).

| Method | Path | Auth | Returns |
|---|---|---|---|
| `GET` | `/api/employer/credits` | employer | `{ balance }` |
| `GET` | `/api/employer/credits/ledger` | employer | ledger entries (paginated) |
| `POST` | `/api/admin/credits/grant` | admin | `{ user_id, amount, note? }` → new ledger entry |

Credits are earned by confirming a `credit_topup` payment or an admin grant, and
spent on featuring or contact access.

---

## Featured / sponsored placements (Module 10)

`featured_placements` is the source of truth for a paid promotion window over a
job (referenced by value). Two ways to buy:

- **Credits (instant):** `POST /api/employer/featured-placements` — employer
  features their **own** post (403 otherwise); debits credits and activates.
- **Payment:** a `featured_placement` payment, activated on admin confirm.

| Method | Path | Auth | Notes |
|---|---|---|---|
| `GET` | `/api/featured-placements?hub=` | public | currently-live placements only |
| `POST` | `/api/employer/featured-placements` | employer | `placeable_type`, `placeable_id`, `placement_type?`, `hub?`, `priority?` |
| `GET` | `/api/admin/featured-placements?status=` | admin | all placements |
| `POST` | `/api/admin/featured-placements` | admin | grant a complimentary placement (`days?`) |
| `POST` | `/api/admin/featured-placements/{id}/cancel` | admin | pull a placement |

---

## Contact-access purchases (Module 10 × Stream C consent)

The **paid** half of Stream C's consent gate. Contact is revealed only when
**both** gates are open: (1) the candidate accepted the Stream C
`contact_unlock_request` (**consent**) and (2) an active contact-access purchase
exists (**payment**). Paying never substitutes for consent — a purchase without
an accepted unlock returns `CONSENT_REQUIRED` (422). The reveal itself remains in
Stream C's resource.

| Method | Path | Auth | Body |
|---|---|---|---|
| `GET` | `/api/employer/contact-access` | employer | — |
| `POST` | `/api/employer/contact-access` | employer | `candidate_user_id`, `pay_with` (`credits`\|`payment`), `method?`, `reference?` |

`pay_with=credits` activates immediately; `pay_with=payment` returns a pending
payment + pending purchase that activates on admin confirmation.

---

## Ads, pricing & CV-writing lead (Module 10)

| Method | Path | Auth | Notes |
|---|---|---|---|
| `GET` | `/api/ad-placements?slot=&hub=` | public | live ads; hub-scoped + global inventory |
| `GET` | `/api/admin/ad-placements` | admin | all slots |
| `POST` | `/api/admin/ad-placements` | admin | create an AdSense/banner/house slot |
| `PATCH` | `/api/admin/ad-placements/{id}` | admin | edit |
| `DELETE` | `/api/admin/ad-placements/{id}` | admin | remove |
| `GET` | `/api/monetization/pricing` | public | price book (from `config/monetization.php`) |
| `POST` | `/api/cv-writing-leads` | public | lead capture → `cv_writing_lead` analytics event |

---

## Admin approvals (Module 12) — the Stream D DoD

| Method | Path | Returns |
|---|---|---|
| `GET` | `/api/admin/employers?status=pending` | employer approval worklist |
| `POST` | `/api/admin/employers/{employerProfile}/approve` | sets `verification_status=verified` |
| `POST` | `/api/admin/employers/{employerProfile}/reject` | sets `verification_status=rejected` |
| `GET` | `/api/admin/jobs?status=pending` | direct-post approval worklist |
| `POST` | `/api/admin/jobs/{jobPost}/approve` | `pending → live` (+ approved/published/expiry stamps) |
| `POST` | `/api/admin/jobs/{jobPost}/reject` | `pending → draft` |

An audited admin surface distinct from Stream C's own self-service transitions.

---

## Trust & Safety — reported jobs (Module 13)

| Method | Path | Auth | Notes |
|---|---|---|---|
| `POST` | `/api/job-reports` | public | `job_type` (`listing`\|`post`), `job_id`, `reason`, `details?`; also enqueues a moderation item |
| `GET` | `/api/admin/job-reports?status=` | admin | report worklist |
| `POST` | `/api/admin/job-reports/{jobReport}/review` | admin | `decision` (`action`\|`dismiss`), `note?` |

### Moderation queue (Module 12)

| Method | Path | Auth | Notes |
|---|---|---|---|
| `GET` | `/api/admin/moderation?status=&type=` | admin | ordered by priority |
| `POST` | `/api/admin/moderation/{moderationItem}/resolve` | admin | `decision` (`approve`\|`reject`), `notes?` |

---

## Analytics (Module 13) — hub-segmented

Every event carries the `hub` it happened in, so all metrics slice per hub.

| Method | Path | Auth | Notes |
|---|---|---|---|
| `POST` | `/api/analytics/events` | public | allow-listed `event_type` only (`job_view`, `search`, `application`, `cv_registration`, `cv_download`, `employer_registration`, `conversion`) |
| `GET` | `/api/admin/analytics?from=&to=&hub=` | admin | totals, `by_hub`, and per-`event_type` breakdown |

Server-side flows (CV-writing leads, etc.) write events directly via
`AnalyticsRecorder` and are not limited to the public allow-list.

---

## Error codes added by Stream D

| `error.code` | HTTP | When |
|---|---|---|
| `INSUFFICIENT_CREDITS` | 422 | a credit spend would overdraw the balance |
| `CONSENT_REQUIRED` | 422 | contact-access purchase without an accepted Stream C unlock |
| `INVALID_STATE` | 422 | confirming/rejecting a non-pending payment, or re-resolving a moderation item |
| `FORBIDDEN` | 403 | acting on a resource you don't own / wrong role |

## Config

`config/monetization.php` (a new, Stream-D-owned config file) holds the price
book, credit costs, and promotion durations. `GET /api/monetization/pricing`
exposes it. A persistent, admin-editable price book is a future enhancement
(would need its own owned table).
