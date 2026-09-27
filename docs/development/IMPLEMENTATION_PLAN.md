# Carpet Platform — Implementation Plan

This plan governs execution order. No phase begins implementation before its
predecessor's gate (§79.10 of the master prompt) is satisfied. Every phase
follows: ANALYZE → PLAN → IMPLEMENT → TEST → FIX → VERIFY → DOCUMENT →
CHECKPOINT → NEXT PHASE.

## Phase Gate (applies to every phase below)

A phase may proceed to the next only when:
- [ ] Implementation completed
- [ ] Relevant automated tests pass
- [ ] No critical errors
- [ ] Authorization verified
- [ ] Tenant isolation verified (where applicable)
- [ ] Documentation updated (this plan + relevant docs/ files)
- [ ] Database state consistent (no unresolved destructive migrations)
- [ ] API functional (where applicable)
- [ ] Existing functionality still works
- [ ] Checkpoint report written to `docs/development/PROJECT_STATE.md`

## Checkpoint Report Format

```
PHASE: X
STATUS: COMPLETED / BLOCKED
COMPLETED: ...
FILES CREATED: ...
FILES MODIFIED: ...
DATABASE CHANGES: ...
API CHANGES: ...
TESTS: Passed: X / Failed: X
KNOWN ISSUES: ...
SECURITY NOTES: ...
NEXT PHASE: ...
```

## PHASE 0 — Repository Audit & Architecture — STATUS: COMPLETED

- Audited repository: empty, greenfield, zero prior work to preserve.
- Produced: this file, `MASTER_ARCHITECTURE.md`, `BUSINESS_RULES.md`,
  `DATABASE_DESIGN.md`, `PROJECT_STATE.md`.
- Scaffolded root directories: `docker/`, `backend/`, `frontend/`,
  `mobile-app-customer/`, `mobile-app-organization/`, `docs/{architecture,
  database,api,business,development}`.
- Open decisions D1–D7 recorded in `MASTER_ARCHITECTURE.md` §8, flagged for
  confirmation rather than silently assumed, per the prompt's ambiguity rule.

## PHASE 1 — Infrastructure & Docker — STATUS: COMPLETED

Delivered:
1. Root `docker-compose.yml`: nginx, app (PHP-FPM), postgres, redis, minio,
   queue worker, scheduler; bridge network `carpet_network`; named volumes
   `postgres_data`, `redis_data`, `minio_data`; healthchecks on every service
   with health-gated startup ordering.
2. `docker/php/Dockerfile` (PHP 8.4-fpm-alpine + pdo_pgsql, pgsql, redis,
   bcmath, intl, zip, gd, opcache, pcntl, exif; non-root user with
   configurable uid/gid), `docker/php/php.ini`, `docker/nginx/conf.d/`,
   `docker/redis/redis.conf`, whitelist `.dockerignore`.
3. Root `.env.example` (infrastructure) and `backend/.env.example` (Laravel).
4. Laravel 12 skeleton in `backend/` + `league/flysystem-aws-s3-v3`.
5. Health: `/up` checks PostgreSQL + Redis (`DiagnosingHealth` listener);
   `php artisan infra:check` for end-to-end verification; scheduler
   heartbeat task.
6. Test isolation: `phpunit.xml` pins testing services in `$_SERVER` and env,
   guarded by `TestEnvironmentIsolationTest`.
7. README development setup, verification and troubleshooting.

Verified: see the Phase 1 checkpoint in `PROJECT_STATE.md`.

## PHASE 2 — Backend Foundation

Tasks: API versioning skeleton (`/api/v1`), Sanctum auth, roles/permissions
tables + policies, base API response conventions (success/error envelope),
exception handler mapping to that envelope, structured logging, PHPUnit/Pest
test scaffolding, CI-ready test command.
Carried over from Phase 1:
- Decide whether the test suite (at least for DB-sensitive tests) runs on a
  dedicated PostgreSQL test database instead of in-memory SQLite, since
  numeric/money and constraint behaviour differs between the two. Needed
  before Phase 3/6.
- Trim the web/Vite front-end scaffolding Laravel ships by default
  (`package.json`, `vite.config.js`, welcome view) — the backend is API-only.
- The stock Laravel `users` migration has been applied only to local
  development databases; it will be reshaped for the role/phone model in
  Phase 2/3 before any shared or production database exists.
Verify: register/login/logout/me work for CUSTOMER; Factory Owner/Employee/
Super Admin creation endpoints are rejected for public/self-registration;
authorization tests exist and pass.

## PHASE 3 — Database & Domain Model

Tasks: implement migrations per `DATABASE_DESIGN.md` for factories, users,
employees, customers, locations, services, carpet types, pricing, orders,
payments, expenses, subscriptions, notifications, audit logs. Model
relationships + global tenant scope trait. Seeders per Phase-0 plan (see
`PROJECT_STATE.md` for seed data scope).
Verify: `migrate:fresh --seed` runs cleanly; model relationship tests pass;
tenant-scope trait unit-tested on at least one model.
Gate note: requires D1 (tenant model) and D2 (money precision) confirmed.

## PHASE 4 — Factory Management

Tasks: factory creation (Super Admin only), owner assignment, factory
profile CRUD, working hours, location, settings — all Owner/Super-Admin
scoped with policies.
Verify: Owner cannot edit another factory; Super Admin can manage any
factory; audit log entries created on factory/owner creation.

## PHASE 5 — Employee & Permission Management

Tasks: Owner creates/updates/(de)activates employees; granular permission
grants; Owner inherits all Employee actions without duplicated logic.
Verify: Employee cannot create another Employee under any permission
configuration; permission checks enforced server-side on every
employee-capable endpoint; role/tenant security gate tests (§79.14) pass.

## PHASE 6 — Pricing & Calculation Engine (built before order UI)

Tasks: carpet/service pricing models, `PricingEngine`/`EstimationService`/
`FinalCalculationService`, area calculation, price snapshotting, discount
calculation with negative-total protection, delivery fee handling,
calculation history.
Verify — mandatory financial gate (prompt §79.12), all must pass as
automated tests before this phase can close:
- 12 m² × 12,000 = 144,000
- 12.915 m² × 12,000 = 154,980
- 154,980 + 20,000 + 15,000 = 189,980
- 189,980 − 100,000 paid = 89,980 remaining
- 189,980 − 189,980 paid = 0 remaining
- historical order at 12,000/m² stays 12,000/m² after price list changes to
  15,000/m²

## PHASE 7 — Order Management

Tasks: customer orders, manual/offline orders (same pipeline, per Business
Rules §11), multi-item orders, photo upload, measurements, status
transition state machine, pickup/delivery capture, payment recording,
finalization.
Verify: status transition allow-list rejects invalid jumps; every transition
recorded in `order_status_histories`; manual orders appear in the same
financial aggregates as app orders.

## PHASE 8 — Customer Mobile Application (Flutter)

Tasks: connect all customer-facing screens (§50 of the prompt) to the now-
stable Phase 2–7 APIs. No fake/static data once the corresponding endpoint
exists.
Verify: full customer journey (register → find factory → estimate → order →
track → pay → review) works against real API + real database.

## PHASE 9 — Organization Mobile Application (Flutter)

Tasks: single app for Owner + Employee, permission-driven UI, all Owner/
Employee workflows from §51.
Verify: Employee UI reflects only granted permissions; Owner sees everything;
all actions hit real backend endpoints.

## PHASE 10 — Finance & Analytics

Tasks: revenue/expense/profit reporting per the definitions in
`BUSINESS_RULES.md` §15, outstanding receivables, dashboards, period
filters (today/week/month/quarter/year/custom).
Verify: reports computed server-side only; profit never conflated with raw
revenue or with cash collected vs. receivable, per the documented
definitions.

## PHASE 11 — Subscription / SaaS

Tasks: plans, plan features, subscriptions, expiration + grace period
handling, renewal, subscription payment history, feature-gate enforcement.
Verify: expired factory data is never deleted; feature gates enforced
server-side; Super Admin can configure plans without a deploy.

## PHASE 12 — Super Admin Web Application (Next.js)

Tasks: all screens in §47 of the prompt — dashboard, factories, owners,
employees/customers/orders overview, subscriptions, plans, platform revenue,
reports, audit logs, settings.
Verify: no business calculation duplicated in the frontend; all data
API-driven.

## PHASE 13 — Notifications & Integrations

Tasks: FCM push, notification history, email where needed, finalize object
storage integration, finalize map provider integration, payment gateway
integration (per D3/D4 decisions).
Verify: all notification events in prompt §39 fire correctly and are stored.

## PHASE 14 — Security Audit

Tasks: authorization audit, tenant isolation audit, API security audit
(rate limiting, headers), file upload audit, permission audit across all
four roles.

## PHASE 15 — Testing & QA

Tasks: full unit/feature/API/integration test run across backend; Flutter
build + widget tests; Next.js type-check/lint/build. Fix all critical
failures before proceeding — no disabling failing tests.

## PHASE 16 — Production Readiness

Tasks: production Docker/Nginx/SSL config, backup strategy, queue worker +
scheduler in production topology, logging/monitoring wiring, health checks,
deployment documentation.

## Post-Phase-16: Final System Check

End-to-end verification of the full Customer, Factory, Factory Owner, and
Super Admin journeys listed in prompt §79.20, against real database records
and real API calls — no phase is "done" on UI existing alone (Definition of
Done, prompt §71).
