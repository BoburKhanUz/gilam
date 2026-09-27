# Carpet Platform

Multi-tenant SaaS platform for carpet-washing factories: a Customer mobile
app, an Organization (owner/employee) mobile app, a Super Admin web app, and
a Laravel REST API that is the single source of truth for all business
logic, pricing, and financial calculations.

## Status

Greenfield project. Phase 0 (Repository Audit & Architecture) and Phase 1
(Infrastructure & Docker) are complete — see
`docs/development/PROJECT_STATE.md` for current phase and
`docs/development/IMPLEMENTATION_PLAN.md` for the full phase-by-phase plan.
Phase 2 (Backend Foundation: auth, roles, policies) is next; no application
business logic exists yet — the backend is currently the stock Laravel 12
skeleton wired to Postgres/Redis/MinIO.

## Repository Layout

```
carpet-platform/ (this repo)
├── docker/                     # nginx, php, postgres, redis configs
├── backend/                    # Laravel 12 REST API (source of truth)
├── frontend/                   # Next.js Super Admin web app
├── mobile-app-customer/        # Flutter customer app
├── mobile-app-organization/    # Flutter owner/employee app
└── docs/
    ├── architecture/           # MASTER_ARCHITECTURE.md
    ├── business/                # BUSINESS_RULES.md
    ├── database/                 # DATABASE_DESIGN.md
    ├── api/                       # OpenAPI/endpoint docs (added per phase)
    └── development/                # IMPLEMENTATION_PLAN.md, PROJECT_STATE.md
```

## Where to Start Reading

1. `docs/architecture/MASTER_ARCHITECTURE.md` — system design, tech stack,
   multi-tenancy model, open decisions requiring confirmation.
2. `docs/business/BUSINESS_RULES.md` — pricing, money handling, order
   lifecycle, subscription rules.
3. `docs/database/DATABASE_DESIGN.md` — proposed schema.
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
   `backend/storage` and `backend/bootstrap/cache`. Leave
   `SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD` blank until Phase 3, when
   you'll set them before running the database seeder — see decision D7 in
   `docs/architecture/MASTER_ARCHITECTURE.md`.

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

4. **Run database migrations:**
   ```bash
   docker compose exec app php artisan migrate
   ```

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

6. **Run backend tests:**
   ```bash
   docker compose exec app php artisan test
   ```
   Tests always use an in-memory SQLite database and array cache/sync queue,
   even inside the container (`phpunit.xml` forces this), so they never
   touch your development data.

### Common commands

```bash
docker compose logs -f app        # tail backend logs
docker compose exec app bash      # shell into the PHP container
docker compose exec app php artisan tinker
docker compose down                # stop everything
docker compose down -v             # stop and wipe volumes (destroys DB/MinIO data)
```

### Notes

- The backend source in `backend/` is bind-mounted into the `app`, `queue`,
  and `scheduler` containers, so code changes are picked up without
  rebuilding the image — only changes to `docker/php/Dockerfile` or PHP
  extensions require `docker compose build app`.
- Database, Redis, and object-storage credentials live only in the
  repo-root `.env` (git-ignored); `docker-compose.yml` injects them into the
  containers as environment variables, which take precedence over
  `backend/.env` at runtime.
- The PHP version is pinned in two places that must stay in sync:
  `PHP_VERSION` in `docker/php/Dockerfile` and `config.platform.php` in
  `backend/composer.json`. The latter makes Composer resolve dependencies
  for the container's PHP, no matter which PHP version runs Composer.
- **"Permission denied" / HTTP 500 mentioning `tempnam()`:** the container
  user can't write to `backend/storage`. Set `HOST_UID`/`HOST_GID` in `.env`
  and run `docker compose build app`, or fix ownership with
  `sudo chown -R $(id -u):$(id -g) backend/storage backend/bootstrap/cache`.
