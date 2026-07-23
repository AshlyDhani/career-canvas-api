# API Conventions — Career Canvas API

**Every stream follows these conventions.** They exist so the Cloudflare frontend can
consume any endpoint the same way, and so parallel sessions produce a consistent surface.
The shapes here are enforced in code by `App\Domains\Shared\Support\ApiResponse` and the
global exception handler in `bootstrap/app.php` — change them together.

---

## 1. Base URL & versioning

- All endpoints are prefixed with `/api` (applied by `RouteServiceProvider`).
- Auth uses **Sanctum personal-access tokens** sent as `Authorization: Bearer <token>`.
- There is no URL version segment yet. If we ever need v2, add it as a route prefix in a
  new domain file — never by mutating existing shapes.

## 2. Serialization rules

| Rule | Value |
|---|---|
| JSON key case | **`snake_case`** (e.g. `email_verified_at`, `token_type`) |
| Dates / times | **ISO-8601, UTC** (e.g. `2026-07-23T12:30:00.000000Z`) |
| Money | integer **minor units** + separate `currency` (ISO-4217), decided per-resource in Stream A/D |
| Booleans | real JSON booleans, never `0/1` or `"true"` |
| Empty values | `null` for “no value”, `[]`/`{}` for empty collections/objects |

Resources should emit dates via `->toISOString()` (see `UserResource`).

## 3. Success envelope

Every successful response is wrapped:

```json
{
  "success": true,
  "data": { "...": "..." },
  "meta": { "...": "..." }
}
```

- `data` holds the resource or collection. For a single resource it is an object; for a
  list it is an array.
- `meta` is **optional** and omitted when empty. It carries pagination and other
  non-payload info.

Build these with `ApiResponse::success($data, $meta, $status)`.

Example — `POST /api/auth/login` → `200`:

```json
{
  "success": true,
  "data": {
    "user": {
      "id": 1,
      "name": "Tanaka Moyo",
      "email": "tanaka@example.com",
      "role": "candidate",
      "email_verified_at": null,
      "created_at": "2026-07-23T12:30:00.000000Z",
      "updated_at": "2026-07-23T12:30:00.000000Z"
    },
    "token": "1|9f8c7b6a5e4d3c2b1a0f9e8d7c6b5a4e3d2c1b0a",
    "token_type": "Bearer"
  }
}
```

## 4. Error envelope

Every error (thrown or returned) is wrapped:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Human-readable summary.",
    "details": { "...": "..." }
  }
}
```

- `code` — stable, `SCREAMING_SNAKE_CASE`, safe for clients to branch on.
- `message` — human-readable; safe to surface to end users.
- `details` — **optional**, present for validation and debug info.

Build these with `ApiResponse::error($code, $message, $details, $status)`, or just throw —
the global handler maps common exceptions:

| Exception | HTTP | `error.code` |
|---|---|---|
| `ValidationException` | 422 | `VALIDATION_ERROR` |
| `AuthenticationException` | 401 | `UNAUTHENTICATED` |
| `AuthorizationException` | 403 | `FORBIDDEN` |
| `ModelNotFoundException` / `NotFoundHttpException` | 404 | `NOT_FOUND` |
| other `HttpException` | its status | `HTTP_ERROR` |
| anything else | 500 | `SERVER_ERROR` |

In `APP_DEBUG=true`, `SERVER_ERROR` includes `details.exception`; in production it is hidden.

## 5. Validation errors (422)

`details` mirrors Laravel's field→messages map:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The email field is required.",
    "details": {
      "email": ["The email field is required."],
      "password": ["The password field must be at least 8 characters."]
    }
  }
}
```

## 6. Pagination

List endpoints paginate with Laravel's length-aware paginator. Return the items in `data`
and pagination in `meta.pagination`:

```json
{
  "success": true,
  "data": [ { "...": "..." } ],
  "meta": {
    "pagination": {
      "current_page": 1,
      "per_page": 15,
      "total": 128,
      "last_page": 9,
      "from": 1,
      "to": 15
    }
  }
}
```

Build with `ApiResponse::paginated($paginator, $items)`. Query params: `?page=` and
`?per_page=` (cap `per_page` per resource; default 15).

## 7. Auth endpoints (Session 0 / Shared)

| Method | Path | Auth | Body | Returns |
|---|---|---|---|---|
| `POST` | `/api/auth/register` | none | `name`, `email`, `password`, `password_confirmation`, `role?` (`candidate\|employer`) | `201` user + token |
| `POST` | `/api/auth/login` | none | `email`, `password`, `device_name?` | `200` user + token |
| `GET`  | `/api/me` | Bearer | — | `200` user |
| `POST` | `/api/auth/logout` | Bearer | — | `200`, current token revoked |

- `role` at registration is limited to `candidate` and `employer`; `admin` is granted
  server-side only.
- Register and login are rate-limited (`throttle:6,1`).
- `role` is one of `candidate | employer | admin` (see `App\Domains\Shared\Enums\Role`).

### Quick start

```bash
# Register
curl -sX POST http://localhost:8000/api/auth/register \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"name":"Tanaka Moyo","email":"tanaka@example.com","password":"Password123!","password_confirmation":"Password123!"}'

# Login (grab .data.token)
curl -sX POST http://localhost:8000/api/auth/login \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"tanaka@example.com","password":"Password123!"}'

# Me
curl -s http://localhost:8000/api/me \
  -H 'Accept: application/json' -H 'Authorization: Bearer <TOKEN>'
```

## 8. Content type

- Send `Accept: application/json` on every request so errors return JSON, not HTML.
- Send `Content-Type: application/json` for request bodies.

## 9. CORS

Configured in `config/cors.php`, driven by `CORS_ALLOWED_ORIGINS` (comma-separated) in
`.env`. Bearer-token auth means `supports_credentials` is `false`.
