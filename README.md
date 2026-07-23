# Career Canvas API

Headless **Laravel 11** API for the Zimbabwe Opportunities Platform (jobs across the
Zimbabwe, Cruise-ship, and Remote hubs). The frontend runs separately on Cloudflare and
consumes this API over HTTPS with Bearer tokens.

- **Framework:** Laravel 11 (API-only) · **PHP:** 8.2+ (CI runs 8.3)
- **Database:** PostgreSQL · **Auth:** Sanctum personal-access tokens (`Authorization: Bearer`)
- **Structure:** modular monolith — one codebase, per-domain folders + route files so
  multiple people build in parallel without collisions.

> **Read first:** [`docs/BACKEND_PLAN.md`](docs/BACKEND_PLAN.md) (coordination source of truth)
> and [`docs/API.md`](docs/API.md) (response envelope, pagination, error shapes).

---

## Requirements

- PHP **8.2+** with `pdo_pgsql`
- Composer 2
- PostgreSQL 14+

## Setup

```bash
# 1. Install dependencies
composer install

# 2. Environment
cp .env.example .env
php artisan key:generate

# 3. Point .env at your Postgres and create the database
#    DB_DATABASE=career_canvas  DB_USERNAME=...  DB_PASSWORD=...
createdb career_canvas          # or: CREATE DATABASE career_canvas;

# 4. Migrate (+ optional demo accounts)
php artisan migrate
php artisan db:seed              # demo admin / candidate / employer, password: "password"

# 5. Serve
php artisan serve                # http://localhost:8000
```

## Verify the auth flow (Definition of Done)

```bash
# Register → returns { data: { user, token } }
curl -sX POST http://localhost:8000/api/auth/register \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"name":"Tanaka Moyo","email":"tanaka@example.com","password":"Password123!","password_confirmation":"Password123!"}'

# Login → grab data.token
curl -sX POST http://localhost:8000/api/auth/login \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"tanaka@example.com","password":"Password123!"}'

# Authenticated identity
curl -s http://localhost:8000/api/me \
  -H 'Accept: application/json' -H 'Authorization: Bearer <TOKEN>'
```

## Tests

```bash
php artisan test        # Pest; uses in-memory SQLite by default (no external DB needed)
```

CI (`.github/workflows/ci.yml`) installs, migrates, and runs the same suite against a real
**PostgreSQL** service on every push / PR to `main`.

## Project layout

```
app/
  Domains/                # one folder per stream (§4 of the plan)
    Jobs/  Candidate/  Employer/  Seo/  Monetization/  Admin/
    Shared/               # Session 0: auth, enums, ApiResponse, base Controller
      Enums/Role.php
      Http/Controllers/AuthController.php
      Http/Requests/  Http/Resources/  Support/ApiResponse.php
  Models/User.php         # owned by Session 0 — everyone FKs to users, nobody alters it
  Providers/RouteServiceProvider.php   # loads routes/<domain>.php
routes/
  api.php                 # intentionally empty (no-op loader — do not edit)
  auth.php                # Session 0 auth routes
  jobs.php candidate.php employer.php seo.php monetization.php admin.php   # per-stream stubs
docs/
  BACKEND_PLAN.md  API.md
```

## Working in parallel

Each stream owns only its tables and its `routes/<domain>.php` (see plan §3 & §5). Never
edit `routes/api.php`, another stream's tables, or the `User` model. Add a new domain by
appending its slug to `RouteServiceProvider::$domains` and creating `routes/<slug>.php`.
