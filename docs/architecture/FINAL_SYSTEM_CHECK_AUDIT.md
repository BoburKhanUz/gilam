# Final System Check — Audit (read-only)

Status: **audit; the owner decided F1–F4 on 2026-10-18 (§12).** Apart
from this document nothing was changed: no code, no data, no environment.
Every statement was verified at `346405d` (main) by reading the code, the
tests and the documents, by listing the API routes of the running
development stack and the clients' calls, and from CI run `39108862026`.
The check itself is described in §7–§10: A1 and A2 run now, D after the
first deploy.

## 1. What the check is

IMPLEMENTATION_PLAN.md, *Post-Phase-16: Final System Check*:

> End-to-end verification of the full Customer, Factory, Factory Owner,
> and Super Admin journeys listed in prompt §79.20, against real database
> records and real API calls — no phase is "done" on UI existing alone
> (Definition of Done, prompt §71).

Prompt §79.20 ("All critical workflows must work with real database
records and real API calls"):

| Role | Journey |
|---|---|
| Customer | Register → Login → Find nearby factory → Select factory → Select services → Add carpet → Upload photo → Enter estimated dimensions → Calculate estimate → Create order → Track order → Receive final price → Pay → Complete → Review |
| Factory | Login → Receive order → Accept → Receive carpet → Measure → Calculate final amount → Add services → Add delivery → Receive payment → Update washing status → Complete order |
| Factory owner | Login → Dashboard → Manage employees → Manage prices → Manage services → Manage customers → Manage expenses → View revenue → View payments → View outstanding balances → View profit → View reports → Manage subscription |
| Super Admin | Login → Dashboard → Create factory → Create owner → Manage factories → Manage subscriptions → Manage plans → View platform revenue → View audit logs → Manage platform settings |

Prompt §71, Definition of Done: database, backend logic, validation,
authorization, API, API documentation, tests, frontend / mobile
integration, loading states, error states, empty states, real data works,
security verified, no critical errors.

PROJECT_STATE.md places the check **after the owner's decisions and the
first deploy**. This audit splits it: what can be proven before the
deploy, here, and what only the real server and real phones can prove
(§7).

## 2. Baseline

| Item | At `346405d` |
|---|---|
| CI (run `39108862026`, push to main) | all nine required jobs green: Backend, Web, Web end-to-end, Production stack, Flutter core / customer / organization, Android customer / organization; the scheduled mutation check skipped (it runs on a schedule only) |
| Backend | 900 tests / 39,127 assertions; Pint clean; 33 migrations, none pending; **144 API routes = 144 OpenAPI operations** (PROJECT_STATE, Phase 16 gate) |
| Web | Vitest 144; Playwright 28 / 28 on a throwaway database |
| Mobile | core 25, customer 141, organization 96 tests; the live-API tests skip without a server |
| Repository | main protected (ruleset: pull request + the nine checks); the local branch has main's content; working tree clean before this document |
| Development stack | 8 / 8 containers healthy |

**Found during the audit (environment, not code):** the development
environment's installed dependencies are older than main's lock files —
`backend/vendor` has Laravel 12.69.2 (lock 12.70.0), sentry-laravel 4.28.0
(4.29.0), Symfony 7.4.19 (7.4.21); `frontend/node_modules` has Next.js
16.3.8 (16.4.0) and React 19.2.8 (19.3.0); the customer app resolved
geolocator 14.1.0 (lock 14.1.1). The Dependabot merges changed the lock
files only. CI installs from the locks, so CI tested the new versions; a
check on this environment must reinstall first (§10, R1). The local
production images (`local/carpet/*:sandbox`) were built on 2026-10-17,
before PR #24 and the Dependabot merges, and must be rebuilt (R2).

## 3. Journeys — step by step

Evidence today:
**[B]** backend feature tests (real PostgreSQL, in-process HTTP) ·
**[W]** Flutter widget / journey tests (fake API) ·
**[L]** the app's own repositories against a running API on demo data
(`test/live/`) · **[E]** Playwright, admin web UI + real API, throwaway
database (CI, every push) · **[T]** the Phase 15 cross-role trace (API
calls on a disposable database copy, at `4a44b51`, PHASE_15_QA_AUDIT §4) ·
**[S]** screenshots of a Flutter web release build on the real API
(organization app Phases 9–11 and 13; customer app Phases 8 and 13).

Status: **✅** built (UI + API) · **◐** built differently, by an approved
decision · **✗** not built, deferred by an approved decision (§4).

### 3.1 Customer (customer app)

| # | Step | API | Screen | Evidence | |
|---|---|---|---|---|---|
| 1 | Register | `POST auth/register` | Register | B, W | ✅ phone + password; no SMS code (D4) |
| 2 | Login | `POST auth/login`, `GET auth/me` | Login | B, W, L | ✅ staff and Super Admin accounts refused, token revoked (16c) |
| 3 | Find nearby factory | `GET factories/nearby` | Home "nearby", directory | B, W, L | ✅ active **and located** factories only; coordinates are set by the Super Admin (factory form) — the organization app cannot set them |
| 4 | Select factory | `GET factories/{factory}` | Factory detail | B, W, L | ✅ `accepts_orders` false when the owner's switch is off or the subscription is read-only (SUBSCRIPTION_SAAS D10) |
| 5 | Select services | (factory detail) | Services, order wizard | W, L | ✅ active, priced services only |
| 6 | Add carpet | order line | Order wizard | W, L | ✅ at least one cleaning (`main`) line |
| 7 | **Upload photo** | — | — | — | **✗ J1** |
| 8 | Enter estimated dimensions | length × width or quantity | Order wizard | B, W, L | ✅ |
| 9 | Calculate estimate | `POST factories/{factory}/estimate` | Wizard (live estimate, review) | B, W, L | ✅ the server's estimate; stores nothing |
| 10 | Create order | `POST customer/factories/{factory}/orders` (idempotency key) | Wizard → Order placed | B, W, L, T | ✅ the factory's customer record is created at the first order |
| 11 | Track order | `GET customer/orders[/{order}]`, `notifications*` | Orders, Order detail (timeline), Notifications | B, W, T | ✅ stored notifications + push |
| 12 | Receive final price | `POST customer/orders/{order}/confirm-final`; decline = cancel with reason | Final-price card | B, W, T | ✅ washing waits for the confirmation (O1) |
| 13 | **Pay** | none for the customer; staff record payments | Payment section: payable / paid / remaining / credit, "paid at the factory (cash or card)" | B, W, T | **◐ J2** |
| 14 | Complete | (staff) | Order detail, history | B, W, T | ✅ full payment not required (O5) |
| 15 | **Review** | — | — | — | **✗ J3** |

### 3.2 Factory staff (organization app)

| # | Step | API | Evidence | |
|---|---|---|---|---|
| 1 | Login | `POST auth/login`, `GET organization/context` | B, W, L | ✅ the employee's permissions decide what is shown |
| 2 | Receive order | `GET organization/orders` (attention filters), `orders/summary`; `order.new` to staff with `orders.view` | B, W, L, T | ✅ |
| 3 | Accept | `POST …/accept` (or `…/reject` with a reason) | B, W, L, T | ✅ |
| 4 | Receive carpet | `POST …/status` (pickup → received, or received) | B, W, L, T | ✅ |
| 5 | Measure | `POST …/status` measuring; `POST …/items/{item}/measurement` | B, W, L, T | ✅ area from the server |
| 6 | Calculate final amount | `POST …/finalize` | B, W, L, T | ✅ frozen afterwards (Phase 6 triggers) |
| 7 | Add services | `POST …/items`, `PATCH` / `DELETE …/items/{item}` | B, W | ✅ before the final price — **P3** |
| 8 | Add delivery | a `delivery` service line (PRICING_ENGINE E4); `delivery_required` and address on the order | B, W | ✅ before the final price — **P3** |
| 9 | Receive payment | `POST …/payments` (idempotency key); refunds of a credit | B, W, L, T | ✅ overpayment refused |
| 10 | Update washing status | `POST …/status` washing → drying → ready | B, W, L, T | ✅ |
| 11 | Complete order | `POST …/status` completed (through delivering when delivered) | B, W, L, T | ✅ |

### 3.3 Factory owner (organization app)

| # | Step | API | Evidence | |
|---|---|---|---|---|
| 1 | Login | as above | B, W, L | ✅ |
| 2 | Dashboard | `GET organization/dashboard` | B, W, L, S | ✅ |
| 3 | Manage employees | `organization/employees/*` (create, edit, permissions, suspend / activate / deactivate, reset password, revoke access, delete) | B, W, L, S | ✅ plan limit (`plan_limit_reached`) |
| 4 | Manage prices | `organization/services/{service}/prices` (history, as-of) | B, W, S | ✅ |
| 5 | Manage services | `organization/services/*` | B, W, S | ✅ (reordering has an endpoint but no screen, §13) |
| 6 | Manage customers | `organization/customers/*` (walk-ins, edit, block / unblock, statistics, orders, payments) | B, W, L, S | ✅ |
| 7 | Manage expenses | `organization/expenses/*` with receipt | B, W, L, S | ✅ |
| 8 | View revenue | dashboard (cash basis, gross / net), `analytics/trend` | B, W, L, S | ✅ |
| 9 | View payments | `GET organization/payments` (journal, totals by method) | B, W, L, S | ✅ |
| 10 | View outstanding balances | dashboard receivables and credits; customer statistics | B, W, S | ✅ |
| 11 | View profit | "operating result / profit indicator" — never plain "profit" (BUSINESS_RULES §15) | B, W, S | ✅ |
| 12 | View reports | periods (advanced ones by plan, SUBSCRIPTION_SAAS D5), analytics, CSV exports | B, W, L, S | ✅ |
| 13 | **Manage subscription** | `GET organization/subscription` | B, W, L, S | **◐ P1** |

### 3.4 Super Admin (admin web)

| # | Step | API | Evidence | |
|---|---|---|---|---|
| 1 | Login | `POST auth/login` (8-hour token) + two-factor, required in production (16b) | B, E | ✅ |
| 2 | Dashboard | `GET admin/dashboard` | B, E | ✅ |
| 3 | Create factory | `POST admin/factories` (factory, owner, plan) | B, E | ✅ |
| 4 | **Create owner** | part of step 3 | B, E | **◐ P2** |
| 5 | Manage factories | edit, suspend / activate, list search and filters | B, E | ✅ |
| 6 | Manage subscriptions | `admin/factories/{factory}/subscription*` (assign / change plan, payments, cancel) | B, E | ✅ |
| 7 | Manage plans | `admin/subscription-plans/*` | B, E | ✅ |
| 8 | View platform revenue | dashboard, `GET admin/subscription-payments` (ledger) | B, E | ✅ |
| 9 | View audit logs | `GET admin/audit-logs` (factory-internal details withheld) | B, E | ✅ |
| 10 | **Manage platform settings** | — | — | **✗ J4** |

Supporting, not in §79.20: the Super Admin's customer lookup and
password reset (16b), the owners' and employees' password reset and
access revocation, notifications for every role.

## 4. Steps the system does not have as written

Each was deferred by an approved decision; none is a defect. They need
the owner's decision for the check (§12, F1).

| | Step | Decision on record | What exists instead |
|---|---|---|---|
| **J1** | Customer: Upload photo | ORDER_MANAGEMENT §2 O7; IMPLEMENTATION_PLAN Phase 7 ("Deferred: item photo upload") | nothing; the `media` table already supports order items |
| **J2** | Customer: Pay | MASTER_ARCHITECTURE D3; PHASE_13 D10 (gateway contract + manual driver only, no provider); CUSTOMER_MOBILE_APP C1 (payment state only, "no fake Click/Payme/Uzum flows") | the factory records cash / card payments; the customer sees payable, paid, remaining and credit and gets `payment.received` |
| **J3** | Customer: Review | CUSTOMER_MOBILE_APP C1 ("reviews have no backend"); DATABASE_DESIGN §14 (`reviews` deferred) | nothing; the rules exist (BUSINESS_RULES §18: only after completion, one per order); `rating` is always `null` and not shown. **After this audit:** built as stars without text (BUSINESS_RULES §18) |
| **J4** | Super Admin: Manage platform settings | SUPER_ADMIN_WEB C4 / D5 (no settings store) | configuration values (e.g. `SUBSCRIPTION_GRACE_DAYS`, SUBSCRIPTION_SAAS D2), changed by a deploy |

Built differently, by decision (verified as built):

- **P1** — Owner "Manage subscription" is **view only**: plan, state,
  term, limits, features. Changes and payments are the Super Admin's
  (prompt §47; SUBSCRIPTION_SAAS D8: `subscription.manage` unused).
- **P2** — "Create owner" is part of "Create factory": one transaction,
  the only way a factory owner is created (`docs/api/v1/admin-factories.md`).
- **P3** — Order of the Factory steps. §79.20 lists "Calculate final
  amount → Add services → Add delivery"; the rules freeze an order once
  it is finally priced (ORDER_MANAGEMENT §5, Phase 6 triggers), and
  `delivery_required` can only change while pending or accepted. Services
  and the delivery line are therefore added **before** the final price.
  The check follows the rules and also proves the refusal after it.

Implementing any of J1–J4 is its own piece of work with its own design
and approval: J2 needs a payment provider, a merchant account and the
owner's rules for online payments (D10); J3 needs moderation and
visibility rules; J1 needs size, privacy and retention rules for photos;
J4 needs a list of settings, who changes them and their audit.

## 5. What changed since the last cross-role trace

The Phase 15 trace (T) ran at `4a44b51`. Since then:

| Change | Verified by | Not yet verified |
|---|---|---|
| 16a production topology: images, Caddy (TLS, HSTS), queue and scheduler containers, ops | smoke test (infrastructure), CI | any business journey on it |
| 16b: Super Admin two-factor, required in production; customer password reset | B, E, smoke test (refusal) | the journeys with two-factor on |
| 16c: error reporting in all four applications; the apps' two-factor message; release bundles | B, unit tests, GlitchTip run in the sandbox | — |
| Follow-ups: persistent database connections (PHP-FPM); signed-in public requests counted per user; the customer app refuses staff accounts | B, smoke test, load test | journeys on persistent connections |
| PR #1: customer app redesign (47 files) | W (widget tests, screen tour) | its screens on a real API |
| PR #24: the API allowance setting (test environments) and the chart's hidden table | B, E | — |
| Dependabot: Laravel 12.70.0 with Symfony 7.4.21 / 8.1.9, Sentry 4.34.0 / sentry-laravel 4.29.0; Next.js 16.4.0, React 19.3.0; geolocator 14.1.1, image_picker 1.2.4, url_launcher 6.3.3, shared_preferences 2.5.6, share_plus 13.3.1; Caddy 2.11.7; GlitchTip 6.2.6 | CI suites; GlitchTip locally | journeys; the mobile plugins on a device |
| API routes 136 → 144 | B, OpenAPI tests | — |

## 6. Gaps in the evidence

- **G1** — No run chains the four roles on one database through their own
  clients: the customer app's order, the staff's work on it, the owner's
  figures and the Super Admin's platform figures. T did it with direct
  API calls, before Phase 16.
- **G2** — The apps' **screens** have not been driven against a real API
  since the redesign (customer app) and Phase 13 (organization app). The
  live tests use the apps' repositories, not their screens.
- **G3** — Every live run started from **demo data**. None started from
  the production seed (roles, permissions, one Super Admin), where the
  Super Admin creates everything else, e.g. a new factory appearing in a
  customer's nearby list.
- **G4** — The production images and settings ran only infrastructure
  checks (smoke test), never a journey: two-factor required, 120 requests
  a minute per user, persistent connections, the queue worker and
  scheduler containers behind Caddy.
- **G5** — Notifications across roles were checked live once (T), before
  the Phase 16 changes.
- **G6** — Registration with a new phone followed by a first order runs
  only in B and W; L signs in a demo customer.
- **G7** — Delivery (a `delivery` line, `delivering`, completion) and
  adding services during measuring run only in B and W.

## 7. Proposed check — environments

**A1 — sandbox, development images, throwaway database (UI + API + DB).**
Built like `frontend/e2e/run-isolated.sh` (QF3), with these differences:

- the **production seed only**: roles, permissions and one Super Admin
  with per-run credentials; no demo data (G3);
- a **real queue**: a worker container on the run's database and Redis
  prefix (not `sync`), so notifications go through the queue as in
  production;
- the Super Admin's two-factor **required**, as in production;
- 120 requests a minute per user, as in production (no
  `API_RATE_LIMIT_PER_USER`); a 429 is recorded and explained, never
  raised away;
- `PUSH_DRIVER=log`: the apps register no push device on the web
  (`FirebasePushMessaging` returns early), so each user also gets a
  device registered through `POST devices` with a test token; the log
  then shows every push that would be sent, per device;
- its own MinIO bucket for the run (avatar, expense receipt), removed
  afterwards;
- `CORS_ALLOWED_ORIGINS` = the two local app origins, for this API only
  (the apps run in a browser here; on phones they are not browsers and
  production needs none);
- clients: the admin web built and started against the run's API; both
  apps as **Flutter web release builds** (`--no-web-resources-cdn`,
  `APP_ENV=development` because the apps refuse plain HTTP otherwise
  (`carpet_mobile_core` `AppConfig`), no `ERROR_DSN`); a development
  build loads map tiles from the public OpenStreetMap server, so the
  browser blocks those requests and the map shows its markers only (the
  production tile provider is Q12);
- Playwright (the environment's Chromium) drives three browser contexts —
  Super Admin; owner and employees; customer, with geolocation granted —
  through the page and the Flutter accessibility tree, as the Phase 9–11
  screenshots did;
- after every step: the screen, the API response the client received and
  an SQL query on the run's database;
- removed afterwards like the e2e run (containers, database, Redis keys,
  bucket), also after a failure; the development database is never
  touched.

**A2 — sandbox, production images and settings (API journey).**
`KEEP=1 deploy/ci/smoke-test.sh` with images rebuilt from main: all its
infrastructure checks, then the same chain as A1 as **API calls through
the Caddy TLS edge** (`api.carpet.test`, Caddy's local CA): two-factor
set-up and sign-in for the Super Admin, the queue worker container
delivering the notifications, the scheduler container's heartbeat,
persistent connections in use, 120 a minute per user (G4). Then the
stack is removed as the smoke test does without `KEEP`.

**D — after the first deploy, on the real server, before real users
(the owner, with a checklist prepared from A1 and A2).** Only what the sandbox cannot prove (§11):
the real domains and certificates; release builds on real Android phones
(location permission and nearby, camera and gallery for the avatar and a
receipt, CSV share, FCM push and opening the order from it, a poor
connection); off-host backups and a restore drill on the server; Telegram
alerts and the external monitor; GlitchTip if its DSNs are set; the
Super Admin's real two-factor set-up. The test factory and test customer
are named as such; the owner decides beforehand whether the pre-check
backup is restored before go-live or the test records are suspended.

## 8. Scenarios (A1; A2 runs the same chain as API calls)

| | Who | Steps |
|---|---|---|
| **S0** | Super Admin (web) | sign in → two-factor set-up (codes computed as an authenticator does) → create a plan with a trial → create a factory with its owner and coordinates (P2) → the subscription is trialing |
| **S1** | Owner (org app) | sign in → empty dashboard (empty states) → services: a cleaning service per m², an additional service, a delivery service, each with a price → working hours, settings (accepts orders, delivery) → an employee with order permissions, a second one without payment permissions |
| **S2** | Customer (customer app) | register with a new phone → sign in → allow location → the new factory is listed nearby with its distance → factory → services → a carpet with estimated sizes → the server's estimate → delivery to a new address (map) → place → Orders, Order detail; SQL: order, lines, first history row, the factory's customer record (source app), audit `order.created` |
| **S3** | Employee (org app) | the order is in the queue (`order.new` stored and pushed to staff with `orders.view` only) → accept → received → measuring → measurements → add the additional service and the delivery line (P3) → finalize; refused: washing before confirmation, a line after the final price |
| **S4** | Customer | sees the final price and the difference → confirms; a second order is declined at its final price → cancelled with the reason |
| **S5** | Employee | washing → drying → ready → a partial payment, then the rest (cash, card) → delivering → completed; refused: overpayment; the employee without payment permissions (403, nothing changes) |
| **S6** | Customer | every status in the timeline and in notifications; paid / remaining; the order in history |
| **S7** | Owner | dashboard (revenue, payments, outstanding balance from a third order left unpaid, the operating result after an expense with a receipt) = SQL; payments journal; customers (the app customer and their statistics); reports for two periods; analytics; CSV exports = SQL; the subscription screen (trial, limits, features) |
| **S8** | Super Admin | dashboard counts; a subscription payment → ledger and platform revenue; a plan change; the audit log has an entry for each administrative action, without factory-internal details; suspend the factory → the directory hides it and its owner and employees get 403 on every organization endpoint (FACTORY_MANAGEMENT §1) → activate |
| **S9** | Everyone | uz and ru on one screen of each client; loading, empty and error states (the run's API paused → error, retry recovers); another factory's owner gets 404 on the order; sign-out; no console or uncaught Flutter errors |

## 9. Evidence and pass criteria

- **Three-way agreement** for every step: what the user sees = the API
  response the client got (status, code, values) = the database rows.
- **Money:** every amount = API = SQL = the documented formula
  (PRICING_ENGINE §4: total = subtotal + additional + delivery − discount
  + minimum adjustment), with one order computed by hand in the report.
- **Notifications:** per recipient, the stored notifications and the
  logged pushes are exactly the expected set (PHASE_13 D4: the customer
  for their own order; the owner and active employees with `orders.view`;
  subscription notices to the owner only); nobody else gets any.
- **Audit:** an entry for every write BUSINESS_RULES §19 lists.
- **No** 5xx, console error, CSP violation or uncaught Flutter error; no
  429 unless explained.
- Steps J1–J4 are reported as decided in F1, never as passed.
- **Any failure stops the check at that step**: root cause and report;
  nothing is fixed without approval.
- Result: `docs/architecture/FINAL_SYSTEM_CHECK.md` (a table per
  scenario: step, result, evidence) and a small set of screenshots.

## 10. Prerequisites, risks, effort

- **R1** — Reinstall the development dependencies from the lock files
  before A1 (`composer install` in the app container, `npm ci` in
  `frontend/`; `flutter pub get` happens in the builds). This changes only
  ignored directories, and the development stack then runs main's
  versions.
- **R2** — Disk: 1.5 GB free. A1 fits (two web builds of ~40 MB each,
  the admin build, the dependency reinstall). A2 rebuilds five images and
  does not fit safely. Reclaimable: Docker build cache 1.9 GB; four
  unused volumes of 253 MB each holding a local registry's copy of the
  production images (`carpet/admin-web`, `backend`, `caddy`, `nginx`,
  `ops`, created on 2026-10-17 between 06:32 and 06:47 UTC by an earlier
  rehearsal with a local registry). One more unused volume (72 MB, a
  PostgreSQL data directory from 2026-09-27) has unknown content and
  stays. Removing anything needs approval (F3); the
  `carpet-platform_backups` volume and network from 16a stay untouched.
- **R3** — The sandbox restarts every 30–40 minutes. Each stage is short
  and repeatable: a run is repeated from S0 on a new throwaway database
  rather than resumed; Docker is restarted when the sandbox comes back.
- **R4** — Flutter web needs the accessibility tree switched on and
  geolocation granted in the browser; map tiles are blocked (A1). The
  apps' push registration needs Firebase and does not run on the web;
  A1 registers test devices through the API instead.
- **R5** — Writes go only to the run's throwaway database, Redis prefix
  and bucket. The A2 stack is its own Compose project (`carpet-smoke`).
- **Effort:** A1 about half a day (most of it writing S0–S9), a run
  about 30 minutes; A2 about two hours with the image rebuild; D depends
  on the deploy.

## 11. What only the deploy can prove

Real devices (permissions, camera, background push, deep links from the
notification tray, poor networks); FCM delivery (Q12 Firebase); the real
domains and certificates (Q4); the server's backups to real off-host
storage, alerts and the external monitor; GlitchTip with real DSNs (Q7);
real time passing (trial end, grace and expiry — covered to the second by
the backend tests, not waited for); production-scale load (16c gives a first baseline).
Not provable by any run: an online payment and reviews (J2, J3).

## 12. Decisions

All four were decided by the owner on 2026-10-18, as recommended.

| | Decision | Recommendation | Decided |
|---|---|---|---|
| **F1** | J1–J4: accept as deferred for this version — the check reports them as "not in this version (decision …)" and verifies what exists instead — or implement some first, each with its own design and approval | accept as deferred | **accepted as deferred** for this version |
| **F2** | Scope: A1 and A2 now, D after the first deploy — or A1 only — or everything after the deploy | A1 and A2 now, D after the deploy | **A1 and A2 now, D after the first deploy** |
| **F3** | For A2: remove the Docker build cache and the four registry volumes listed in R2 (about 2.9 GB) | approve: leftovers of earlier local runs; the images are rebuilt from main anyway | **approved** |
| **F4** | This audit: commit it through a pull request (main is protected), or keep it local for now | commit through a pull request | **pull request** |

## 13. Appendix — API routes no client calls

8 of 144, all documented in OpenAPI and covered by B; none is needed by a
§79.20 step: `GET admin/permissions`; `GET customer/notifications` (the
Phase 8 activity feed — the apps use the Phase 13 notifications);
`GET customer/orders/{order}/calculation` and
`GET organization/orders/{order}/calculation` (the order detail carries
the totals); `POST organization/orders/{order}/calculation/preview` (the
organization app shows each measured line's amount before finalizing,
ORGANIZATION_MOBILE_APP R12); `GET organization/audit-logs`;
`POST organization/profile/logo` (so a factory's logo cannot be set from
any client and the directory shows none); `PUT organization/services/order`.
