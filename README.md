# Carpet Platform

Multi-tenant SaaS platform for carpet-washing factories: a Customer mobile
app, an Organization (owner/employee) mobile app, a Super Admin web app, and
a Laravel REST API that is the single source of truth for all business
logic, pricing, and financial calculations.

## Status

Phases 0–15 are complete; Phase 16 (production readiness) is in progress —
the production stack, backups, monitoring and deployment are in place
(see [Production](#production)). Phases 0–6: architecture, Docker infrastructure, the API
foundation (authentication, roles, permissions, API conventions), the
domain database (factories, employees, customers, services and price
history, orders with items/measurements/status history, payments, expenses,
subscriptions) with tenant isolation enforced in the database and the ORM,
and the Factory Management API (Super Admin factory/owner management,
factory profile/settings/working hours, owner-only employee management with
explicit permission grants, services and price history, factory customers,
dashboard, audit log, public directory with nearby search), and Customer
Management (customer app profile, avatar, address book and order history;
factory-side customer statistics, blocking and indexed search), and the
Pricing & Calculation Engine (one canonical integer-UZS engine: estimates,
final calculations, minimum order, discounts, overpayment credit,
immutable price snapshots; public estimate and staff previews), and Order
Management (customer and manual orders, the full status workflow with
final-price confirmation, measurements, payments, immutable history).
The Customer Mobile App (Phase 8, `mobile-app-customer/`, Flutter,
Uzbek + Russian) covers sign-up, factory discovery, live estimates,
ordering, tracking, final-price confirmation and payment state — see
`docs/mobile/README.md`. The Organization Mobile App (Phase 9,
`mobile-app-organization/`) gives factory owners and employees their work
queue, the order workflow (acceptance, measurement, final price, payments),
customers, prices, staff and settings — each screen and action by
permission — see `docs/mobile/organization/README.md`. Phase 10 added
finance and analytics (report periods, expenses, refunds, dashboards),
Phase 11 SaaS subscriptions (plans, entitlements, the manual subscription
ledger, Excel exports). The Super Admin Web App (Phase 12, `frontend/`,
Next.js 16) manages factories and their owners, plans, factory
subscriptions and subscription payments, with a platform dashboard and
audit log — see `docs/web/super-admin/README.md`. See
`docs/development/PROJECT_STATE.md` and
`docs/development/IMPLEMENTATION_PLAN.md`.

## Repository Layout

```
carpet-platform/ (this repo)
├── docker/                     # development configs; production images (php, nginx, caddy, ops)
├── deploy/                     # deploy.sh / dc.sh for the server; CI smoke test and image scan
├── docker-compose.prod.yml     # the production stack (docs/operations/)
├── backend/                    # Laravel 12 REST API (source of truth)
├── frontend/                   # Next.js Super Admin web app (Phase 12; docs/web/super-admin/)
├── mobile-app-customer/        # Flutter customer app (Phase 8; docs/mobile/)
├── mobile-app-organization/    # Flutter owner/employee app (Phase 9; docs/mobile/organization/)
├── mobile-packages/            # carpet_mobile_core: client core shared by both apps
└── docs/
    ├── architecture/           # MASTER_ARCHITECTURE.md, AUTHENTICATION.md
    ├── business/                # BUSINESS_RULES.md
    ├── database/                 # DATABASE_DESIGN.md
    ├── api/                       # README.md (conventions), openapi.yaml, v1/*.md
    ├── mobile/                    # the two Flutter apps
    ├── web/super-admin/           # the Super Admin web app (run, screens, tests)
    ├── operations/                 # production: deployment, backups, monitoring, runbook
    └── development/                # IMPLEMENTATION_PLAN.md, PROJECT_STATE.md
```

## Where to Start Reading

1. `docs/architecture/MASTER_ARCHITECTURE.md` — system design, tech stack,
   multi-tenancy model, official decisions D1–D7.
   `docs/architecture/AUTHENTICATION.md` — users, roles, permissions,
   tenant context.
2. `docs/business/BUSINESS_RULES.md` — pricing, money handling, order
   lifecycle, subscription rules.
3. `docs/database/DATABASE_DESIGN.md` — schema (implemented + planned).
   `docs/api/README.md` — API conventions; `docs/api/openapi.yaml` — contract.
4. `docs/development/IMPLEMENTATION_PLAN.md` — phase-by-phase plan and gates.
5. `docs/development/PROJECT_STATE.md` — current status, checkpoints,
   pending decisions.

## Setup (Development)

Prerequisites: Docker Engine + Docker Compose v2.

1. **Copy environment files.**
   ```bash
   cp .env.example .env
   cp backend/.env.example backend/.env
   ```
   Edit `.env` (repo root) and set real values for `POSTGRES_PASSWORD` and
   `MINIO_ROOT_PASSWORD` at minimum. On Linux, set `HOST_UID` / `HOST_GID`
   to the output of `id -u` / `id -g` so the containers can write to
   `backend/storage` and `backend/bootstrap/cache`. To get an initial Super
   Admin, set `SUPER_ADMIN_EMAIL` and a strong `SUPER_ADMIN_PASSWORD` (12+
   characters, upper/lower case, numbers, symbols) before step 4, and remove
   the password from `.env` afterwards — see decision D7.

2. **Install PHP dependencies and generate the app key** (one-time, or after
   `composer.json` changes). This runs against `backend/` using your host's
   PHP/Composer if available:
   ```bash
   cd backend && composer install && php artisan key:generate && cd ..
   ```
   If you don't have PHP/Composer installed locally, run it inside a
   throwaway container instead:
   ```bash
   docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/backend:/app" -w /app composer:2 install
   docker compose run --rm --no-deps app php artisan key:generate
   ```

3. **Build and start everything:**
   ```bash
   docker compose build
   docker compose up -d
   ```
   This brings up: `nginx` (reverse proxy, port `8080` by default), `app`
   (PHP-FPM 8.4, running Laravel), `postgres`, `redis`, `minio`
   (S3-compatible storage; creates the app's private bucket on first start),
   `queue` (queue worker), and `scheduler` (`php artisan schedule:work`).

4. **Create the database schema and seed catalogs (+ Super Admin):**
   ```bash
   docker compose exec app php artisan migrate --seed
   ```
   Seeding is idempotent: it syncs the roles/permissions catalogs and creates
   the Super Admin only if that email doesn't exist yet (an existing account
   is never modified). Without `SUPER_ADMIN_EMAIL` the Super Admin step is
   skipped with a warning.

   *Upgrading a Phase 1 database:* Phase 2 reshaped the stock `users`
   migration (announced in Phase 1, before any shared database existed), so
   run `docker compose exec app php artisan migrate:fresh --seed` once. From
   Phase 2 on, migrations are append-only.

5. **Verify:**
   - Container health: `docker compose ps` — every service should be
     `healthy`.
   - `curl http://localhost:8080/up` → HTTP 200. This health endpoint also
     checks PostgreSQL and Redis, so it returns 500 if either is down.
   - End-to-end infrastructure check (database, Redis, a real queue job
     round trip, scheduler heartbeat, storage write/read/delete, and that
     the bucket refuses anonymous reads):
     ```bash
     docker compose exec app php artisan infra:check
     ```
     The scheduler records its first heartbeat within a minute of starting,
     so run this at least a minute after `docker compose up`.
   - MinIO console: `http://localhost:9001` (login with
     `MINIO_ROOT_USER` / `MINIO_ROOT_PASSWORD` from `.env`).

6. **Run backend tests** (PostgreSQL, like production):
   ```bash
   docker compose exec app php artisan test
   ```
   Tests run against a separate **`carpet_platform_test`** database, created
   automatically when the postgres volume is first initialised
   (`docker/postgres/initdb/`). With a volume from before Phase 3, create it
   once:
   ```bash
   docker compose exec postgres createdb -U carpet_platform carpet_platform_test
   ```
   The suite refuses to start unless the database name ends in `_test`, so
   it can never touch your development database.

7. **Optional — demo data** (local only): set `DEMO_USER_PASSWORD` in `.env`,
   then
   ```bash
   docker compose up -d   # picks up the variable
   docker compose exec app php artisan db:seed --class=DemoDataSeeder
   ```
   Creates a demo factory (owner, three employees with different
   permissions), a customer, services with prices, two orders and expenses.
   All demo accounts use your `DEMO_USER_PASSWORD`; logins are listed in
   `backend/database/seeders/DemoDataSeeder.php`.

### Super Admin web app (optional)

```bash
# once, in the repo-root .env:
#   ADMIN_WEB_SESSION_SECRET=<output of: openssl rand -base64 48>
docker compose --profile web up -d --build
```

Open `http://localhost:3000` (`FRONTEND_PORT`) and sign in with the Super
Admin account (`SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD` above). Other
roles are refused. Without the `web` profile the stack is the 7 core
services. Local development, tests and configuration:
`docs/web/super-admin/README.md`.

### Common commands

```bash
docker compose logs -f app        # tail backend logs
docker compose exec app bash      # shell into the PHP container
docker compose exec app php artisan tinker
docker compose down                # stop everything
docker compose down -v             # stop and wipe volumes (destroys DB/MinIO data)
```

### Continuous integration

`.github/workflows/ci.yml` (Phase 15) runs on every push and pull request,
with no secrets:

| Job | What |
|---|---|
| Backend | the Docker image and services of this compose file; Pint; `composer audit` of the production dependencies; migrations + seeders on a fresh database; the full PHPUnit suite (security matrix, OpenAPI document and real-response contract, docs sync, idempotency concurrency, storage / Redis outages, transaction rollback, list edge cases); the security, contract and idempotency tests again in random order |
| Web | ESLint, TypeScript, Vitest, `npm audit` of the production dependencies, `next build` |
| Web end-to-end | `npm run e2e` — Playwright against a throwaway database (`frontend/e2e/run-isolated.sh`) |
| Flutter | `flutter analyze`, `dart format`, `flutter test` for `carpet_mobile_core` and both apps |
| Android | debug APK of both apps; the release build must **refuse** to run without release signing |
| Production stack | `deploy/ci/smoke-test.sh` — builds the production images and starts `docker-compose.prod.yml` (TLS edge, headers, exposure, maintenance mode, heartbeat, backup → restore, disaster restore); `deploy/ci/scan-images.sh` — Trivy scan of the images |
| Security mutation | nightly and on demand: `php backend/tests/Mutation/run.php` — every mutant of the security-critical code (Phase 14 controls, idempotency, storage / dependency outages) must make its tests fail |

Run the mutation check locally on a clean checkout with
`docker compose exec app php tests/Mutation/run.php [ID ...]` (it restores
every file, also after an interrupted run; the container user must be able
to write the checkout — see `HOST_UID` below).

### Notes

- The backend source in `backend/` is bind-mounted into the `app`, `queue`,
  and `scheduler` containers, so code changes are picked up without
  rebuilding the image — only changes to `docker/php/Dockerfile` or PHP
  extensions require `docker compose build app`.
- Database, Redis, and object-storage credentials live only in the
  repo-root `.env` (git-ignored); `docker-compose.yml` injects them into the
  containers as environment variables, which take precedence over
  `backend/.env` at runtime.
- The PHP version is pinned in three places that must stay in sync:
  `PHP_VERSION` in `docker/php/Dockerfile`, the `FROM` line of
  `docker/php/Dockerfile.prod`, and `config.platform.php` in
  `backend/composer.json`. The latter makes Composer resolve dependencies
  for the container's PHP, no matter which PHP version runs Composer.
- **"Permission denied" / HTTP 500 mentioning `tempnam()`:** the container
  user can't write to `backend/storage`. Set `HOST_UID`/`HOST_GID` in `.env`
  and run `docker compose build app`, or fix ownership with
  `sudo chown -R $(id -u):$(id -g) backend/storage backend/bootstrap/cache`.

## Production

One Linux server with Docker runs `docker-compose.prod.yml`: Caddy (HTTPS
with Let's Encrypt, HSTS) in front of nginx and PHP-FPM, the queue worker,
the scheduler, the Super Admin web, PostgreSQL, Redis and an `ops`
container for encrypted off-host backups, restore drills, disk checks and
Telegram alerts. Media live in S3-compatible storage outside the server.

| | |
|---|---|
| Release | a tag `vX.Y.Z` on `main` → "Release images" builds, smoke-tests and scans the images, then pushes them to `ghcr.io/boburkhanuz/gilam/*` |
| Deploy | "Deploy" workflow (staging, or production after approval) → `deploy/deploy.sh` on the server: backup, migrate, restart, verify |
| Settings | `.env.production` on the server, from [`.env.production.example`](.env.production.example); never in git |
| Documentation | [`docs/operations/`](docs/operations/README.md): deployment, backup and restore, monitoring, runbook |

Decisions: [`docs/architecture/PHASE_16_PRODUCTION_AUDIT.md`](docs/architecture/PHASE_16_PRODUCTION_AUDIT.md) §8.
