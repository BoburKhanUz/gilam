# Carpet Platform — Master Architecture

## 1. Repository Audit (Phase 0 result)

Audited on 2026-09-27. Findings:

- The repository (`BoburKhanUz/gilam`) had **zero commits** and **zero remote branches**.
- No source files existed anywhere in the working tree (only `.git/`).
- Conclusion: this is a **greenfield project**. Nothing existing needs to be preserved,
  migrated, or reconciled. All decisions below are new, not migrations of prior work.

This document, together with `docs/business/BUSINESS_RULES.md`,
`docs/database/DATABASE_DESIGN.md`, and `docs/development/IMPLEMENTATION_PLAN.md`,
is the authoritative reference for every later phase. Read it before starting any
phase; update it when an architectural decision changes.

## 2. Product Summary

CARPET PLATFORM is a multi-tenant SaaS product for carpet-washing factories, with
three client applications and one backend:

| Application | Users | Stack |
|---|---|---|
| Customer Mobile App | Customers | Flutter |
| Organization Mobile App | Factory Owners, Employees | Flutter |
| Super Admin Web App | Super Admin | Next.js + TypeScript |
| Backend API | All of the above | Laravel 12 (PHP 8.4 runtime; spec: 8.3+), REST, `/api/v1` |

The Laravel backend is the **single source of truth** for all business rules,
pricing, financial calculations, and tenant isolation. No client application
performs financial or business-rule calculations independently — clients render
what the API returns.

## 3. Role Hierarchy

```
SUPER_ADMIN
   |
   +-- FACTORY_OWNER  (belongs to exactly one factory; owns it)
   |       |
   |       +-- EMPLOYEE (belongs to the same factory; created only by its owner)
   |
CUSTOMER (independent of the factory hierarchy; has relationships to factories only
          through orders/reviews, never membership)
```

Provisioning rules (enforced server-side, never trusted from client input):

- `CUSTOMER`: public self-registration via `POST /api/v1/auth/register`.
- `FACTORY_OWNER`: created only by `SUPER_ADMIN`. No public endpoint exists.
- `EMPLOYEE`: created only by the `FACTORY_OWNER` of the employee's factory.
- `SUPER_ADMIN`: created only via secure seeding/console command, never via HTTP.

A Factory Owner has the union of Employee capabilities plus management
capabilities — implemented as permission inheritance, not duplicated accounts or
duplicated business logic.

## 4. Multi-Tenancy Strategy

**Model: single PostgreSQL database, shared schema, row-level tenant scoping by
`factory_id`.** (Rationale and confirmation needed — see §8, Decision D1.)

Rules:

- Every organization-scoped table carries a `factory_id` foreign key.
- Tenant context is derived **only** from the authenticated user's server-side
  relationship (their `employees.factory_id` / owned factory), never from a
  client-supplied `factory_id` in the request body, query string, or headers.
- A global Eloquent scope (`App\Tenancy\BelongsToFactory`, implemented in
  Phase 3) is applied to every tenant-scoped model, auto-filtering by the
  factory context resolved by the `tenant` middleware (`ResolveFactoryContext`),
  so a missing `where` clause cannot leak cross-tenant data; creates are
  stamped with the tenant and cross-tenant writes throw.
- Composite foreign keys (`(factory_id, x_id)` → `(factory_id, id)`) make
  cross-tenant references impossible in the database itself.
- `SUPER_ADMIN` requests bypass the scope explicitly and only through admin-specific
  controllers/policies — never as a fallback for a missing tenant context.
- Subscription entitlements (Phase 11) are a separate gate after the tenant
  and the permission: `auth:sanctum → active → role → tenant → binding →
  can:<permission> → writable / feature:<key> → business rule`. They are
  computed per request from the factory's own subscription dates
  (`SUBSCRIPTION_SAAS.md` §9); a plan never widens a permission.
- Every organization-facing endpoint has an accompanying automated test asserting
  Factory A cannot read/write Factory B's data (Phase 3+ onward, gated per §79.13
  of the master prompt).

## 5. Backend Architecture (Laravel)

```
backend/
├── app/
│   ├── Actions/               # single-purpose use cases (Auth/RegisterCustomer, Auth/AuthenticateUser, ...)
│   ├── Enums/                 # UserRole, UserStatus, Permission (later: OrderStatus, PricingUnit, ...)
│   ├── Events/Auth/           # SecurityEvent implementations (audit-ready)
│   ├── Exceptions/            # ApiExceptionRenderer — the single API error format
│   ├── Http/
│   │   ├── Controllers/Api/V1/{Auth,Admin,Organization}/
│   │   ├── Middleware/        # AssignRequestId, SecurityHeaders, ForceJsonResponse,
│   │   │                      # EnsureUserIsActive, EnsureUserHasRole, ResolveFactoryContext
│   │   ├── Requests/Api/V1/   # Form Request validation
│   │   ├── Resources/         # API Resources (explicit field allow-lists)
│   │   └── Responses/         # ApiResponse — the single success/error envelope
│   ├── Jobs/                  # queued work
│   ├── Listeners/
│   ├── Models/
│   ├── Providers/             # bindings, Gate::before permission resolution, rate limiters
│   ├── Support/               # small helpers (PhoneNumber, InfrastructureProbe)
│   └── Tenancy/               # FactoryMembership, FactoryMembershipResolver, TenantContext
│   # Later, only when needed: Policies/ (per model), Services/ (pricing engine, ...)
├── config/platform.php        # platform settings (auth token TTL, Super Admin seed)
├── database/{migrations,factories,seeders}/
├── routes/api.php → routes/api/v1.php
└── tests/{Unit,Feature}/      # Feature: Auth, Authorization, Api, Security, Database, Docs, Infrastructure
```

Authentication, roles, permissions and the tenant-context foundation are
specified in [`AUTHENTICATION.md`](AUTHENTICATION.md).

Conventions:

- All production routes are versioned under `/api/v1`.
- Controllers stay thin: validate (Form Requests) → authorize (Policies) →
  delegate (Services/Actions) → respond (Resources).
- `Services/` hold business logic that must be independently unit-testable
  (pricing, estimation, final calculation, subscription state machine).
  Repositories are used only where Eloquent alone would blur a genuine
  domain boundary (kept minimal per the prompt's "don't over-engineer" rule).
- Every mutation with financial, permission, or tenant impact is wrapped so it
  can emit an `AuditLog` entry (actor, action, entity, before/after).
  Implemented in Phase 4: actions under `app/Domain/*` call
  `App\Domain\Audit\AuditLogger` explicitly inside their transaction
  (append-only `audit_logs`, secrets stripped) — FACTORY_MANAGEMENT.md §8.
- Phase 4 layout: Form Requests (`app/Http/Requests/Api/V1/{Admin,Organization,Public}`)
  validate and reject server-controlled fields; thin controllers
  (`app/Http/Controllers/Api/V1/{Admin,Organization,Public}`) call domain
  actions (`app/Domain/{Factories,Staff,Employees,Services,Customers}`) and
  read models (`app/Domain/{Reports,Directory}`); API Resources are explicit
  allow-lists (`app/Http/Resources`).
- Phase 5 adds `app/Domain/CustomerAccount` (the customer's own profile and
  address book), `app/Domain/Customers/CustomerStatistics` (derived
  figures) and `app/Domain/Media/SingleFileCollection` (one private file
  per collection, shared by factory logos and customer avatars).
- Phase 6 adds `app/Domain/Pricing` as the single money core:
  `PricingEngine` (composition, breakdown) over `OrderCalculator`
  (arithmetic), `Measurement`, `PriceResolver`, `QuoteCalculator`,
  `OrderCalculation`. Order actions, estimates, previews and calculation
  views all go through it; no controller, request, model or client computes
  money.
- Phase 7 adds the order workflow on top of it (`app/Domain/Orders`):
  `PlaceOrder` (customer app + manual orders), `OrderWorkflow` (actor rules
  over the `ChangeOrderStatus` state machine, final-price confirmation),
  `UpdateOrderDetails`, `UpdateItemEstimate`, `RemoveOrderItem`; order
  history is append-only in PostgreSQL. Staff and customer views of an
  order are separate allow-lists (`OrderDetailResource`).
- Phase 8 adds the first client, `mobile-app-customer/` (Flutter,
  Riverpod, go_router, dio): a pure API client — it formats what the API
  returns and asks the API what the customer may do (`customer_actions`).
  Client layout: `lib/core` (config, network, storage, l10n, routing,
  theme), `lib/features/<feature>/{data,application,presentation}`,
  `lib/shared`. See CUSTOMER_MOBILE_APP.md and `docs/mobile/`.
- Phase 9 adds `mobile-app-organization/` (same stack) for factory owners
  and employees, and moves the shared client core (API client, typed
  errors, storage, read-through cache, Uzbek formatting) into
  `mobile-packages/carpet_mobile_core`. Order actions are decided by the
  server per member (`staff_actions` = workflow conditions × permissions,
  `App\Domain\Orders\StaffActions`); the work queue has one server
  definition (`App\Domain\Orders\OrderAttention`). See
  ORGANIZATION_MOBILE_APP.md and `docs/mobile/organization/`.

## 6. API Conventions

Full specification: [`docs/api/README.md`](../api/README.md). In short:

- Base path: `/api/v1/...` — no unversioned endpoints (tested).
- Success envelope: `{ "success": true, "message": "...", "data": {} }`
- Error envelope: `{ "success": false, "message": "...", "errors": {} }` for
  401/403/404/405/422/429/500, with no internals when `APP_DEBUG=false`.
- Auth: Laravel Sanctum bearer tokens. The mobile apps hold theirs in secure storage; the admin web app **never exposes a token to the browser** — its Next.js server keeps it sealed in an HttpOnly SameSite=Strict cookie (BFF, `SUPER_ADMIN_WEB.md` D1), and Super Admin tokens live 8 hours (D3).
- Pagination (implemented in Phase 4): page-based, `data.items` + `meta.pagination` beside `data`;
  list endpoints never return unbounded collections.
- `docs/api/openapi.yaml` is kept equal to the implemented routes by a test.

## 7. Cross-Cutting Concerns

| Concern | Approach |
|---|---|
| Money | Whole UZS stored as `BIGINT` (no floats, ever) — see D2 |
| Price integrity | Every order/order item stores a **price snapshot** at creation/finalization time; historical orders never recompute from current price lists |
| Area/measurement | Estimated and actual length/width/area stored separately; area computed at fixed precision (proposed: `numeric(10,3)` m², no premature rounding until money conversion) |
| AuthN | Laravel Sanctum, device/session aware |
| AuthZ | Laravel Policies + a granular permission table (`orders.view`, `pricing.manage`, etc.), enforced server-side only |
| Notifications | Stored history (`notifications`, type + parameters, server read state) + FCM HTTP v1 push per device, queued after the business transaction commits; recipients resolved server-side; drivers fcm / log / null (Phase 13, `PHASE_13_NOTIFICATIONS_INTEGRATIONS.md`) |
| Files | S3-compatible object storage (never stored in Postgres); MIME/size/ownership validated server-side |
| Caching/Queues | Redis for cache, queue driver, and rate limiting |
| Observability | Structured logs, health/readiness endpoints, Sentry-compatible error reporting hook |
| Localization | UI strings externalized from day one; the apps and the admin web ship uz + ru, and an en dictionary can be added without code changes (`SUPER_ADMIN_WEB.md` D8); backend stays locale-agnostic except for notification copy |

## 8. Official Architectural Decisions (approved 2026-09-27)

Proposed in Phase 0, approved by the project owner before Phase 1. These are
binding; changing one requires an explicit owner decision and an update here.

- **D1 — Tenant isolation.** Single PostgreSQL database, shared schema,
  explicit `factory_id` tenant scoping (§4).
  *Evolvability requirement:* the domain and authorization layers must not
  hard-code assumptions that would make a later move to another isolation
  strategy (e.g. schema- or database-per-tenant for very large tenants)
  impossible. Concretely: tenant context is resolved in exactly one place
  (a tenant-context service/middleware) and consumed through it — never by
  reading `factory_id` ad hoc across controllers; tenant scoping lives in one
  reusable model trait/scope; no cross-tenant joins in domain queries outside
  explicit Super Admin reporting code.
- **D2 — Money.** Integer UZS stored as `BIGINT`. No floating point for money
  anywhere. No money decimals unless a clearly documented technical reason
  arises (none exists today).
- **D3 — Payments.** No specific gateway is integrated yet. Build a clean
  payment gateway abstraction so Payme, Click, Uzcard/Humo or others can be
  added later without rewriting the order/payment domain. The first (and for
  now only) implementation records internal/manual payments
  (`PAYMENT_DRIVER=manual`).
- **D4 — OTP/SMS.** Not mandatory for the MVP; no external SMS dependency, not
  even for development. Authentication is secure without it but designed so
  phone verification/OTP can be added later (e.g. a verification step and
  `phone_verified_at` that can be enforced by configuration).
  **Superseded for the customer app** by the owner: customers sign in with a
  code by SMS or from the Telegram bot
  ([SMS_LOGIN.md](SMS_LOGIN.md), [TELEGRAM_LOGIN.md](TELEGRAM_LOGIN.md)).
  Development still sends nothing (`SMS_DRIVER=log`).
- **D5 — Object storage.** Development: MinIO (S3-compatible). Production:
  Cloudflare R2-compatible. The application uses only Laravel's S3 driver
  (endpoint + path-style addressing), so switching providers is configuration.
  Buckets are private; media is served through backend-authorized, signed
  URLs.
- **D6 — Maps.** OpenStreetMap + MapLibre on clients; business logic is not
  coupled to a map provider. The backend stores and returns only coordinates.
- **D7 — Super Admin.** Initial credentials come only from environment
  variables/secrets during initial seeding (`SUPER_ADMIN_EMAIL`,
  `SUPER_ADMIN_PASSWORD`). Never hard-coded, never committed.

## 9. Risks Identified in Phase 0

1. **Scope size.** This specification covers ~16 phases spanning infra, backend,
   two Flutter apps, and a Next.js admin panel — effectively a multi-month,
   multi-engineer product. Development will proceed strictly phase-by-phase per
   `docs/development/IMPLEMENTATION_PLAN.md`; no phase will be declared complete
   without passing its gate (tests, tenant isolation, authorization, docs).
2. **Financial correctness.** Incorrect rounding/precision handling in the
   pricing/estimation/final-calculation engine would corrupt real money values
   across every factory. Mitigated by: integer-only money, explicit price
   snapshots, and the mandatory test cases in §79.12 of the prompt (implemented
   in Phase 6 with no phase progression until they pass).
3. **Tenant data leakage.** The single most severe possible defect in a
   multi-tenant SaaS. Mitigated by global scopes derived server-side only, plus
   dedicated automated cross-tenant-access tests gating every organization
   phase (§79.13).
4. **Client/backend logic duplication.** Flutter or Next.js re-implementing
   pricing or permission logic would create silent drift from the backend.
   Mitigated by treating the backend as sole source of truth; clients only
   render API responses.
5. **Premature feature development.** Building mobile/web UI against an
   unstable backend contract would force backend redesign through UI
   assumptions. Mitigated by the phase order: backend contracts (Phases 2–7,
   10–11) are stabilized before client integration phases (8, 9, 12).

## 10. Dependencies Between Phases

- Phase 2 (Backend Foundation: auth, roles, policies) blocks all later backend
  phases.
- Phase 3 (Database) blocks Phases 4–7, 10–11.
- Phase 6 (Pricing/Calculation Engine) blocks Phase 7 (Orders) — pricing must
  exist and be tested before order creation logic can be meaningful.
- Phase 7 (Orders) blocks Phases 8 and 9 (both mobile apps consume the order
  API).
- Phase 10 (Finance) depends on Phases 6, 7 (needs real orders/payments to
  report on).
- Phase 11 (Subscription) is independent of 4–10 functionally but is required
  before Phase 12 (Super Admin needs subscription management screens).
- Phase 14 (Security Audit) and 15 (QA) depend on everything before them being
  feature-complete.

## 11. Development Infrastructure (Phase 1)

```
            host :8080                      (127.0.0.1-only host ports)
                |                    :5432        :6379      :9000/:9001
   +------------v-------------+        |            |            |
   |  nginx 1.27 (alpine)     |   +----v-----+ +----v----+ +-----v-------+
   |  public/ + FastCGI proxy |   | postgres | |  redis  | |    minio    |
   +------------+-------------+   |   16     | |    7    | | (S3 API)    |
                | :9000 FastCGI   +----^-----+ +----^----+ +-----^-------+
   +------------v-------------+        |            |            |
   | app: PHP-FPM 8.4         |--------+------------+------------+
   | queue: artisan queue:work|--------+  (same image, same code mount,
   | scheduler: schedule:work |--------+   same env; one process per container)
   +--------------------------+
          network: carpet_network (bridge)
          volumes: postgres_data, redis_data (AOF), minio_data
```

- **One image, three roles.** `app`, `queue` and `scheduler` run the same
  `carpet-platform/backend:local` image (`docker/php/Dockerfile`) with
  different commands, so web requests, jobs and scheduled tasks always run
  identical code and PHP configuration.
- **PHP 8.4** (within the spec's "8.3+"): Symfony 8 components required by
  Laravel 12 need PHP ≥ 8.4.1, and 8.4 has security support until Dec 2028.
  `config.platform.php` in `backend/composer.json` pins dependency resolution
  to the container's PHP, independent of the developer's local PHP.
- **Configuration.** The repo-root `.env` is the single source for
  infrastructure credentials; `docker-compose.yml` injects them into the PHP
  containers as environment variables (which take precedence over
  `backend/.env`).
- **Health model.** Every service has a Docker healthcheck, and dependants
  start only once their dependencies are healthy. `GET /up` (Laravel's health
  route) additionally verifies PostgreSQL and — when anything is configured to
  use it — Redis, via a `DiagnosingHealth` listener, so it returns 500 when a
  critical dependency is down. `php artisan infra:check` verifies everything
  end to end, including a real queue job round trip, the scheduler heartbeat,
  and that the storage bucket refuses anonymous reads.
- **Exposure.** Only nginx listens on all interfaces (so phones on the LAN can
  reach the API during mobile development). PostgreSQL, Redis and MinIO are
  published on 127.0.0.1 only.
- **Production** topology (TLS, secrets management, non-bind-mounted images,
  replicas, backups) is Phase 16; this stack is for development.

## 12. Immediate Next Step

Phases 1–12 are complete (see `docs/development/PROJECT_STATE.md`).
Designs: [`FACTORY_MANAGEMENT.md`](FACTORY_MANAGEMENT.md) (4),
[`CUSTOMER_MANAGEMENT.md`](CUSTOMER_MANAGEMENT.md) (5),
[`PRICING_ENGINE.md`](PRICING_ENGINE.md) (6),
[`ORDER_MANAGEMENT.md`](ORDER_MANAGEMENT.md) (7),
[`CUSTOMER_MOBILE_APP.md`](CUSTOMER_MOBILE_APP.md) (8, with `docs/mobile/`),
[`ORGANIZATION_MOBILE_APP.md`](ORGANIZATION_MOBILE_APP.md) (9, with `docs/mobile/organization/`),
[`FINANCE_ANALYTICS.md`](FINANCE_ANALYTICS.md) (10),
[`SUBSCRIPTION_SAAS.md`](SUBSCRIPTION_SAAS.md) (11),
[`SUPER_ADMIN_WEB.md`](SUPER_ADMIN_WEB.md) (12, with `docs/web/super-admin/`).
Next: Phase 13 — see `docs/development/IMPLEMENTATION_PLAN.md`.
