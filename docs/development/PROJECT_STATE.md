# Carpet Platform — Project State

Living document. Update after every completed phase / major milestone.

## Current Phase

- Phase 0 — Repository Audit & Architecture: **COMPLETED**
- Phase 1 — Infrastructure & Docker: **COMPLETED**
- Phase 2 — Backend Foundation: **NEXT** (not started)

## Phase 1 Checkpoint

```
PHASE: 1
STATUS: COMPLETED

COMPLETED:
- Docker Compose stack: nginx, app (PHP-FPM), postgres, redis, minio, queue,
  scheduler — all 7 services build, start, and report healthy.
- Laravel 12 backend in backend/ running on PHP 8.4.26 (spec: 8.3+), with
  pdo_pgsql, pgsql, redis, bcmath, intl, zip, gd, opcache, pcntl, exif.
- Environment configuration: root .env.example (infrastructure, single source
  of credentials) + backend/.env.example (Laravel); compose injects values
  into the PHP containers.
- Health checks on every service, health-gated startup order; GET /up checks
  PostgreSQL + Redis; `php artisan infra:check` end-to-end verification.
- Persistent named volumes (postgres_data, redis_data with AOF, minio_data)
  and a dedicated bridge network (carpet_network).
- README development setup, verification, and troubleshooting.
- Official decisions D1–D7 recorded in MASTER_ARCHITECTURE.md §8.
- Live verification performed on the final images:
  * Laravel reachable through nginx: GET /up -> 200
  * PostgreSQL 16.15 connected; stock migrations applied (3)
  * Redis: PING -> PONG; cache/session/queue all on Redis
  * Queue worker: probe job dispatched from `app`, processed by the separate
    `queue` container (confirmed in the worker's own log)
  * Scheduler: fresh heartbeat written by a newly created scheduler container
    (old key deleted first); ticks every minute (confirmed in its log)
  * MinIO: write/read/delete OK; bucket policy `private`; anonymous GET -> 403
  * Nginx: security headers present, version hidden, GET /.env -> 403
  * Failure detection: stopping Redis or PostgreSQL makes /up return 500;
    restarting restores 200
  * Persistence: markers in PostgreSQL, Redis and MinIO survived
    `docker compose down` + `up` (containers and network destroyed)
  * README's containerized `composer install` works from a clean checkout

SERVICES:
- nginx      nginx:1.27-alpine                          0.0.0.0:8080 -> 80   healthy
- app        carpet-platform/backend:local (PHP 8.4)    internal :9000        healthy
- queue      carpet-platform/backend:local              (queue:work)          healthy
- scheduler  carpet-platform/backend:local              (schedule:work)       healthy
- postgres   postgres:16-alpine                         127.0.0.1:5432        healthy
- redis      redis:7-alpine                             127.0.0.1:6379        healthy
- minio      bitnamilegacy/minio:2025.7.23-debian-12-r5 127.0.0.1:9000/9001   healthy

FILES CREATED:
- docker-compose.yml
- .env.example
- .dockerignore
- docker/php/Dockerfile
- docker/php/php.ini
- docker/nginx/conf.d/default.conf
- docker/redis/redis.conf
- backend/ (Laravel 12 skeleton, composer.lock, + league/flysystem-aws-s3-v3)
- backend/app/Support/Infrastructure/InfrastructureProbe.php
- backend/app/Listeners/CheckCriticalDependencies.php
- backend/app/Jobs/Infrastructure/RecordQueueHeartbeat.php
- backend/app/Console/Commands/InfrastructureCheck.php
- backend/tests/Feature/Infrastructure/HealthCheckTest.php
- backend/tests/Feature/Infrastructure/InfrastructureCheckCommandTest.php
- backend/tests/Feature/Infrastructure/TestEnvironmentIsolationTest.php

FILES MODIFIED:
- README.md (development setup, verification, troubleshooting)
- docs/architecture/MASTER_ARCHITECTURE.md (official decisions, §11 infra)
- docs/development/IMPLEMENTATION_PLAN.md (Phase 1 done, Phase 2 carry-overs)
- docs/development/PROJECT_STATE.md (this checkpoint)
- Laravel skeleton files customized: backend/composer.json (PHP ^8.4,
  platform pin 8.4.1), backend/phpunit.xml (test isolation),
  backend/routes/console.php (scheduler heartbeat), backend/.env.example,
  backend/.gitignore
- Removed placeholder .gitkeep files in backend/, docker/nginx/, docker/redis/

TESTS:
Passed: 11
Failed: 0
(11 automated tests / 23 assertions, identical results in the app container
on PHP 8.4.26 and on the host on PHP 8.4.19; Laravel Pint lint passes; the
DB-health test was mutation-checked — removing the DB check makes it fail.)

KNOWN ISSUES:
- MinIO image: upstream MinIO no longer publishes community images
  (minio/minio returns 404 on Docker Hub). The stack uses the last Bitnami
  build, frozen since 2025-08 (bitnamilegacy/minio, pinned). Acceptable for
  development only; needs an owner decision before long — options: keep it,
  build MinIO from source, or switch development storage to another
  S3-compatible server. The application only uses the S3 API, so any switch
  is configuration-only.
- Tests use in-memory SQLite. PostgreSQL numeric/constraint behaviour
  differs; decide on a PostgreSQL test database before Phase 3/6 (money).
- Laravel's stock `users` migration is applied to local development databases
  only; it will be reshaped for the role/phone model in Phase 2/3, before any
  shared or production database exists.
- The PHP image keeps -dev headers and bind-mounts code; production image
  optimisation is Phase 16.
- Verification-environment note (not a project issue): the Claude Code cloud
  sandbox intercepts TLS from inside containers, so image builds there need
  its CA trusted. Verification builds used an uncommitted copy of the
  Dockerfile with the CA injected; the committed Dockerfile is standard and
  identical otherwise. Its checkout is also root-owned, which produces a
  harmless `.phpunit.result.cache` permission warning in the container.

SECURITY NOTES:
- No secrets committed: .env files are git-ignored; example files contain
  placeholders only; Super Admin credentials come only from env (D7).
- PostgreSQL, Redis and MinIO are published on 127.0.0.1 only; only nginx
  listens on all interfaces.
- Object storage bucket is private; anonymous reads verified refused (403).
- PHP runs as non-root (uid 1000 by default, configurable); unused packages
  (supervisor, shadow) removed from the image.
- Nginx: server_tokens off, X-Content-Type-Options nosniff,
  X-Frame-Options DENY, dotfiles denied.
- The test suite is pinned to SQLite/array/sync/local even inside the
  containers, guarded by TestEnvironmentIsolationTest (this caught a real
  isolation bug during Phase 1 before any data was touched).
- Development-only weaknesses, to be addressed in Phase 16: Redis has no
  password; the backend uses MinIO root credentials (production must use a
  bucket-scoped key); no TLS.
- `.env.example` placeholder passwords must be changed in every real `.env`.

NEXT PHASE:
PHASE 2 — Backend Foundation
```

## Phase 0 Checkpoint (summary)

Repository audited (empty/greenfield). Created MASTER_ARCHITECTURE.md,
BUSINESS_RULES.md, DATABASE_DESIGN.md, IMPLEMENTATION_PLAN.md, this file,
and the root directory structure. Decisions D1–D7 proposed, then approved.

## Pending Tasks

- Phase 2 — Backend Foundation (see IMPLEMENTATION_PLAN.md, including the
  items carried over from Phase 1).
- Owner decision: long-term development object-storage image (see Known
  Issues).

## Important Decisions Log

- 2026-09-27: D1–D7 approved as official (MASTER_ARCHITECTURE.md §8).
- 2026-09-27: `customer_profiles` is factory-scoped, not global — deliberate
  deviation from the prompt's table list (DATABASE_DESIGN.md §11).
- 2026-09-27: Cash-basis profit definition proposed (BUSINESS_RULES.md §15);
  confirm before Phase 10.
- 2026-09-27: PHP runtime is 8.4 (spec: 8.3+) — Laravel 12's Symfony 8
  dependencies require PHP >= 8.4.1; Composer resolution pinned to the
  container's PHP via `config.platform.php`.
- 2026-09-27: Development object storage uses the frozen
  `bitnamilegacy/minio` image because upstream MinIO stopped publishing
  community images.
- 2026-09-27: One PHP image serves app, queue and scheduler (different
  commands, identical code and configuration).

## Database State

PostgreSQL 16 in Docker. Only Laravel's stock skeleton migrations exist
(users/password_reset_tokens/sessions, cache, jobs/job_batches/failed_jobs),
applied to local development databases. No domain schema yet (Phase 3).

## API State

No application API routes yet. Laravel's `GET /up` health route (with
PostgreSQL/Redis checks) is the only operational endpoint. `/api/v1` and
response conventions arrive in Phase 2.
