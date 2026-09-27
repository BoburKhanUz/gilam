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
| Backend API | All of the above | Laravel 12 (PHP 8.3+), REST, `/api/v1` |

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
- A global Eloquent scope (`BelongsToFactory` trait + query scope) is applied to
  every tenant-scoped model, auto-filtering by the resolved factory context from
  middleware (`ResolveFactoryContext`), so a missing `where` clause cannot leak
  cross-tenant data.
- `SUPER_ADMIN` requests bypass the scope explicitly and only through admin-specific
  controllers/policies — never as a fallback for a missing tenant context.
- Every organization-facing endpoint has an accompanying automated test asserting
  Factory A cannot read/write Factory B's data (Phase 3+ onward, gated per §79.13
  of the master prompt).

## 5. Backend Architecture (Laravel)

```
backend/
├── app/
│   ├── Actions/            # single-purpose business actions (e.g. CalculateOrderTotal)
│   ├── DTOs/                # data transfer objects for cross-layer contracts
│   ├── Enums/                # OrderStatus, PaymentStatus, Role, PricingUnit, ...
│   ├── Events/
│   ├── Http/
│   │   ├── Controllers/Api/V1/
│   │   ├── Requests/          # Form Request validation
│   │   ├── Resources/         # API Resources (response shaping)
│   │   └── Middleware/        # ResolveFactoryContext, EnsureRole, etc.
│   ├── Jobs/                  # queued work (notifications, exports, heavy calcs)
│   ├── Listeners/
│   ├── Models/
│   ├── Notifications/
│   ├── Policies/
│   ├── Services/              # PricingEngine, EstimationService, PaymentService, ...
│   └── Support/
├── database/
│   ├── migrations/
│   ├── factories/
│   └── seeders/
├── routes/api_v1.php
├── tests/
│   ├── Unit/                   # pricing/calculation math, isolated
│   └── Feature/                 # API + auth + tenant isolation
└── config/
```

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

## 6. API Conventions

- Base path: `/api/v1/...`
- Success envelope:
  ```json
  { "success": true, "data": {}, "message": "..." }
  ```
- Error envelope:
  ```json
  { "success": false, "message": "...", "errors": {} }
  ```
- Auth: Laravel Sanctum (token-based, mobile + web SPA compatible).
- Pagination: cursor or page-based (decided per Phase 2), always present on list
  endpoints — no unbounded collections are ever returned to a client.
- OpenAPI/Swagger spec generated/maintained in `docs/api/` and kept in sync with
  the implementation (Definition of Done requires this).

## 7. Cross-Cutting Concerns

| Concern | Approach |
|---|---|
| Money | Integer minor-unit-free UZS stored as `bigint` (no floats, ever) — see D2 |
| Price integrity | Every order/order item stores a **price snapshot** at creation/finalization time; historical orders never recompute from current price lists |
| Area/measurement | Estimated and actual length/width/area stored separately; area computed at fixed precision (proposed: `numeric(10,3)` m², no premature rounding until money conversion) |
| AuthN | Laravel Sanctum, device/session aware |
| AuthZ | Laravel Policies + a granular permission table (`orders.view`, `pricing.manage`, etc.), enforced server-side only |
| Notifications | Laravel Notifications + FCM push + stored history |
| Files | S3-compatible object storage (never stored in Postgres); MIME/size/ownership validated server-side |
| Caching/Queues | Redis for cache, queue driver, and rate limiting |
| Observability | Structured logs, health/readiness endpoints, Sentry-compatible error reporting hook |
| Localization | UI strings externalized from day one (uz/ru/en); backend stays locale-agnostic except for notification copy |

## 8. Open Architectural Decisions Requiring Confirmation

Per the master prompt's ambiguity rule (§73/74: money, permissions, tenant
isolation, order lifecycle, subscription, and data ownership decisions must be
surfaced, not silently assumed), the following are proposed with a recommended
default. Implementation of the affected phase will proceed with the recommended
default unless you say otherwise before that phase starts:

- **D1 — Tenant isolation model.** Recommended: single shared PostgreSQL database
  with `factory_id` row scoping (as described in §4), rather than
  database-per-tenant. Rationale: this is the standard, most operationally
  simple model for a SaaS with a long tail of small/medium tenants; a
  database-per-tenant model adds migration/ops overhead disproportionate to the
  stated scale ("hundreds or thousands of factories"). Confirm or override
  before Phase 3 (Database).
- **D2 — Money storage precision.** Recommended: store amounts as `bigint` whole
  UZS (UZS has no minor unit in everyday commercial use, matching the prompt's
  own example `12000 UZS` staying exactly `12000`). Confirm before Phase 3.
- **D3 — Payment gateway integration.** The prompt requires "payment provider"
  architecture but does not name one. Uzbekistan-market options include Payme,
  Click, and Uzcard. Needs your decision before Phase 13 (Notifications &
  Integrations); earlier phases will build the payment domain model
  provider-agnostically so this doesn't block them.
- **D4 — SMS/OTP provider** for phone verification (mentioned as optional
  architecture in §50 of the prompt). Needs a decision before Phase 8/13 if OTP
  is required for MVP, or can be deferred if email/password auth is sufficient
  for launch.
- **D5 — Object storage provider** for Phase 1 Docker/infra: MinIO for local
  Docker development (S3-compatible), and either AWS S3 or Cloudflare R2 for
  production. Recommended: MinIO locally, R2 in production (cost-effective,
  S3-compatible, no code branching needed). Confirm before Phase 1.
- **D6 — Map provider** for nearby-factory search: recommended OpenStreetMap +
  MapLibre per the prompt's own suggestion, behind a provider-agnostic interface
  so it can be swapped later. No blocking decision needed; flagged for
  visibility only.
- **D7 — Super Admin initial credentials.** Will be created via a seeded
  artisan command reading from environment variables (never hard-coded, never
  committed). You will need to supply the initial email and a strong password
  via `.env` (not in the repo) before running the seeder in Phase 3.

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

## 11. Immediate Next Step

Phase 0 documentation is complete (this file + the three others listed above).
Per the prompt's checkpoint rules, Phase 1 (Infrastructure & Docker) begins next,
using decisions D1/D2/D5 as currently recommended unless you override them.
