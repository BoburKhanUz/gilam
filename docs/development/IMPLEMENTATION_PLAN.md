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

## PHASE 2 — Backend Foundation — STATUS: COMPLETED

Delivered (details: `docs/architecture/AUTHENTICATION.md`, `docs/api/`):
- Sanctum token auth: register (customers only), login (phone or email),
  logout, me, change-password; per-device tokens with explicit expiry.
- `UserRole` / `UserStatus` / `Permission` enums; `roles` + `permissions`
  catalog tables; identity-only `users` table.
- Authorization: `role`, `active`, `tenant` middleware; `Gate::before`
  permission resolution from a server-resolved tenant context;
  `FactoryMembershipResolver` seam for Phase 3.
- `/api/v1` routing; one success and one error envelope; central exception
  rendering (401/403/404/405/422/429/500) with no leaks in production.
- Named rate limiters for login, registration, password change, general API.
- Security headers, request ids, JSON logging, security-event log.
- Env-driven Super Admin seeder; catalog seeders.
- OpenAPI 3.1 contract + markdown reference, kept in sync by tests.
- Phase 1 carry-overs done: web/Vite scaffolding removed; stock `users`
  migration reshaped (last in-place migration edit — append-only from now).

## PHASE 3 — Database & Domain Model — STATUS: COMPLETED

Delivered (details: `docs/database/DATABASE_DESIGN.md`):
- Final domain model with the nine Phase 0 conflicts resolved explicitly (§0).
- 9 forward migrations: customer profiles/addresses, factories + working
  hours, employees + permission grants, factory customers, services + price
  history, orders + items + status history, payments + expenses,
  subscription plans + subscriptions, media. 44 CHECK constraints (money,
  measurement and total arithmetic), 6 composite tenant foreign keys.
- Models, enums (order state machine), model factories, `BelongsToFactory`
  tenant scope, `EloquentFactoryMembershipResolver` (Decisions 1 and 2),
  ownership policies.
- Domain foundation actions: price changes, order creation, items with
  price snapshots, measurements, final pricing, discounts, status
  transitions with history, payments. Integer-only money arithmetic.
- PostgreSQL test database with a hard safety guard (Decision 3).
- Development demo seeder.

## PHASE 4 — Factory Management — STATUS: COMPLETED

Design and definitions: `docs/architecture/FACTORY_MANAGEMENT.md`
(13 contradictions F1–F13 resolved explicitly). The Phase 4 instructions
also covered employee and permission management, so the planned Phase 5
scope below was delivered here.

Delivered:
- 4 forward migrations (staff first/last name; factory secondary phone,
  city, district, `accepts_orders`; `audit_logs`; walk-in phone uniqueness).
- 50 new endpoints: Super Admin factories and owners (11), organization
  profile/logo/settings/working hours (7), employees + lifecycle +
  permissions + grantable catalog (13), services + order + prices (9),
  customers + order/payment history (6), dashboard, audit log, public
  directory (nearby + profile).
- Domain actions with explicit audit entries; read models for the
  dashboard (exact metric definitions) and the directory (bounding box +
  Haversine; PostGIS evaluated, not needed).
- Form Requests reject every server-controlled field (`factory_id`,
  `owner_id`, `role`, `user_id`, …) with 422; Resources are allow-lists.
- 100 new tests incl. whole-surface sweeps for permissions, tenant
  isolation and suspended factories; 20/20 mutations caught.

## PHASE 5 — Customer Management & Customer Order Readiness — STATUS: COMPLETED

(Re-scoped by the Phase 5 instructions: the originally planned employee /
permission work was already delivered in Phase 4 and was not rebuilt.)
Design and reconciliation with Phase 4: `docs/architecture/CUSTOMER_MANAGEMENT.md`
(15 conflicts P1–P15 resolved explicitly).

Delivered:
- 3 forward migrations: factory customer e-mail / own address /
  `source` / per-factory `status` (+ block reason); trigram search index;
  a fix of the Phase 3 factory coordinates CHECK (NULL-logic gap).
- 14 new endpoints: customer app profile (2), avatar (2), address book (6),
  own order history (1); factory customer statistics, block, unblock (3).
  Phase 4 customer endpoints reused and extended (new fields, `type` /
  `status` / `balance` filters, e-mail search) without breaking changes.
- Blocked factory customers cannot receive new orders (`CreateOrder`).
- Linking stays verified-phone-only; now audited (`customer.account_linked`).
- 45 new tests + whole-surface sweeps; 22/22 mutations caught.

Still open for later phases: customer self-deactivation / account deletion,
phone change with OTP (D4), Super Admin customer tooling (see
CUSTOMER_MANAGEMENT.md §11).

## Carried into PHASE 6+

- Larastan/PHPStan static analysis where GitHub archives are reachable
  (blocked in this build environment since Phase 2).
- API endpoints on top of the domain actions: pricing engine incl.
  minimum order amount and distance-based delivery fee (6), order workflow
  incl. actor permissions per transition and item removal before pricing
  (7), linking app customers via `ManageFactoryCustomer::forPlatformCustomer`
  (order phase; the customer side — profile, addresses, history — is ready).
- Refund recording (payments of type `refund`) and the derived order
  payment state in reports (10). The dashboard already reads refunds.
- Audit entries for orders, payments, expenses and subscriptions with
  their endpoints.

## PHASE 6 — Pricing & Calculation Engine — STATUS: COMPLETED

Design: `docs/architecture/PRICING_ENGINE.md` (10 conflicts E1–E10 resolved
explicitly). Delivered:
- One canonical engine (`App\Domain\Pricing\PricingEngine` over the Phase 3
  `OrderCalculator` primitives), `PriceResolver` (current + as-of),
  `QuoteCalculator`, `OrderCalculation`, shared `Measurement` rules; the
  order actions now compute through the engine.
- Minimum order (top-up of cleaning + extras − discount, snapshotted per
  order); overpayment as `credit_amount` (remaining never negative); fixed
  discounts above the eligible base refused; delivery never discounted.
- Snapshot and finished-calculation immutability in PostgreSQL (triggers);
  serialized price changes (row lock).
- 5 new endpoints: public estimate, staff preview, order calculation view +
  final preview (organization), order calculation (customer); `?at=` on
  price history.
- Mandatory financial gate — all automated: 144,000; 154,980; 189,980;
  89,980 / 0 remaining; historical 12,000 stays 12,000 after 15,000; plus
  123,200 → 130,040 (+6,840), 10 % discount = 123,000, minimum 115,000,
  half-up 0.0002 × 12,500 = 3, credit 17,000.
- 70 new tests; 27/27 mutations caught.

## PHASE 7 — Order Management — STATUS: COMPLETED

Design: `docs/architecture/ORDER_MANAGEMENT.md` (11 conflicts O1–O11
resolved explicitly; actor, transition and editability matrices).
Delivered:
- Customer orders (`POST customer/factories/{factory}/orders`, own address
  snapshots, verified-phone record linking, 10/min) and manual orders
  (`POST organization/orders`, the factory's own customer records) through
  one pipeline (`PlaceOrder`); multi-item; pickup / delivery capture.
- Workflow: accept, reject / cancel with mandatory reason, progress
  statuses, measurements, finalization, **final-price confirmation**
  (customer, or staff on the customer's behalf) required before washing;
  customer cancel / decline window; terminal states never reopened.
- Items add / estimate update / remove with an editability matrix;
  discounts (`pricing.manage`); payment recording per order.
- `order_status_histories`: factory id (composite FK), metadata, append-only
  trigger; order consistency CHECKs; cancelled / rejected orders owe
  nothing (paid → credit); order-number trigram search index.
- Staff list with filters, search and pagination (constant query count);
  staff vs customer detail views (no internal notes for customers).
- Audit for every mutation; 21 new endpoints (97 in total).
- 42 new tests; 37/37 mutations caught (+1 documented equivalent).
- Deferred: item photo upload (not in the Phase 7 instructions; `media`
  already supports order items), refunds (Phase 10).

## PHASE 8 — Customer Mobile Application (Flutter) — STATUS: COMPLETED

Design: `docs/architecture/CUSTOMER_MOBILE_APP.md` (contradictions C1–C8
resolved; e.g. "pay → review" of the original plan: payment state only,
no reviews — gateways are Phase 13, reviews have no backend). Guides:
`docs/mobile/`. Delivered:
- `mobile-app-customer/`: Flutter 3.47, Riverpod 3, go_router, dio; Uzbek
  (Latin) + Russian; UZS and +998 formatting; Material 3 design system.
- Screens: splash, welcome, login, register; home; factory directory
  (search, nearby, map) and profile; orders (active / history), order
  detail with timeline, final-price confirmation / decline, cancellation;
  3-step order wizard with the live server estimate; addresses with a map
  picker; profile, avatar, language, password, privacy; activity feed.
- Minimal backend additions G1–G6 (factory browse/search, order-list
  payment state + open/closed filter, `customer_actions`, notifications
  feed, error codes, factory phone on orders) + `final_priced` history
  event + local demo order scenarios. No new migrations.
- Tests: 68 Flutter (unit, widget, full-app journeys on real API
  fixtures) + a live contract test; 9 new backend tests; 14/14 backend
  mutants. Release APK built.
- Deferred with reasons: push and stored notifications (Phase 13), in-app
  payment (D3 / Phase 13), OTP and password reset (D4), reviews,
  Telegram / WhatsApp contacts, crop editor.

## PHASE 9 — Organization Mobile Application (Flutter) — STATUS: COMPLETED

Design: `docs/architecture/ORGANIZATION_MOBILE_APP.md` (reconciliations
R1–R12: e.g. no "manager" role or invented permission keys, no factory
switcher — one factory per account, operational counts separate from the
finance dashboard). Guides: `docs/mobile/organization/`. Delivered:
- `mobile-app-organization/` (Flutter, `uz.carpetplatform.organization`):
  one app for owners and employees, permission-driven navigation and route
  guard; home work queue; orders (server search / filters / pages, detail
  with workflow indicator, server-decided actions, measurement, final
  price, confirmation on the customer's behalf, payments, discount, items,
  notes); manual orders with the server quote; customers (statistics,
  history, block / unblock, create / edit); payments journal; services and
  price history; employees and permissions (owner); factory profile,
  settings, working hours; report; activity feed; uz + ru.
- `mobile-packages/carpet_mobile_core`: client core shared with the
  customer app (which now imports it through re-export files).
- Additive backend gaps G1–G6: context `factory`, `orders/summary`,
  `?attention=` + list flags, `staff_actions` (tested equal to endpoint
  acceptance), `organization/activity`, `organization/payments` journal.
  No migrations.
- Tests: backend feature tests + mutation run; Flutter unit, widget
  (116-render screen tour), journeys A–F, live contract test; release APK
  and web build; screenshots uz / ru.
- Deferred with reasons: push notifications (Phase 13), expenses and
  analytics screens (Phase 10), subscription (Phase 11), audit-log viewer,
  logo upload and map pin in the organization app, offline mutation queue
  (never: actions need the live server state).

## PHASE 10 — Finance & Analytics

Tasks: revenue/expense/profit reporting per the definitions in
`BUSINESS_RULES.md` §15, outstanding receivables, dashboards, period
filters (today/week/month/quarter/year/custom).
Verify: reports computed server-side only; profit never conflated with raw
revenue or with cash collected vs. receivable, per the documented
definitions.

**Status: COMPLETED.** Design and metric definitions:
`docs/architecture/FINANCE_ANALYTICS.md` (decisions D1–D5 approved).
Delivered:
- Server-resolved report periods (`ReportPeriod`: today, calendar week /
  month / quarter / year, custom ≤ 366 days; Asia/Tashkent; previous / next)
  on the dashboard, payments journal, expenses list and analytics.
- Expenses (`expenses.*`): CRUD, private receipt, soft delete, audit.
- Refunds (`payments.create`): settle order credit only, row-locked,
  audited; `staff_actions.refund`. No payment voiding (D2).
- Dashboard breakdowns: by payment method, by expense category, credits.
- Analytics (`analytics.view`): trend, services, customers (+ top customers
  with `customers.view`).
- Organization app: report, expenses, refund, analytics; journal on server
  periods; uz + ru.
- No migration; 11 routes (113); 55 backend tests; mutation 99/101 (2
  equivalent); Flutter unit / widget / journeys G–H / live tests.
- Deferred: export (Phase 11 plan gating, D4 — delivered in Phase 11), subscription gating (11, delivered),
  platform revenue (12), notifications / gateway refunds (13), voiding a
  mistaken payment (needs an approved rule).

## PHASE 11 — Subscription / SaaS

Tasks: plans, plan features, subscriptions, expiration + grace period
handling, renewal, subscription payment history, feature-gate enforcement.
Verify: expired factory data is never deleted; feature gates enforced
server-side; Super Admin can configure plans without a deploy.

**Status: COMPLETED.** Design: `docs/architecture/SUBSCRIPTION_SAAS.md`
(decisions D1–D11 approved). Delivered:
- Entitlements computed per request from the subscription dates (trialing /
  active / past_due with `SUBSCRIPTION_GRACE_DAYS` grace / expired /
  cancelled / none); hourly `subscriptions:sync` only persists and audits.
- Feature catalogue in code (`analytics`, `exports`, `advanced_reports`,
  `max_employees`) valued in `subscription_plans.limits`; no plan codes in
  logic.
- Gates: read-only (403 `subscription_read_only`) on every organization
  write, `feature:<key>` (403 `feature_not_in_plan`), advanced report
  periods (D5), employee limit under a factory lock (422
  `plan_limit_reached`); read-only factories take no new app orders (D10).
- Manual subscription ledger (`subscription_payments`, one forward
  migration); Super Admin API: plans (create / update / activate /
  deactivate), assign / change plan, record payment (renewal), cancel;
  factory creation requires a plan (D1).
- Organization: `context.subscription`, `GET organization/subscription`,
  CSV exports of the payments journal, expenses and report (D6 / D7) over
  the Phase 10 queries.
- Organization app: Obuna screen, banners, feature-unavailable / limit /
  lock states, Share CSV; uz + ru.
- 14 routes (127); 1 migration (29); mutation 85 / 85 killed.
- Deferred: branches / promotions / CRM / API access / storage limits (no
  module yet), XLSX / PDF export, payment gateway and automatic renewal
  (Phase 13), Super Admin web and platform revenue reports (Phase 12 — done).

## PHASE 12 — Super Admin Web Application (Next.js) — STATUS: COMPLETED

Tasks: all screens in §47 of the prompt — dashboard, factories, owners,
employees/customers/orders overview, subscriptions, plans, platform revenue,
reports, audit logs, settings.
Verify: no business calculation duplicated in the frontend; all data
API-driven.

**Status: COMPLETED.** Design: `docs/architecture/SUPER_ADMIN_WEB.md`
(decisions D1–D10 approved, §14; as built §15). Delivered:
- Backend (additive): `GET admin/dashboard` (factory and subscription-state
  counts from `Entitlements`, plan distribution, employees at limit,
  subscription payments received, new / cancelled / expired terms, monthly
  series), `GET admin/subscription-payments` (platform ledger + totals),
  `GET admin/audit-logs` (platform actions in full, factory-internal
  details withheld — D2), 8-hour Super Admin tokens (D3), plan snapshot on
  payments (D4, one forward migration, no back-fill), factory plan filter
  (D7), plan `features_catalogue`. 3 routes (130); 1 migration (30);
  13 tests; mutation 41 / 41 killed.
- Web (`frontend/`, Next.js 16): BFF session — the token is sealed in an
  HttpOnly SameSite=Strict cookie, non-admin logins are refused and their
  token revoked (D1); nonce CSP and security headers; dashboard, factories
  (search / status / plan filter, create with owner and plan, detail, edit,
  suspend / activate), owner (edit, suspend / activate, password reset),
  factory subscription (assign / change, record payment, cancel at period
  end / now — confirmed), plans (catalogue-driven form, activate /
  deactivate), subscription payments, audit log; uz + ru (D8); optional
  Docker service, profile `web` (D9).
- Tests: 75 Vitest, 18 Playwright with axe WCAG 2.1 AA, live checks 1–16
  (28 / 28), screenshot matrix 1440 / 1280 / 1024 / 768 — see
  `docs/web/super-admin/TESTING.md`.
- Deferred (D5): owners list, employees / customers / orders overviews,
  reports, platform settings; subscription-state list filter (D7); no
  revenue / profit / MRR (D6).

## PHASE 13 — Notifications & Integrations — STATUS: COMPLETED

Tasks: FCM push, notification history, email where needed, finalize object
storage integration, finalize map provider integration, payment gateway
integration (per D3/D4 decisions).
Verify: all notification events in prompt §39 fire correctly and are stored.

**Status: COMPLETED.** Design and as-built record:
`docs/architecture/PHASE_13_NOTIFICATIONS_INTEGRATIONS.md` (audit C1–C13,
decisions D1–D19 approved; as built §24). Delivered:
- `notifications` + `device_tokens` (one forward migration, 31 in total);
  the approved event → recipient matrix only (19 types); recipients
  resolved server-side; idempotent per recipient and event; published only
  after commit; staff notifications without customer data.
- Push: queued per device, FCM HTTP v1 (`google/auth`) / `log` / `null`
  drivers, retries with backoff, dead / invalid tokens removed; texts in
  uz / ru from type + parameters.
- `subscriptions:remind` (7 days, 1 day, expired; owner only) and
  `notifications:prune` (12 months; devices unused 60 days).
- API: `GET notifications`, `unread-count`, `POST {id}/read`, `read-all`,
  `POST / DELETE devices` (6 routes, 136 in total); existing feeds unchanged.
- Payment gateway contract + manual driver (no provider, webhooks,
  invoices or automatic charging); signed media URLs against the public
  storage endpoint.
- Both apps: server-side list and unread badge, push registration after
  sign-in, foreground refresh, tap → order / subscription; builds work
  without Firebase files.
- Mutation 78 / 78 killed; live 32 / 32.
- Deferred (approved): real payment gateway, webhooks, invoices, automatic
  renewal, email / SMS / Telegram, OTP, password reset, notification
  preferences, Super Admin notification screens, iOS push, map provider
  choice (owner decision D16).

## PHASE 14 — Security Audit — STATUS: COMPLETED

Tasks: authorization audit, tenant isolation audit, API security audit
(rate limiting, headers), file upload audit, permission audit across all
four roles.

**Status: COMPLETED.** Audit: `docs/architecture/PHASE_14_SECURITY_AUDIT.md`
(F1–F12, C1–C5, decisions D1–D12 — D6 deferred, D7 kept; F13 found during
implementation). As built: `docs/architecture/PHASE_14_SECURITY_FINAL.md`.
- Ids bounded in every route (404 before any query); CORS allow-list
  without credentials; staff need an active membership for notifications
  / devices; per-account failed-login lock (10 / 15 min); forwarded client
  addresses only from `TRUSTED_PROXIES` (Super Admin web on a fixed
  address); full security headers on every response; production refuses
  debug; Android backup off; organization uploads 10 / min; role and
  account checks before any record lookup.
- Route matrix (136 routes × role × tenant) and the §21 security matrix;
  84 backend tests; mutation 50 / 51 killed (1 equivalent); live 67 / 67
  and 56 / 56. No route, migration or business rule added.
- Deferred: registration enumeration (until OTP), 2FA, production proxies /
  TLS / HSTS (Phase 16).

## PHASE 15 — Testing & QA — STATUS: COMPLETED

Tasks: full unit/feature/API/integration test run across backend; Flutter
build + widget tests; Next.js type-check/lint/build. Fix all critical
failures before proceeding — no disabling failing tests.

**Status: COMPLETED** (GitHub Actions enabled by the owner on 2026-10-03;
first green CI run on 2026-10-17). Audit: `docs/architecture/PHASE_15_QA_AUDIT.md`
(QF1–QF11). As built: `docs/architecture/PHASE_15_QA_FINAL.md`.
- Uploads refused with 503 `storage_unavailable` when storage fails (no
  bogus path); idempotency keys for order placement, staff orders, order
  payments and subscription payments; Redis outage → 503
  `service_unavailable`; release builds refuse to run without signing.
- Playwright only on a throwaway database; real responses validated
  against OpenAPI (136 / 136); injected-failure rollback tests (one
  orphan defect fixed); list edge cases; browser navigation / session
  tests; customer-app screen tour (two overflows fixed).
- CI workflow (backend, web, e2e, Flutter, Android, nightly mutation);
  committed mutation tool, 500 / 500 killed over Phases 5–15.
- Clean environment from a fresh clone verified; development data
  unchanged.

## PHASE 16 — Production Readiness — STATUS: COMPLETED

Tasks: production Docker/Nginx/SSL config, backup strategy, queue worker +
scheduler in production topology, logging/monitoring wiring, health checks,
deployment documentation.

**Status: COMPLETED** in three sub-phases, verified locally; the first
deploy on a real server and the owner's accounts are pending. Audit:
`docs/architecture/PHASE_16_PRODUCTION_AUDIT.md` (PF1–PF14, packages A–I,
decisions Q1–Q14).
- 16a: production images, `docker-compose.prod.yml`, Caddy (TLS, HSTS),
  secrets layout, encrypted off-host backups with restore and drills,
  heartbeat and Telegram alerts, CI production-stack smoke test, scanning,
  Dependabot, release and deploy workflows, `docs/operations/`.
- 16b: the Super Admin resets a customer's password; Super Admin TOTP
  two-factor, required in production
  (`docs/architecture/PHASE_16B_ACCOUNT_SECURITY.md`).
- 16c: error tracking in the API, the admin web and both apps through
  self-hosted GlitchTip, scrubbed; the apps' answer to the two-factor
  challenge; signed release bundles, version-code policy and the release
  checklist; a load-test baseline
  (`docs/architecture/PHASE_16C_COMPLETION.md`).

## Post-Phase-16: Final System Check

End-to-end verification of the full Customer, Factory, Factory Owner, and
Super Admin journeys listed in prompt §79.20, against real database records
and real API calls — no phase is "done" on UI existing alone (Definition of
Done, prompt §71).
