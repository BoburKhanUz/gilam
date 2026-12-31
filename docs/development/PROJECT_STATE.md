# Carpet Platform — Project State

Living document. Update after every completed phase / major milestone.

## Current Phase

- Phase 0 — Repository Audit & Architecture: **COMPLETED**
- Phase 1 — Infrastructure & Docker: **COMPLETED** (approved)
- Phase 2 — Backend Foundation: **COMPLETED** (approved)
- Phase 3 — Database & Domain Model: **COMPLETED** (approved)
- Phase 4 — Factory Management: **COMPLETED** (approved)
- Phase 5 — Customer Management & Customer Order Readiness: **COMPLETED** (approved)
- Phase 6 — Pricing & Calculation Engine: **COMPLETED** (approved)
- Phase 7 — Order Management: **COMPLETED** (approved)
- Phase 8 — Customer Mobile Application: **COMPLETED**
- Phase 9 — Organization Mobile Application: **COMPLETED**
- Phase 10 — Finance & Analytics: **COMPLETED** (approved)
- Phase 11 — Subscription / SaaS: **COMPLETED**
- Phase 12 — Super Admin Web Application (Next.js): **COMPLETED**
- Phase 13 — Notifications & Integrations: **COMPLETED**
- Phase 14 — Security Audit: **COMPLETED**
- Phase 15 — Testing & QA: **COMPLETED** (CI green on GitHub since
  2026-10-17)
- Phase 16 — Production Readiness: **COMPLETED** (16a, 16b, 16c; verified
  locally and in CI — the first deploy and the owner's accounts are
  pending)
- Post-Phase-16 — Final System Check: **A1 and A2 DONE** (2026-10-18,
  `docs/architecture/FINAL_SYSTEM_CHECK.md`, runner in
  `deploy/final-check/`); findings C1–C7, the owner's decisions in its
  §11: C1, C2, C3, C5, C6 and C7 fixed, C4 out of this version; part D
  after the first deploy
- Customer sign-in with a code, no password: **IMPLEMENTED** in the API and
  the customer app — by SMS (`docs/architecture/SMS_LOGIN.md`; needs a
  provider contract, not tried against the real one) and with Telegram
  (`docs/architecture/TELEGRAM_LOGIN.md`; needs the owner's bot)
- Customer app redesign (GilamGo): **IMPLEMENTED** on every screen; not
  tried on a physical phone

## Phase 16 Checkpoint

```
PHASE: 16
STATUS: COMPLETED (verified locally and in CI; first deploy on a real
server and the owner's accounts pending)

BASELINE: main at 6c8cb89 (Phase 15 and PR #1, the customer app redesign)
— 796 tests / 35,697 assertions, 136 API routes, 32 migrations. Audit at
e0d77ad (PHASE_16_PRODUCTION_AUDIT.md: PF1–PF14, packages A–I,
decisions Q1–Q14).

GATE:
[x] 16a — production images (backend, nginx, Caddy, admin web, ops),
    docker-compose.prod.yml, Caddy TLS + HSTS, secrets layout, encrypted
    off-host backups with restore, drill and media copy, disk check,
    ops:heartbeat + Telegram alerts, CI production-stack smoke test,
    image and dependency scanning, Dependabot, release and deploy
    workflows (manual approval), docs/operations/ (audit §10.1)
[x] 16b — Super Admin resets a customer's password (Q13); Super Admin
    TOTP two-factor, required in production (Q10)
    (PHASE_16B_ACCOUNT_SECURITY.md §3)
[x] 16c — error tracking in the API, the admin web and both apps to
    self-hosted GlitchTip, scrubbed before sending (Q7); both apps answer
    the two-factor challenge with their own message; signed release
    bundles workflow, version-code policy, RELEASE_CHECKLIST.md
    (package G); load-test baseline (PF14) (PHASE_16C_COMPLETION.md)
[x] 16c follow-ups (approved after the 16c report): persistent database
    connections (DB_PERSISTENT, app container); signed-in requests to
    public routes counted per user; the customer app refuses staff and
    Super Admin accounts with their own message and revokes the token;
    the flaky search test fixed (fixed phone numbers)
[x] Backend 900 tests / 39,127 assertions green; Pint clean (559
    files); 33 migrations, none pending; 144 routes = 144 OpenAPI
    operations
[x] Mutation: 16b 45 new + 66 re-run; 16c ER1–ER29, RL1–RL6, PC1–PC2
    and the 12 older mutants on bootstrap/app.php and
    AppServiceProvider.php re-run — all killed
[x] Web: Vitest 144, tsc, eslint, production build; Playwright 28 / 28
    (throwaway database)
[x] Mobile: core 25, customer 141, organization 96 tests (the live-API
    tests skip without a server); analyze and format clean; debug APKs
    of both apps; a release bundle signed with a throwaway upload key
    verifies
[x] Production stack: smoke test with the follow-up images (40 requests
    open a few database sessions, not 40); GlitchTip end to end (API,
    admin web, Dart; no personal data stored); load test, 0 errors — as
    first configured ~80 requests/s (one database connection per
    request), with the follow-ups ~190 requests/s, p95 62 ms at 100
[x] CI on GitHub green on ebdebab (all nine jobs, push and pull
    request; PR #23). Until the repository became public the jobs were
    refused for billing. The first real run of the production smoke
    test found backend/resources/views missing from fresh checkouts (an
    empty directory) — kept with a .gitkeep
[x] After the merge (main 41a8f05) the first CI run on main failed one
    end-to-end test: an unreachable API did not recover on retry. Cause:
    as one Super Admin the suite makes about 140 API requests in its
    first minute, over the 120 per user; that run was fast enough for
    the retry to land in the full minute, and it got 429. Reproduced
    locally on the unchanged test. The end-to-end API now allows 1000 a
    minute per user (API_RATE_LIMIT_PER_USER, test environments only;
    production keeps 120), the navigation checks also fail on an error
    state (they passed despite 429 answers), and CI uploads the
    Playwright traces from frontend/test-results (the old path was
    wrong). With its data loaded, the 390 px check found a real layout
    bug: once payments are recorded, the dashboard chart's hidden table
    (for screen readers) widened a phone-width page by 58 px; it is now
    hidden by a wrapper and stays a table for assistive technology
[x] 2026-10-18: main is the default branch (owner, Q14). The five
    Dependabot pull requests merged with CI green on main: Next.js
    16.4.0, React 19.3.0, Laravel 12.70.0, sentry-laravel 4.29.0,
    Caddy 2.11.7, GlitchTip 6.2.6 and minor updates of other packages.
    CI does not start GlitchTip, so 6.2.6 was checked locally with the
    production settings: migrations, health, an event stored with its
    e-mail address filtered
[x] 2026-10-18: main is protected (owner, Q14 done): a repository
    ruleset on the default branch requires a pull request (no
    approvals: one owner) and the nine CI jobs, and blocks force
    pushes and deletion (DEPLOYMENT.md §3)
[ ] Owner: the first deploy on a real VM (DEPLOYMENT.md §6), accounts
    and decisions Q1, Q4, Q12, the account deletion decision
    (RELEASE_CHECKLIST.md §7)

KNOWN ISSUES / LIMITATIONS: PHASE_16C_COMPLETION.md §6 (account deletion
blocks the customer app's Play release; the owner's accounts); upstream
image findings (audit §10.2).

NEXT PHASE:
Post-Phase-16 — Final System Check (IMPLEMENTATION_PLAN.md), after the
owner's decisions and the first deploy
```

## Phase 15 Checkpoint

```
PHASE: 15
STATUS: COMPLETED (first CI run on GitHub pending)

BASELINE: Phase 14 at 4a44b51 — 744 tests / 30,375 assertions, 136 API
routes, 31 migrations. Audit at 06d32e5 (QF1–QF11); every finding
approved for implementation.

GATE:
[x] QF1 storage failure → 503 storage_unavailable, nothing recorded, no
    orphan · QF2 idempotency keys (4 writes only; 24 h; concurrent
    duplicates wait or 409) · QF3 Playwright on a throwaway database,
    old residue removed after a backup · QF4 real responses validated
    against OpenAPI · QF5 injected-failure rollback (orphan factory
    customer fixed) · QF6 Redis outage → 503 service_unavailable · QF7
    list edge cases · QF8 browser navigation / sessions + customer screen
    tour (2 overflows fixed) · QF9 release signing guard · QF10 CI
[x] Backend 796 tests / 35,697 assertions; 5 full runs (3 + 2 random)
    green; one test-timing flake root-caused and fixed; Pint clean;
    32 migrations (idempotency_keys), none pending; 136 routes = 136
    OpenAPI operations
[x] Mutation: committed tool, 500 / 500 killed (Phases 5–15; 6
    documented equivalents); 5 real gaps closed with tests
[x] Web: Vitest 84 / 84, tsc, eslint; Playwright 26 / 26 (throwaway DB)
[x] Mobile: core 19, customer 99, organization 94; analyze clean; debug
    APKs of both apps; release builds refused without signing
[x] Live: Phase 14 probes 67 / 67 and 56 / 56
[x] Clean environment (fresh clone, new volumes): 8 / 8 healthy,
    infra:check 5 / 5, 796 tests, smoke 16 / 16; development data
    identical afterwards
[x] Docker: 8 / 8 healthy; /up 200
[ ] CI on GitHub: runs ended in startup_failure (also a minimal probe
    workflow) until the owner enabled Actions on 2026-10-03; first run
    pending

KNOWN ISSUES / LIMITATIONS: PHASE_15_QA_FINAL.md §6.

NEXT PHASE:
PHASE 16 — Production Readiness
```

## Phase 14 Checkpoint

```
PHASE: 14
STATUS: COMPLETED

BASELINE: Phase 13 at 15a2adf — 660 tests / 17,570 assertions, 136 API
routes, 31 migrations. Audit committed at 5c282b9, owner decisions at
cb82a89 (D1–D5, D8–D12 approved; D6 deferred; D7 kept).

GATE:
[x] Audit: PHASE_14_SECURITY_AUDIT.md (F1–F12, C1–C5, D1–D12; §13b F13
    found and fixed during implementation); as built:
    PHASE_14_SECURITY_FINAL.md
[x] D1 id patterns (malformed → 404, no query) · D2 CORS allow-list, no
    credentials · D3 active membership for staff on notifications /
    devices · D4 10 failed logins / 15 min per account (+ existing IP
    limits) · D5 TRUSTED_PROXIES only, BFF forwards the real address ·
    D8 full header set on every response (app + nginx) · D9 production
    refuses APP_DEBUG · D10 Android backup off · D11 organization uploads
    10 / min · D12 route matrix + §21 matrix · F13 role / active before
    record lookup
[x] Backend: 744 tests / 30,375 assertions green (84 Phase 14 tests),
    Pint clean; infra:check 5 / 5; no route
    or migration added (136 routes, 31 migrations; nothing to roll back)
[x] Mutation: 51 mutants — 50 killed, 1 equivalent (AU11)
[x] OpenAPI synchronized (136 operations; id bounds, 429 / 403 notes)
[x] Web: Vitest 80 / 80, tsc, eslint; Playwright e2e 18 / 18 against the
    rebuilt image; Super Admin CSP / headers unchanged
[x] Mobile: core 15, customer 78, organization 91 tests; analyze clean;
    debug APKs of both apps build with the new manifests
[x] Live: audit probe 67 / 67; Phase 14 probe 56 / 56 (4 roles,
    cross-tenant, D1–D11, F13)
[x] Docker: 8 / 8 healthy (new admin_web network, fixed .2 / .3); /up 200

KNOWN ISSUES / LIMITATIONS: see PHASE_14_SECURITY_FINAL.md §6 (D6
enumeration deferred; D7 token move kept; D4 lock can be triggered by
anyone knowing an identifier; production proxies / TLS / HSTS in Phase 16;
nginx header list duplicated by hand).

ENVIRONMENT NOTE: the sandbox disk filled up during the phase (Docker
daemon stopped, one APK build failed); build caches were pruned — no
project data was affected.

NEXT PHASE:
PHASE 15 — Testing & QA
```

## Phase 13 Checkpoint

```
PHASE: 13
STATUS: COMPLETED

BASELINE (before any change): 618 backend tests / 130 API routes / 30
migrations; Phase 12 complete at 5ab6614; audit committed at e3a8dbd.

GATE:
[x] Audit + design: PHASE_13_NOTIFICATIONS_INTEGRATIONS.md (C1–C13;
    D1–D19 approved; as built §24, one reported deviation: §24.3)
[x] Backend: notifications + device_tokens (one forward migration, 31);
    19 types = the approved matrix; server-side recipients; idempotent;
    after-commit (event + listener, both tested); FCM HTTP v1 / log / null
    drivers, queued per device with retries, dead tokens removed; uz / ru
    texts; subscriptions:remind (7 d, 1 d, expired) + notifications:prune
    (12 months / 60 days); 6 routes (136); payment gateway contract +
    manual driver; signed URLs for AWS_PUBLIC_ENDPOINT
[x] Backend 660 tests / 17,570 assertions green (42 Phase 13 feature tests); Pint;
    syntax; OpenAPI valid (136 operations = 136 routes); docs synced;
    migrations none pending (rollback + re-migrate verified on the test DB)
[x] Mutation: 78 mutants — 78 killed (11 first-run survivors: 9 killed by
    sharper tests, 2 removed as dead / redundant code)
[x] Mobile: carpet_mobile_core push + notifications (15 tests); customer
    app 76 tests; organization app 89 tests; analyze clean; release APKs
    of both apps build without google-services.json (POST_NOTIFICATIONS
    declared)
[x] Live (Docker, PUSH_DRIVER=log): 32 / 32
[x] Security: no Firebase / service-account credentials, tokens or
    google-services.json in the repository or apps; push logs carry
    identifiers only; staff payloads without customer data; cross-user
    reads 404; client-chosen recipients refused
[x] Screenshots (Flutter web build against the Docker API): 28 — customer
    and organization notification screens, owner and employee, uz / ru,
    360 / 320 dp, loading / error / empty; no overflow; 14 kept in
    docs/mobile/**/screenshots/p13-*
[x] Docker: 7 core services + optional web frontend healthy (8 / 8); /up
    200; infra:check 5 / 5; schedule: remind hourly, prune daily

BACKEND ADDITIONS (6 routes; 136 in total):
- GET notifications, GET notifications/unread-count,
  POST notifications/{id}/read, POST notifications/read-all,
  POST devices, DELETE devices
- migration 2026_10_07_000001 (notifications, device_tokens)
- commands subscriptions:remind (hourly), notifications:prune (daily)
- google/auth (FCM service-account OAuth2)

DEV DATA (through the API, no reset): two live-check app orders
(GW-2026-000021 / 000022, demo customer at Toza Gilam) taken to payment,
their notifications, and two recorded subscription payments of 199 000
for the demo factory (the demo term now runs to 2027-01-11).

KNOWN ISSUES:
- Real FCM delivery is environment-dependent: no Firebase project,
  service account, google-services.json or device exists here; delivery
  is verified with a faked FCM transport and the log driver.
- Notifications exist from Phase 13 on; earlier order history is not
  back-filled (D8) — the organization Faoliyat feed still shows it, the
  customer app shows it on each order's timeline.
- Rows created before the ordered-id change (development data only) may
  list same-second events in either order.
- Pre-existing, not Phase 13: at 320 dp the customer app's bottom
  navigation wraps "Buyurtmalar" / "Bosh sahifa"; the organization testing
  doc refers to a tool/capture_fixtures.py that the app does not have (its
  Phase 13 fixtures were captured by the live check).
- Development builds only: the DEV banner covers the top-right corner (the
  bell and the mark-all-read action).

DEFERRED (approved): real payment gateway, webhooks, invoices, automatic
renewal, email / SMS / Telegram, OTP, password reset, notification
preferences, Super Admin notification / integration screens, iOS push,
map provider choice (D16), promotions, branch limits, advanced CRM, API
access, storage limits, XLSX / PDF exports, subscription-state filter,
revenue / MRR, 2FA.

NEXT PHASE:
PHASE 14 — Security Audit
```

## Phase 12 Checkpoint

```
PHASE: 12
STATUS: COMPLETED

BASELINE (before any change): 605 backend tests / 16,234 assertions /
127 API routes / 29 migrations; frontend/ empty; clean tree at 7a23832.

GATE:
[x] Audit + design: SUPER_ADMIN_WEB.md (C1–C9; D1–D10 approved, §14;
    as built §15)
[x] Backend G1 dashboard (states via Entitlements on each latest term,
    10 queries), G2 platform ledger + totals, G3 platform audit log (D2
    withholding), G4 8-hour Super Admin tokens (D3), G5 plan snapshot on
    payments (D4; NULL = not recorded, no back-fill), G6 factory plan
    filter (D7), plan features_catalogue
[x] Backend 618 tests / 16,821 assertions (13 new); Pint; syntax;
    OpenAPI valid (130 operations = 130 routes); docs synced; 30
    migrations, none pending (rollback + re-migrate verified on the test DB)
[x] Mutation: 41 mutants — 41 killed (2 first-run survivors killed by
    sharper tests; none equivalent)
[x] Web (frontend/, Next.js 16.3.7, React 19.2): BFF session (sealed
    HttpOnly SameSite=Strict cookie, non-admin tokens revoked), nonce
    CSP, dashboard, factories, owner, subscriptions, plans, payments,
    audit; uz + ru; npm ci / ESLint / tsc / production build clean
[x] Vitest 75; Playwright 18 incl. axe WCAG 2.1 AA on every screen and
    dialog, no console / hydration / CSP errors (Docker stack)
[x] Live checks 1–16 against Docker with SQL cross-checks: 28 / 28
[x] Security scan: no secret / API URL / token in bundles or image;
    headers; CSRF (Server Action with foreign Origin aborted); XSS escaped
[x] Screenshots 1440 / 1280 / 1024 / 768 × 12 states + ru (56, no
    overflow; 5 UI issues found and fixed); 17 kept in docs/web/super-admin
[x] Docker: 7 core services unchanged by default; frontend under profile
    web; 8 / 8 healthy; /up 200; infra:check 5 / 5

BACKEND ADDITIONS (3 routes; 130 in total):
- GET admin/dashboard, admin/subscription-payments, admin/audit-logs
- GET admin/factories?plan_id; GET admin/subscription-plans:
  features_catalogue; super_admin token TTL (AUTH_ADMIN_TOKEN_TTL_MINUTES)
- migration 2026_10_06_000001 (subscription_payments.subscription_plan_id)

DEV DATA (through the API / web, no reset): E2E plans (E2E_T… / E2E_P…)
and factories (E2E Wash …), live-check plans (LIVE_…) and factories
(Live Wash …) with their owners, payments and cancellations; the one
pre-Phase-12 payment keeps "plan not recorded".

KNOWN ISSUES:
- The API's validation / rule messages are English; the web shows its own
  uz / ru message and the API text as "server reply" detail.
- A not-found record inside the admin area renders the not-found page
  with HTTP 200 (streaming has started by then); the API's 404 is shown.
- The Docker image build needs Docker Hub (node:22-alpine); the sandbox
  used a registry mirror and its proxy CA (not part of the repository).
- Development only: the web calls the API over plain HTTP inside the
  Docker network; TLS is Phase 16.

DEFERRED: owners list, employees / customers / orders overviews, reports,
platform settings (D5); subscription-state list filter (D7); revenue /
profit / MRR (D6); 2FA for the Super Admin (Phase 14 candidate).

NEXT PHASE:
PHASE 13 — Notifications & Integrations
```

## Phase 11 Checkpoint

```
PHASE: 11
STATUS: COMPLETED

BASELINE (before any change): 535 backend tests / 14,196 assertions /
113 API routes / 28 migrations; clean tree at 152943e (design e1f669f).

GATE:
[x] Audit + design: SUBSCRIPTION_SAAS.md (X1–X7; D1–D11 approved)
[x] Entitlements from the dates on every request (trialing / active /
    past_due + SUBSCRIPTION_GRACE_DAYS / expired / cancelled / none),
    memoised per request; hourly subscriptions:sync persists + audits
[x] Feature catalogue in code (analytics, exports, advanced_reports,
    max_employees) valued in subscription_plans.limits; no plan codes
[x] Gates: read-only 403 subscription_read_only on every organization
    write (previews stay open); feature:<key> 403 feature_not_in_plan;
    D5 advanced report periods; employee limit 422 plan_limit_reached
    under a factory lock; gate order binding → permission → subscription
[x] D10: read-only factories take no new app orders (directory,
    profile, estimate accepts_orders false; customers keep their orders)
[x] Ledger: subscription_payments (1 forward migration; rollback tested
    on the test DB); Super Admin API: plans, assign / change, payments
    (renewal), cancel; factory creation requires a plan (D1)
[x] Organization: context.subscription, GET organization/subscription,
    CSV exports (payments / expenses / report; BOM, formula guard,
    streamed, 10/min) over the Phase 10 query classes
[x] Backend 605 tests / 16,234 assertions (70 subscription tests incl.
    write sweep, two-connection limit and assignment concurrency, export
    reconciliation, query counts); Pint; syntax; OpenAPI valid (127
    unique operationIds); docs synced
[x] Mutation: 85 mutants — 85 killed (7 first-run survivors each killed
    by a new or sharpened test; none equivalent)
[x] Organization app: Obuna screen, banners (past due / read-only),
    feature-unavailable, period locks, employee limit, Share CSV; uz + ru
[x] Flutter: org 82 + 6 live, customer 68, core 7; analyze / format clean
[x] Live verification 1–9 against Docker (45 checks); EXPLAIN on export
    and entitlement queries
[x] Web build screenshots (uz / ru, 360 / 320 dp; owner, restricted
    employee, feature unavailable, limit reached, read-only, loading,
    error, empty — 108 shots, 26 kept as p11-*); release APK (HTTPS only,
    INTERNET only, 0.9.0+1 unchanged, debug-signed without key.properties)
[x] Security scan clean; Docker 7/7 healthy, /up 200, infra:check 5/5

BACKEND ADDITIONS (14 routes; 127 in total):
- admin/subscription-plans (GET, POST), /{plan} (GET, PATCH),
  /{plan}/activate, /{plan}/deactivate
- admin/factories/{factory}/subscription (GET, POST), /payments, /cancel
- organization/subscription; organization/exports/payments | expenses | report
- organization/context: subscription; admin factories: subscription;
  POST admin/factories: subscription_plan_id (+ subscription_payment)
- audit: subscription.assigned / plan_changed / renewed / cancelled /
  status_changed, subscription_payment.recorded,
  subscription_plan.created / updated / activated / deactivated

DEV DATA (via the Super Admin API, no reset): the three plans got the
feature keys; factory 3 (smoke) on STARTER (trial) with one employee added
for the limit check; one manual payment on the demo factory; factory 2
keeps no subscription (read-only, D1).

KNOWN ISSUES:
- The export reads 500 rows per query; very large ranges re-sort per
  chunk (acceptable at one factory's volume).
- Local Docker only: private-media signed URLs carry `minio:9000`
  (unchanged from Phase 10).
- Release signing needs android/key.properties (not in the repo).

NEXT PHASE:
PHASE 12 — Super Admin Web Application (Next.js)
```

## Phase 10 Checkpoint

```
PHASE: 10
STATUS: COMPLETED

BASELINE (before any change): 480 backend tests / 11,546 assertions /
102 API routes / 28 migrations; clean tree at 10edf7d (design 0e0f489).

GATE:
[x] Design + audit: FINANCE_ANALYTICS.md (X1–X7, D1–D5 approved)
[x] Report periods: ReportPeriod (today / week Mon–Sun / month / quarter /
    year / custom ≤ 366 days, Asia/Tashkent, previous / next by the server);
    plain from/to still works
[x] Expenses: CRUD + private receipt (jpg/png/webp/pdf ≤ 5 MB, 30-min
    signed URL), soft delete, audit, expenses.* permissions
[x] Refunds: POST orders/{order}/refunds (payments.create), capped by the
    credit under a row lock (no_credit / refund_exceeds_credit), audit
    payment.refunded, staff_actions.refund.max_amount; no payment voiding
[x] Dashboard: by_method (4 rows), expenses_by_category, credits; existing
    fields unchanged; journal takes the same periods
[x] Analytics (analytics.view): trend (day/week/month buckets, zero-filled),
    services (share_bp, reconciliation to billed value), customers (top
    customers only with customers.view)
[x] No migration (schema unchanged: 28 migrations, 0 pending)
[x] Backend 535 tests / 14,196 assertions (55 new finance tests incl.
    two-connection refund concurrency; security sweep covers every new
    endpoint); Pint; syntax; OpenAPI valid (113 unique operationIds);
    docs synced
[x] Mutation: 101 mutants — 99 killed, 2 logically equivalent, 0 others
[x] Organization app: report (periods, methods, categories, receivables /
    credits drill-downs), expenses (list / form / detail / receipt),
    refund sheet, analytics; journal on server periods; uz + ru
[x] Flutter: org 62 + 4 live, customer 68, core 5; analyze / format clean;
    live contract against Docker (owner, employee, other factory)
[x] Web build screenshots (uz / ru, 360 / 320 dp, owner / employee, empty,
    zero, large, long text); release APK (HTTPS only, INTERNET only)
[x] Security scan clean; Docker 7/7 healthy, /up 200, infra:check 5/5

BACKEND ADDITIONS (11 routes; 113 in total):
- GET/POST organization/expenses, GET/PUT/DELETE organization/expenses/{id},
  POST/DELETE organization/expenses/{id}/receipt
- POST organization/orders/{order}/refunds
- GET organization/analytics/trend | services | customers
- dashboard / payments journal: ?period=&date= (+ from/to), period echo
- dashboard: by_method, expenses_by_category, credits
- staff order detail: staff_actions.refund {max_amount}
- audit: payment.refunded, expense.created / updated / deleted /
  receipt_updated / receipt_removed

KNOWN ISSUES:
- Local Docker only: private-media signed URLs carry the internal host
  `minio:9000`, so receipt previews (like logos / avatars) cannot load in a
  browser or device against the dev stack; the screen falls back to
  "Chekni yuklab boʻlmadi". Production storage has a public endpoint.
- Release signing needs android/key.properties (not in the repo).
- No Android device / emulator here (build + widget tests + web build).

NEXT PHASE:
PHASE 11 — Subscription / SaaS
```

## Phase 9 Checkpoint

```
PHASE: 9
STATUS: COMPLETED

BASELINE (before any change): 468 backend tests / 10,088 assertions /
99 API routes / 28 migrations; clean tree at 0f133f9;
mobile-app-organization empty.

GATE:
[x] Audit + reconciliation: ORGANIZATION_MOBILE_APP.md (R1–R12, G1–G6)
[x] Backend gaps (additive, no migration): context factory, orders/summary,
    ?attention= + list flags, staff_actions, organization/activity,
    organization/payments journal; 12 new tests; 49/51 mutants (2 equivalent)
[x] Shared client core mobile-packages/carpet_mobile_core (customer app
    re-exports it; its 68 tests unchanged)
[x] Organization app: auth / session, permission-driven navigation and
    route guard, work queue, orders (search / filters / pages / detail /
    server actions / measurement / final price / payments), manual orders,
    customers, payments journal, services and prices, employees and
    permissions, factory profile / settings / hours, report, activity,
    language, password; offline read cache
[x] uz (Latin ʻ/ʼ) + ru; 189 980 soʻm; +998; Asia/Tashkent
[x] flutter analyze / format clean; 39 org tests (unit, widget, 116-render
    screen tour, journeys A–F, live contract ×2) + 68 customer + 5 package
[x] Release APK and web build; 104 screenshots (uz / ru, 360 / 320 dp,
    owner / employee), findings fixed
[x] Backend 480 tests; Pint; syntax; OpenAPI valid; docs synced;
    Docker 7/7 healthy, /up 200, infra:check 5/5; security scan clean

BACKEND ADDITIONS (3 routes; 102 in total):
- GET organization/orders/summary, GET organization/activity,
  GET organization/payments
- organization/context: factory {id, display_name, status}
- organization/orders: ?attention=, rows: finally_priced,
  awaiting_final_confirmation
- staff order detail: staff_actions
- ChangeOrderStatus::conditionViolation (one definition, reused)

TESTS:
Backend passed: 480 / failed: 0 / assertions: 11,546
Flutter passed: 112 / failed: 0 (org 39 incl. 2 live, customer 68, core 5)
Mutation: 49 / 51 caught (Q32, Q35 logically equivalent — documented)

KNOWN ISSUES:
- No Android device / emulator here: secure storage, dialer and keyboard
  behaviour are verified by build + widget tests + the web build only.
- Push notifications are Phase 13 (in-app activity feed meanwhile).
- The live test and the screenshot setup created demo orders / one
  customer in the development database (by design; dev data only).
- Backend messages are English; the app localizes by status / field / code
  and shows the server message as detail for rule refusals.
- Release signing needs android/key.properties (not in the repo).

NEXT PHASE:
PHASE 10 — FINANCE & ANALYTICS
```

## Decisions required (raised in Phase 9)

- "Manager": a permission preset in the UI, or none (no new role).
- Staff confirmation of the final price on the customer's behalf
  (`orders.status_update`): keep, or restrict to owners.
- The seven work-queue categories (OrderAttention) — confirm definitions.
- Payments journal totals count completed rows only — confirm.

## Phase 8 Checkpoint

```
PHASE: 8
STATUS: COMPLETED

BASELINE (before any change): 459 backend tests / 9,548 assertions /
97 routes / 28 migrations; clean tree at 8b23fed; no client code.

GATE:
[x] Audit + design: CUSTOMER_MOBILE_APP.md (C1–C8), docs/mobile/*
[x] Flutter app (mobile-app-customer): auth, home, directory (search,
    nearby, map), factory profile, 3-step order wizard with live server
    estimate, order detail + timeline, final-price confirm / decline,
    cancel where allowed, payment state, history, addresses (map picker),
    profile, avatar, language, password, activity feed
[x] Uzbek (Latin) + Russian; UZS and +998 formatting; Asia/Tashkent times
[x] No business calculation in the client; server decides actions
[x] Token in secure storage; 401 → sign-out; no secrets or production URL
[x] flutter analyze / format clean; 68 Flutter tests + live contract test
[x] Release APK built; web build visually checked (uz + ru)
[x] Backend: 6 additive gaps (G1–G6) + final_priced history event;
    468 tests; 14/14 mutants; OpenAPI valid; no migrations
[x] Docker 7/7 healthy, /up 200, infra:check 5/5

BACKEND ADDITIONS (2 routes; 99 in total):
- GET factories (browse / search), GET customer/notifications
- customer order list: payment_state, awaiting_final_confirmation, ?state=
- customer order detail: customer_actions, factory.phone
- error `code` for customer_blocked / factory_not_accepting_orders
- final pricing writes a final_priced history event
- DemoOrderScenariosSeeder (local only)

TESTS:
Backend passed: 468 / failed: 0 / assertions: 10,088
Flutter passed: 68 / failed: 0 (+1 live contract test, passed against the dev API)

KNOWN ISSUES:
- No Android device/emulator in this environment: permissions dialogs,
  camera and secure storage are verified by build + tests only.
- Push notifications, stored read state: Phase 13. In-app payment: D3 /
  Phase 13. OTP / password reset: D4.
- Backend messages are English; the app localizes by status / field / code.
- Public OSM tiles are for development; production needs MAP_TILE_URL.
- CORS allows any origin in development (framework default): restrict with
  the web apps (Phase 12/16).
- Release signing needs android/key.properties (not in the repo).

NEXT PHASE:
PHASE 9 — ORGANIZATION MOBILE APPLICATION
```

## Decisions required (raised in Phase 8)

- **Navigation (C3):** addresses under Profile instead of a bottom tab.
- **Maps (C4):** OSM raster via flutter_map; choose a production tile
  provider (or MapLibre vector) — `MAP_TILE_URL`.
- **Notifications (C2):** derived feed now; push + server read state in
  Phase 13.
- **Delivery charge:** the app adds the factory's pickup / delivery
  service line (priced by the server) when a leg is chosen. Confirm, or
  move this rule into the backend (recommended before more clients).
- **Messenger contacts:** add Telegram / WhatsApp fields to the factory
  profile (organization app) if wanted.
- **Uzbek script:** Latin with ʻ / ʼ; Cyrillic Uzbek not planned.

## Phase 7 Checkpoint

```
PHASE: 7
STATUS: COMPLETED

BASELINE (before any change): 417 tests / 7,187 assertions / 76 routes /
24 migrations; clean tree at 8b2cd6a; 7/7 services healthy.

GATE:
[x] Audit + reconciliation documented: ORDER_MANAGEMENT.md (O1–O11)
[x] Customer and manual order creation through one pipeline (PlaceOrder)
[x] Items add / update / remove with editability matrix; measurements;
    finalization; final-price confirmation before washing
[x] Accept / reject / cancel with mandatory reasons; progress statuses;
    invalid transitions 422; terminal states never reopened
[x] Immutable status history (factory, actor role, metadata; DB trigger)
[x] Payments per order; cancelled / rejected owe nothing (paid → credit)
[x] Staff list: filters, search, pagination, constant query count
[x] Customer view without internal notes / actors; own orders only
[x] Audit for every mutation; no secrets in audit metadata
[x] Tenant isolation (route binding, query scopes, domain checks,
    composite FKs); mass assignment → 422
[x] PostgreSQL tests green; Phases 1–6 regression green
[x] Mutation check 37/37 (+1 documented equivalent mutant)
[x] OpenAPI valid; docs sync test green; Pint; php -l; config/route cache
[x] Live smoke through nginx; dev DB migrated forward unchanged

MIGRATIONS (4 new, 0 new tables):
- order_status_histories: factory_id (composite FK), metadata, append-only trigger
- orders: final_confirmed_at/by, confirmation + status consistency CHECKs
- orders: generated remaining/credit — cancelled / rejected owe nothing
- orders: order_number trigram index

ENDPOINTS (21 new; 97 in total): see docs/api/v1/orders.md.

TESTS:
Passed: 459
Failed: 0
Assertions: 9548
(42 new; mutation 37/37.)

KNOWN ISSUES:
- Larastan/PHPStan still blocked here (run in CI).
- Item photo upload deferred (not in the Phase 7 instructions).
- Refunds (settling credit, e.g. after a cancellation with prepayment):
  Phase 10.

NEXT PHASE:
PHASE 8 — CUSTOMER MOBILE APPLICATION
```

## Decisions required (raised in Phase 7)

- **Final-price confirmation** (O1): required before washing; customer in
  the app or staff on the customer's behalf (recorded). Confirm.
- **Customer cancel window**: pending / accepted, or declining the final
  price while measuring. Later only via the factory. Confirm.
- **Mandatory reasons** for reject and cancel (≥ 3 chars, customer-visible).
- **Completion without full payment** (O5): the remainder stays a
  receivable. Confirm (alternative: block completion until paid).
- **Cancelled orders** (O4): owe nothing; payments become credit to refund.
- **Photo upload** deferred; **customers cannot edit items** (staff only).
- **Order identifiers** (O12): integer ids + sequential order numbers kept
  (all lookups scoped; foreign ids → 404). Confirm, or switch to opaque ids
  before the mobile apps ship.

## Phase 6 Checkpoint

```
PHASE: 6
STATUS: COMPLETED

BASELINE (before any change): 347 tests / 6,087 assertions / 71 routes /
21 migrations; clean tree at 4daa65b; 7/7 services healthy.

GATE:
[x] Audit + reconciliation documented: PRICING_ENGINE.md (E1–E10)
[x] One canonical engine (PricingEngine over OrderCalculator); no duplicate tables
[x] sqm / piece / fixed / additional / delivery; price history; snapshots
[x] Inactive and unpriced services refused for new calculations
[x] Area, quantity, half-up rounding, subtotal, extras, delivery, discount,
    minimum order, total ≥ 0, estimate, final, difference, paid, remaining, credit
[x] Clients cannot send prices, totals, discounts (public) or factory ids
[x] Tenant isolation (query, domain, policy, DB, HTTP); suspended factory rules
[x] Audit: price changes, minimum setting, order discount, final pricing
[x] PostgreSQL tests green; Phases 1–5 regression green
[x] Mutation check 27/27 (+1 documented equivalent mutant)
[x] OpenAPI valid; docs sync test green; Pint; php -l; config/route cache
[x] Live smoke through nginx; dev DB migrated forward unchanged

MIGRATIONS (3 new, 0 new tables):
- orders: minimum_order_amount snapshot, estimated/final_minimum_adjustment,
  total/final/minimum CHECKs
- orders: remaining_amount = max(payable − paid, 0), new credit_amount (generated)
- triggers: order item snapshots immutable; finished calculations frozen;
  minimum snapshot immutable

ENDPOINTS (5 new; 76 in total):
- POST factories/{factory}/estimate (public, 30/min)
- POST organization/pricing/preview (pricing.view)
- GET  organization/orders/{order}/calculation (orders.view)
- POST organization/orders/{order}/calculation/preview (orders.view)
- GET  customer/orders/{order}/calculation (own orders)
- plus ?at= on GET organization/services/{service}/prices; credit_amount on
  order summaries

TESTS:
Passed: 417
Failed: 0
Assertions: 7187
(70 new; mutation 27/27.)

VERIFIED LIVE (nginx, dev DB): public estimate 123,200 (7.35 m² × 12,000 +
20,000 + 15,000); minimum 100,000 top-up 25,000 → 115,000; staff 10 %
preview 122,000 discount (delivery untouched); discount 1 UZS over →
422; client unit_price/total → 422; price 12,000 → 15,000: new estimate
110,250, as-of lookup 12,000; demo order 1: estimate 179,000 / final
189,980 / +10,980 / paid; customer view identical; cross-tenant 404;
suspended factory estimate 404 / preview 403; audit entries present.
7/7 healthy, /up 200, infra:check 5/5.

KNOWN ISSUES:
- Larastan/PHPStan still blocked here (run in CI).
- Refunds (to settle a credit) are recorded in Phase 10; until then a
  credit is shown, not paid out.
- Order-level discount setting has no endpoint yet (order workflow, Phase 7).

NEXT PHASE:
PHASE 7 — ORDER MANAGEMENT
```

## Decisions required (raised in Phase 6)

- **Minimum order rule** (E1): implemented as a top-up of cleaning + extras
  − discount, delivery excluded, snapshotted per order. Confirm, or choose
  "refuse orders below the minimum" instead.
- **Fixed discount above the eligible base** (E3): now refused when set;
  capped only if the base later shrinks. Confirm.
- **Public estimate without login** (E5): prices are already public; confirm
  estimates may stay public (rate-limited).
- **Overpayment** (E2): shown as customer credit; settled by refund (Phase
  10). Confirm credit is never auto-applied to another order.


## Phase 5 Checkpoint

```
PHASE: 5
STATUS: COMPLETED

GATE:
[x] Audit of Phases 0–4 before any change (docs, schema, code, tests, routes, stack)
[x] Reconciliation documented: CUSTOMER_MANAGEMENT.md (P1–P15), nothing duplicated
[x] Customer app API: profile, avatar, address book, own order history
[x] Factory customer management: e-mail/address/source/status, statistics,
    block/unblock, indexed search (name/phone/e-mail), type/status/balance filters
[x] Walk-ins never become users; phone match never merges (verified phone only)
[x] Money derived from orders only; financial fields never writable (422)
[x] Four isolation layers tested (middleware, query scope, policy, DB constraints)
[x] Audit for every customer change; values of private fields not logged
[x] Tests pass on the PostgreSQL test DB; dev DB untouched by tests
[x] Mutation check 22/22
[x] OpenAPI valid and in sync; markdown for every endpoint
[x] Phases 1–4 intact; forward-only migrations

MIGRATIONS (3 new; dev DB counts and user rows identical before/after;
rollback + re-migrate verified on the test DB):
- factory_customers: email, address_line, lat/lng, source, status,
  blocked_at, blocked_reason (+ CHECKs, index)
- pg_trgm GIN search index on factory_customers (name, phone, email)
- factories coordinates CHECK fixed (Phase 3 NULL-logic gap)

ENDPOINTS (14 new; 71 in total):
- Customer (11): GET/PATCH customer/profile; POST/DELETE customer/profile/avatar;
  GET/POST customer/addresses; GET/PATCH/DELETE customer/addresses/{id};
  POST customer/addresses/{id}/default; GET customer/orders
- Organization (3): GET customers/{id}/statistics (customers.view);
  POST customers/{id}/block, …/unblock (customers.update)
- No new permissions were needed.

TESTS:
Passed: 347
Failed: 0
Assertions: 6087
(45 new; mutation 22/22. Pint passes; php -l 286 files; config/route cache
OK; OpenAPI lint valid.)

VERIFIED LIVE (through nginx, dev DB — deterministic smoke data kept as
demo data, phones +99890777xxxx, factory "Phase 5 Smoke Wash"):
- Super Admin → factory + owner; owner → employee (403 before grant, 200
  after customers.* grant); employee created two walk-ins (duplicate phone
  → 422); two customers registered; addresses (first default, default moved,
  delete default → oldest promoted); profile updated, phone change → 422,
  outstanding write → 422; search by e-mail and phone digits; Factory 2
  owner → this factory's customer 404; block + zero statistics; audit trail
  of 8 actions; other customer → address 404; owner → customer/profile 403;
  demo customer history shows orders without internal notes.
- 7/7 services healthy, /up 200, infra:check 5/5.

KNOWN ISSUES:
- Larastan/PHPStan still blocked in this build environment (run in CI).
- Customer self-deactivation / account deletion not offered (no approved
  policy) — see decisions.
- Phone changes wait for OTP (D4); unverified app customers get a separate
  record at a factory where a walk-in with their phone exists (by design).

NEXT PHASE:
PHASE 6 (roadmap numbering to confirm — see decisions)
```

## Decisions required (raised in Phase 5)

- **Account deletion / self-deactivation** for customers (app stores
  require an in-app deletion path). Needs a retention policy: what happens
  to the account, factory records and order history.
- **Phone number change** needs OTP verification (D4 — SMS provider).
- **Super Admin access to customer data** — none today; define what
  platform support may see.
- **Roadmap numbering:** the Phase 5 instructions place Order Management /
  Calculation in Phase 8 and the customer Flutter app in Phase 14, while
  IMPLEMENTATION_PLAN.md lists Phase 6 Pricing Engine, 7 Orders, 8 Customer
  app. Please confirm the Phase 6 scope.
- Defaults chosen (changeable): 20 addresses per customer; deleting the
  default promotes the oldest remaining address; blocked customers keep
  full history.


## Phase 4 Checkpoint

```
PHASE: 4
STATUS: COMPLETED

GATE:
[x] Factory profile, logo, settings, working hours (validated) — owner/permitted employee
[x] Factory status ACTIVE/SUSPENDED by Super Admin, reason + audit, nothing deleted
[x] Super Admin: factories (list/search/filter/create/view/update/suspend/activate)
[x] Super Admin: owners (created with factory; view/update/suspend/activate/reset password)
[x] Owner-only employee management; zero default permissions; grants/revokes
[x] Services + price catalog (create/edit/(de)activate/reorder/price history/snapshots kept)
[x] Customers (walk-in + registered, search/filter, orders, payments, spending, outstanding)
[x] Dashboard with exact metric definitions (business timezone)
[x] Public directory + nearby search (Haversine), safe fields only
[x] Audit log (who/factory/action/target/time/metadata; no secrets)
[x] Every endpoint under /api/v1, envelopes, Form Requests, Actions, tenant context
[x] factory_id / role / owner_id never accepted from the client (422 or ignored, tested)
[x] Tests pass on PostgreSQL test DB; dev DB untouched by tests
[x] Mutation check 20/20
[x] OpenAPI valid (redocly) and in sync with routes (tested); markdown per endpoint
[x] Documentation updated; forward-only migrations; Phases 1–3 verified

MIGRATIONS (4 new, forward-only; applied to dev DB with row counts and user
rows unchanged; rollback + re-migrate verified on the test DB):
- users.first_name/last_name; factories.secondary_phone/city/district/
  accepts_orders; audit_logs; factory_customers phone uniqueness narrowed
  to walk-in records.

ENDPOINTS (50 new; 57 in total):
- Public: GET factories/nearby, GET factories/{id}
- Admin (11): factories index/store/show/update/suspend/activate;
  factory-owners show/update/suspend/activate/reset-password
- Organization (37): profile (3), settings + working hours (4),
  permissions catalog (1), employees (12), services (7), prices (2),
  customers (6), dashboard (1), audit-logs (1)
  Permission per endpoint: docs/architecture/FACTORY_MANAGEMENT.md §3.

SECURITY:
- Routing tests: every organization route (except context) declares a
  can:<permission>; every admin route is role:super_admin; public routes
  are read-only.
- Sweeps over all 37 Phase 4 organization operations: zero-permission employee 403
  and no data change; no token 401; customer / Super Admin 403; suspended
  factory 403 for owner and fully-permitted employee; another factory's
  record ids 404 and no data change.
- Employees can never create/update/delete employees or change
  permissions, whatever they are granted; owner-only permissions cannot
  be granted (422).
- Suspend / password reset revoke every token immediately.
- Resources are allow-lists; the public profile never exposes legal name,
  owner, employees, finances, permissions, audit or subscription.

TESTS:
Passed: 302
Failed: 0
Assertions: 4729
(100 new: Feature/FactoryManagement 91, Unit 6, routing conventions 3;
authorization 24, tenant isolation 8, privileged-field/mass-assignment 6.
Mutation check: 20/20 deliberately broken Phase 4 controls caught.
Pint passes; php -l 259 files; config/route cache OK.)

VERIFIED LIVE (through nginx, dev DB):
- Super Admin created "Phase 4 Smoke Wash" + owner; owner logged in
  (33 permissions in own factory); working hours set (overnight → 422);
  service with price 12,000 → 13,000; employee created (factory_id → 422)
  with zero permissions (403), owner-only grant → 422, services.view grant
  → 200; other factory's employee → 404; nearby search found it at
  0.99 km without legal_name; dashboard in Asia/Tashkent; audit trail of
  8 actions; suspend → owner 403 + public 404; activate → 200.
- Phases 1–3 intact: 7/7 services healthy, /up 200, infra:check 5/5,
  full previous suite green.

KNOWN ISSUES:
- Larastan/PHPStan still blocked in this build environment (GitHub
  archive downloads return 403); run it in CI.
- nginx resolves the app container address at start: after the app
  container is recreated, nginx must be restarted (seen once in this
  sandbox after a Docker daemon restart). Dev-only; a `resolver` directive
  would remove it.
- Logo URLs are signed per response (30 min); clients must not cache them
  longer.
- Refunds are read by the dashboard but cannot be recorded yet (Phase 10).

NEXT PHASE:
PHASE 5 (scope to confirm)
```

## Decisions required (raised in Phase 4)

- **Phase 5 scope:** the Phase 4 instructions included full employee and
  permission management, which the plan had assigned to Phase 5. Confirm
  what Phase 5 should now contain (suggested: ownership transfer,
  permission presets, invitation/first-login flow once an SMS/email
  channel is decided under D4 — or move straight to the pricing engine).
- **Public contact data:** the public profile shows the factory's phones
  and email (business contacts). Confirm, or restrict to phone only.
- **Customer–factory linking:** a walk-in record is claimed by phone only
  when the app customer's phone is verified; phone verification needs an
  OTP channel (D4). Until then app customers get a separate linked record
  (no data loss, possible duplicate card for the factory).
- **Owner reset password:** the admin sets the password and hands it over
  out of band (no SMS/email flow yet, D4).


## Phase 3 Checkpoint

```
PHASE: 3
STATUS: COMPLETED

GATE:
[x] Final domain model documented      (DATABASE_DESIGN.md, 9 conflicts resolved in §0)
[x] PostgreSQL test DB configured      (carpet_platform_test + "_test" guard)
[x] Factory/tenant model works         [x] Owner relationship works
[x] Employee model works               [x] Customer model works
[x] Customer addresses work            [x] Services work
[x] Pricing foundation works           [x] Price snapshots work
[x] Order foundation works             [x] Order items work
[x] Measurement model works            [x] Order status history works
[x] Payments foundation works          [x] Expenses foundation works
[x] Subscription foundation works      [x] Tenant isolation tests pass
[x] Financial calculation tests pass   [x] PostgreSQL tests pass
[x] No development database touched by tests (verified before/after counts)
[x] Documentation updated              [x] PROJECT_STATE.md updated
[x] Phase checkpoint created

DECISIONS APPLIED (final):
- D1 Employee management: owner-only; never a grantable permission.
- D2 Employee permissions: zero by default; explicit grants only.
- D3 Tests on PostgreSQL in a dedicated *_test database, guarded.

DOMAIN MODEL:
- 15 new tables: customer_profiles, customer_addresses, factories,
  factory_working_hours, employees, employee_permissions, factory_customers,
  services, service_prices, orders, order_items, order_status_histories,
  payments, expenses, subscription_plans, subscriptions, media
  (28 tables in total with identity/framework tables).
- User = identity; Factory = tenant; Owner = factories.owner_id;
  Employee = employees row + explicit grants; Customer = customer_profiles
  (platform) and factory_customers (each factory's own record; also covers
  phone/walk-in customers of manual orders).
- Money: whole UZS BIGINT everywhere; lengths numeric(8,2), quantities
  numeric(12,4); integer-only arithmetic in PHP (no floats, no bcmath).
- Price snapshot: items store unit price + price row + service name/kind/unit
  when added; estimate and final use it; price history append-only.
- Orders: estimated_* and final_* totals side by side; paid_amount;
  remaining_amount generated; order numbers GW-YYYY-NNNNNN.
- Lifecycle: OrderStatus state machine (12 states, BUSINESS_RULES §10),
  every transition in order_status_histories.

INTEGRITY (enforced by PostgreSQL itself):
- 44 CHECK constraints: total = subtotal + additional + delivery − discount,
  area = length × width, amount = round(quantity × unit price), non-negative
  money, unit rules (fixed = 1, piece = whole), enum values.
- 6 composite tenant foreign keys: an order's customer, an item's service,
  an item's price (must belong to that service) and a payment's order can
  never cross factories.
- Partial unique indexes: one current price per service, one live
  subscription per factory, one non-deleted factory per owner, one current
  employment per user, unique customer phone per factory, one default address.
- Restrict deletes on history; soft deletes only on factories, employees,
  factory_customers, services, expenses (DATABASE_DESIGN §5).

TENANT ISOLATION:
- BelongsToFactory scope + create stamping + cross-tenant write refusal +
  factory_id immutability; EloquentFactoryMembershipResolver; OrderPolicy,
  CustomerAddressPolicy.
- Proven at query, write, policy and HTTP level: Owner A / Employee A get
  404 for Factory B's order; Customer A gets 403 for Customer B's order and
  address; factory staff never read a customer's address book.

TESTS:
Passed: 202
Failed: 0
(1485 assertions on PostgreSQL 16 in the app container. 85 new in Phase 3:
tenant isolation 10, membership resolver 8, pricing 11, payments 5,
lifecycle 12, database integrity 12, soft deletes 6, relationships 5,
calculator units 10, demo seeder 2, registration profile 1, routing 1,
test-DB isolation 2. Mutation check: 14/14 deliberately broken Phase 3
controls caught. Pint passes; php -l on 165 files; config/route cache OK.)

VERIFIED LIVE:
- Phase 3 migrations applied forward to the existing dev DB (Phase 2 customer
  got a backfilled profile; users untouched); rollback/re-migrate clean.
- Demo data via domain actions; through nginx: owner → factory 1 with 33
  permissions, employee A → orders.view/update/measure, employee B →
  payments.view/create, customer → 403. Order GW-2026-000001 completed at
  189,980 UZS, paid 100,000 + 89,980, remaining 0.
- Phase 1/2 intact: 7/7 healthy, /up 200, infra:check 5/5, auth suite green.

KNOWN ISSUES:
- Larastan/PHPStan still blocked in this build environment (GitHub archive
  downloads return 403); run it in CI.
- No HTTP endpoints for the new domain yet (by design: Phase 4+). Domain
  actions return DomainRuleViolation, to be mapped to 422 by the API.
- Refund recording, minimum-order application and promotions are
  documented and deferred to their phases (DATABASE_DESIGN §14).

NEXT PHASE:
PHASE 4 — Factory Management
```

## Decisions to confirm (raised in Phase 3)

- **Price snapshot timing (money):** the price is locked when an item is
  added to the order, and the final calculation reuses it — the customer
  pays the quoted rate even if the factory changes prices before measuring.
  Items the factory adds later use the price at that moment.
- **Discount base (money):** discounts apply to subtotal + additional
  services, never to delivery; percentages are stored in basis points.
- **Remaining amount below zero:** if the final measurement comes out below
  a prepayment, the order shows a negative remaining amount (refund owed)
  rather than blocking final pricing.
- **Suspended factory:** owner and employees lose organization access
  entirely (403) until reactivated; subscription-expiry read-only mode is a
  separate rule for Phase 11.

## Phase 2 Checkpoint

```
PHASE: 2
STATUS: COMPLETED

COMPLETED:
- Laravel 12 REST API foundation under /api/v1 with Sanctum.
- Customer registration, login, logout, me, change-password — working
  end to end through nginx on PostgreSQL.
- Role, permission, authorization and tenant-context foundations.
- Uniform response envelope and exception handling; rate limiting;
  security headers; request ids; structured JSON + security-event logging.
- Env-driven Super Admin seeding; catalog seeders.
- API docs (OpenAPI 3.1 + markdown) enforced in sync by tests.
- Architecture docs: AUTHENTICATION.md (new), MASTER_ARCHITECTURE,
  BUSINESS_RULES, DATABASE_DESIGN, IMPLEMENTATION_PLAN, README updated.
- Phase 1 still fully working: 7/7 services healthy, /up 200, infra:check
  5/5 (PostgreSQL, Redis, queue round trip, fresh scheduler heartbeat,
  private MinIO bucket).

AUTHENTICATION:
- Sanctum bearer tokens, one per device, explicit expires_at (30 days,
  AUTH_TOKEN_TTL_MINUTES), `cp_` prefix, daily pruning of expired tokens.
- POST register (always CUSTOMER), POST login (phone in any common format
  or email), POST logout (current token only), GET me, POST change-password
  (revokes all other tokens, keeps the current one).
- Login: same 401 + same hashing work for unknown account and wrong
  password (no enumeration); suspension revealed only after a correct
  password; suspended users' existing tokens stop working immediately.
- Prepared, not exposed: password reset, email verification, phone
  verification/OTP (columns + documented design; no SMS provider — D4).

ROLES:
- UserRole enum: super_admin, factory_owner, employee, customer; stored on
  users.role with FK to the roles catalog (DB rejects unknown roles).
- Only CUSTOMER self-registers. role/status/permissions/factory_id/owner_id/
  employee_id/is_admin in registration -> 422; role/status not
  mass-assignable; set only via forceFill by server-side code.
- Surfaces: /admin (super_admin), /organization (factory_owner, employee +
  tenant context), /customer (from Phase 7).

PERMISSIONS:
- All 33 requested permissions as the Permission enum (dot keys, e.g.
  orders.view), mirrored in the permissions table.
- Resolution: SUPER_ADMIN all; FACTORY_OWNER all, only inside own factory;
  EMPLOYEE only granted ones; CUSTOMER none. Owner-only (never grantable to
  employees): employees.create/update/delete.
- Tenant context: FactoryMembershipResolver -> FactoryMembership ->
  request-scoped TenantContext -> Gate. Client-supplied factory ids ignored
  (tested). Null resolver until Phase 3 (organization endpoints return 403).

SECURITY:
- bcrypt passwords (8–72 chars, letter + number; admin seed 12+ complex);
  never returned or logged (tested against response bodies and log records).
- Rate limits: login 5/min per account+IP and 30/min per IP (CGNAT-safe,
  tested); register 5/min + 30/h per IP; change-password 5/min per user;
  API 120/min per user, 60/min per guest IP.
- Errors: 401/403/404/405/422/429/500 in one envelope; 404 never names
  models/routes; 500 with APP_DEBUG=false exposes no SQL, paths, secrets or
  traces (tested).
- Headers: nosniff, X-Frame-Options DENY, Referrer-Policy no-referrer,
  Cache-Control no-store; no X-Powered-By (expose_php=Off + nginx);
  exactly one copy of each through nginx.
- Security events (registered, login succeeded/failed, logout, password
  changed) -> JSON security log; failed logins store an HMAC fingerprint,
  not the phone/email.
- Mutation check: 12/12 deliberately broken security controls were caught
  by the test suite.

API:
- 7 endpoints: POST auth/register, POST auth/login, POST auth/logout,
  GET auth/me, POST auth/change-password, GET admin/permissions,
  GET organization/context.
- OpenAPI 3.1 validated with Redocly (0 errors); ApiDocumentationTest keeps
  openapi.yaml and docs/api/v1/*.md equal to the implemented routes.
- Tests assert: every API route is under /api/v1; the only self-registration
  route is auth/register; every non-public route has auth:sanctum + active.

DATABASE:
- roles (catalog, rows shipped in migration), permissions (catalog),
  users reshaped to identity-only (phone E.164 unique, email nullable
  unique, role FK, status, phone/email verified_at, last_login_at),
  personal_access_tokens (Sanctum). sessions table removed (stateless API).
- Stock users migration edited in place (announced in Phase 1, local dev
  DBs only; run migrate:fresh --seed once). Migrations are append-only from
  now on.
- Verified on PostgreSQL 16: migrate:fresh --seed -> 4 roles,
  33 permissions, 1 Super Admin from env.

TESTS:
Passed: 117
Failed: 0
(1152 assertions; identical in the app container on PHP 8.4.26 and on the
host on PHP 8.4.19. 108 new in Phase 2: auth 53, authorization 18, API
contract/routing 12, security 5, seeders 7, docs sync 3, units 10 — plus
Phase 1's 9 infrastructure tests (Laravel's 2 placeholder example tests
were removed). Static checks: Pint passes; php -l on 88 files;
config:cache and route:cache succeed.)

FILES CREATED:
- backend/app/Enums/{UserRole,UserStatus,Permission}.php
- backend/app/Tenancy/{FactoryMembership,FactoryMembershipResolver,
  NullFactoryMembershipResolver,TenantContext}.php
- backend/app/Http/Middleware/{AssignRequestId,SecurityHeaders,
  ForceJsonResponse,EnsureUserIsActive,EnsureUserHasRole,
  ResolveFactoryContext}.php
- backend/app/Http/Responses/ApiResponse.php,
  backend/app/Exceptions/ApiExceptionRenderer.php
- backend/app/Http/Controllers/Api/V1/{Auth/AuthController,
  Admin/PermissionController,Organization/ContextController}.php
- backend/app/Http/Requests/Api/V1/Auth/{Register,Login,ChangePassword}Request.php
- backend/app/Http/Resources/UserResource.php
- backend/app/Actions/Auth/{RegisterCustomer,AuthenticateUser,ChangePassword}.php
- backend/app/Events/Auth/{SecurityEvent,UserRegistered,UserLoggedIn,
  LoginFailed,UserLoggedOut,PasswordChanged}.php,
  backend/app/Listeners/LogSecurityEvent.php
- backend/app/Support/PhoneNumber.php, backend/config/platform.php,
  backend/config/sanctum.php
- backend/routes/api.php, backend/routes/api/v1.php
- backend/database/migrations/2026_09_27_000001_create_permissions_table.php,
  Sanctum personal_access_tokens migration
- backend/database/seeders/{RoleSeeder,PermissionSeeder,SuperAdminSeeder}.php
- backend/tests/Support/FakeFactoryMembershipResolver.php + 14 test files
- docs/architecture/AUTHENTICATION.md, docs/api/{README.md,openapi.yaml},
  docs/api/v1/{auth.md,authorization.md}

FILES MODIFIED:
- backend: bootstrap/app.php, app/Models/User.php,
  app/Providers/AppServiceProvider.php, config/logging.php,
  routes/console.php, database/migrations/0001_01_01_000000_create_users_table.php,
  database/factories/UserFactory.php, database/seeders/DatabaseSeeder.php
  (removed hard-coded test@example.com/"password" user), tests/TestCase.php,
  composer.json/lock (sanctum, symfony/yaml dev; skeleton npm scripts
  removed), .env.example
- Removed: package.json, vite.config.js, resources/css, resources/js,
  welcome view, routes/web.php, CHANGELOG.md, skeleton example tests
- docker-compose.yml (docs mount, JSON logs, SUPER_ADMIN_NAME, token TTL,
  array sessions), .env.example, docker/nginx/conf.d/default.conf (hide
  duplicate/upstream headers), docker/php/php.ini (expose_php=Off)
- README.md, docs/architecture/MASTER_ARCHITECTURE.md,
  docs/business/BUSINESS_RULES.md, docs/database/DATABASE_DESIGN.md,
  docs/development/{IMPLEMENTATION_PLAN,PROJECT_STATE}.md

KNOWN ISSUES:
- Larastan/PHPStan not added: this build environment's egress policy
  returns HTTP 403 for the GitHub archives of larastan/larastan and
  iamcal/sql-parser. Add it in CI or on a normal machine (Phase 3).
- Tests run on in-memory SQLite. Recommend switching to a PostgreSQL test
  database at the start of Phase 3 (decision requested).
- GET organization/context returns 403 for everyone until Phase 3 creates
  factories/memberships — by design, not a defect.
- Frozen Bitnami MinIO image (accepted for development).
- Environment-only (not project issues): container image builds here need
  the sandbox CA (uncommitted build-file copy used); root-owned checkout
  blocks tinker's config dir and the PHPUnit result cache in-container.

NEXT PHASE:
PHASE 3 — Database & Domain Model
```

## Decisions raised in Phase 2 — resolved

All three were confirmed as final at the start of Phase 3 (Decisions 1–3).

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

- The owner's decisions and accounts before the first deploy and the
  Play release: PHASE_16_PRODUCTION_AUDIT.md §8 (Q1, Q4, Q12),
  PHASE_16C_COMPLETION.md §6, RELEASE_CHECKLIST.md §2 and §7.
- The first deploy (DEPLOYMENT.md §6), then part D of the Final System
  Check (FINAL_SYSTEM_CHECK.md §9); the apps' next release carries its
  C2, C3 and C5 fixes.
- Confirm the four Phase 3 decisions listed above.
- Development object storage stays on the frozen Bitnami MinIO image
  (owner decision, Phase 1 approval) until technically necessary.

## Important Decisions Log

- 2026-09-27: D1–D7 approved as official (MASTER_ARCHITECTURE.md §8).
- 2026-09-27 (superseded in Phase 3): `customer_profiles` was factory-scoped;
  now split into platform `customer_profiles` + per-factory
  `factory_customers` (DATABASE_DESIGN.md §0, C1).
- 2026-09-27 (Phase 3): financial terminology fixed — gross/net revenue on a
  cash basis, "operating result / profit indicator", never plain "profit"
  (BUSINESS_RULES.md §15).
- 2026-09-27 (Phase 3): Decisions 1–3 final (owner-only employee management;
  zero default employee permissions; PostgreSQL test database).
- 2026-09-27 (Phase 3): tenant integrity enforced in the database (composite
  foreign keys, CHECK constraints) as well as in the ORM (BelongsToFactory).
- 2026-09-27 (Phase 3): "factory" is the domain word for the tenant, so on
  tenant-owned models `factory()` is the relation; their model factories are
  used as `XFactory::new()`.
- 2026-09-27: PHP runtime is 8.4 (spec: 8.3+) — Laravel 12's Symfony 8
  dependencies require PHP >= 8.4.1; Composer resolution pinned to the
  container's PHP via `config.platform.php`.
- 2026-09-27: Development object storage uses the frozen
  `bitnamilegacy/minio` image because upstream MinIO stopped publishing
  community images.
- 2026-09-27: One PHP image serves app, queue and scheduler (different
  commands, identical code and configuration).
- 2026-10-17: The repository is public (owner's decision): GitHub
  Actions minutes are free. Its whole history was then checked: no
  keys, tokens, credentials, `.env` files or real personal data.
- 2026-10-18: The per-user API allowance is configurable
  (`API_RATE_LIMIT_PER_USER`, empty = 120) only so the end-to-end run
  can allow 1000 a minute; production and the backend tests keep 120
  (owner's choice over a separate Super Admin per test file or turning
  the limits off in end-to-end runs).
- 2026-10-18: `main` is the repository's default branch (owner, Q14);
  Dependabot targets it, and its open pull requests moved there.
- 2026-10-18: `main` is protected by a repository ruleset (owner, Q14
  closed): pull request required with no approvals (the owner cannot
  approve their own pull requests), the nine CI jobs required, force
  pushes and deletion blocked (DEPLOYMENT.md §3).

## Database State

PostgreSQL 16. Development database `carpet_platform` (migrated forward,
optional demo data); test database `carpet_platform_test` (tests only).
35 migrations, none pending — see
`docs/database/DATABASE_DESIGN.md`. Migrations are append-only.

## API State

150 API routes, each one an operation in the contract
`docs/api/openapi.yaml`; real responses are validated against it
(`OpenApiResponseContractTest`).
