# Phase 15 — QA Audit (read-only)

Status: **audit (approved; implemented — see [`PHASE_15_QA_FINAL.md`](PHASE_15_QA_FINAL.md)).**
At the time of the audit no application code was changed.
Every statement was verified at `4a44b51` by reading the code and tests,
by running every existing suite, and, where marked *live*, by probing
running systems. The live probes that write data ran against a
**disposable copy** of the development database (§15), so the
development data is unchanged apart from `users.last_login_at` of the six
demo / admin accounts used for read-only logins. Proposed work and the
decisions needed are in §18–§19.

## 1. Baseline

| Item | Phase 14 (`4a44b51`) | Re-measured for this audit |
|---|---|---|
| Backend tests | 744 / 30,375 assertions | **5 full runs, 744 / 744 each** (3 in file order, 2 random order with seeds 15015 and 424242; 113–118 s each); **0 intermittent failures** |
| Pint | clean | clean (500 files) |
| API routes / OpenAPI operations | 136 / 136 | 136 / 136 (`route:list` vs `openapi.yaml`); 98 component schemas |
| Migrations | 31, none pending | 31, none pending; fresh install and restore verified (§14) |
| Mutation | 50 / 51 killed, 1 equivalent | not re-run (per-phase history in §11) |
| Security probes | 67 / 67, 56 / 56 | live spot check of D1, D2, D8, F13 on the nginx stack: all hold (§13) |
| Web | Vitest 80 / 80, tsc, eslint, Playwright 18 / 18 | Vitest 80 / 80 (14 files); tsc clean; eslint `--max-warnings=0` clean; **Playwright 18 / 18** (run against the disposable copy, §15) |
| Flutter | core 15, customer 78, organization 91; analyze clean | core 15 / 15; customer 78 + 1 skipped (live test, needs env); organization 91 + 6 skipped (live tests); analyze clean in all three |
| Android | debug APKs of both apps | not rebuilt (unchanged since Phase 14); release build: §10 |
| Docker | 8 / 8 healthy | 8 / 8 healthy, `/up` 200, before and after the audit |
| Git | clean, HEAD = remote | clean, HEAD = remote = `4a44b51` |

Environment: Docker 29 on a 4-vCPU / 16 GB sandbox; PostgreSQL 16.15,
Redis 7 (AOF on), MinIO; PHP-FPM with the stock pool
(`pm.max_children = 5`); `PUSH_DRIVER=log`. The Docker daemon had
stopped with the sandbox restart before the audit; the containers came
back by their restart policy, healthy, with the data intact.

## 2. Test inventory

Backend: 695 test methods in 89 files; 744 executed cases (data
providers). Counted per area (a file counts once, in its main area):

| Area | Tests | Main files |
|---|---:|---|
| Authentication | 46 | `Auth/*` (login, registration, sessions, change password, per-IP and per-account limits) |
| Authorization | 45 | `Authorization/*`, `Security/RouteMatrixTest`, `StaffMembershipTest`, membership resolver |
| Tenant isolation | 30 | `Domain/TenantIsolationTest`, order list isolation, customer / factory surface security (plus the matrices above) |
| Security (other) | 63 | `SecurityMatrixTest` (29), route ids, headers / CORS, trusted proxies, upload limit, production safety |
| Orders | 65 | `Orders/*`, lifecycle, order pricing, calculator |
| Pricing / measurements | 52 | `Pricing/*`, pricing engine, measurement |
| Customers | 65 | `CustomerManagement/*`, factory customer CRM, customer app support |
| Employees | 25 | employee management / permissions, employee limit (+ concurrency) |
| Payments / refunds | 23 | payments, refunds (+ concurrency), overpayment |
| Expenses | 13 | `ExpenseManagementTest` |
| Reports / dashboard | 21 | finance dashboard, report periods, factory dashboard |
| Analytics | 11 | `AnalyticsTest` |
| Exports | 11 | `ExportsTest` (CSV, BOM, CRLF, formula neutralization, gates) |
| Subscriptions | 52 | lifecycle, entitlements, gates, admin API, ledger schema, concurrency |
| Notifications / devices | 42 | `Notifications/*` (recipients, after-commit, idempotency, push jobs, reminders, retention) |
| Platform (Super Admin) | 33 | platform dashboard, ledger, audit, factory / owner admin |
| Factory / catalogue / directory | 35 | profile, services, public directory, opening hours, distance |
| Database / domain integrity | 34 | constraints, relationships, soft deletes, seeders |
| API contract / docs | 19 | error contract, routing conventions, OpenAPI ↔ routes ↔ markdown |
| Infrastructure | 11 | `/up`, `infra:check`, test-database isolation |
| Organization app support | 12 | summary, activity, payments journal |

Concurrency on **real parallel database connections** already exists for
employee limit, refunds, price changes and subscriptions (4 tests).

Other suites:

| Suite | Content |
|---|---|
| Web Vitest (80) | BFF auth routes, sealed cookie, proxy / origin checks, forwarded address (D5), API error mapping, validation, i18n, components, contract fixtures |
| Playwright (18) | login / logout / forged cookie / non-admin refusal; dashboard + a11y; language; plans; factory create; list search / filter / empty; subscription (payment, plan change, cancel ×2, re-assign); owner; factory edit / suspend; payments ledger; audit log; not-found. Desktop 1280 × 800 only |
| Flutter core (15) | config (https outside development), API client, errors, notifications |
| Customer app (78 + 1 live) | unit (config, order logic, errors, contract parsing, manifest, l10n, formatting), journeys (auth / session, order journey incl. offline cache and decline, push), widgets |
| Organization app (91 + 6 live) | unit, journeys A–H (workflow, measuring, payment, customers, 403, cross-tenant 404, expense → report, refund), notifications / push, widgets incl. a **screen tour of 36 screens × uz / ru × 320 dp** |
| Infrastructure | `infra:check` (DB, Redis, queue probe job, scheduler heartbeat, bucket privacy) |

## 3. Coverage matrix

"Existing" = automated tests today; "Missing" = gaps found by this audit
(numbers are gaps, not percentages; no line coverage is measured).

| Area | Existing tests | Missing tests | Risk |
|---|---:|---:|---|
| Authentication | 46 | 0 | Low |
| Authorization | 45 (+ full route matrix) | 0 | Low |
| Tenant isolation | 30 (+ 46 id routes × 2 roles in the matrix) | 0 | Low |
| Orders | 65 | 2 (rollback injection for placement; duplicate submission — QF2, QF5) | Medium |
| Customers | 65 | 1 (rollback injection) | Low |
| Employees | 25 | 1 (rollback injection) | Low |
| Measurements | 52 (with pricing) | 0 | Low |
| Payments | 23 | 2 (rollback injection; duplicate submission — QF2) | Medium |
| Expenses | 13 | 2 (storage failure — QF1; rollback injection) | **High** (QF1) |
| Subscriptions | 52 | 1 (subscription payment duplicate — QF2) | Low |
| Notifications | 42 | 0 | Low |
| Devices | incl. above | 0 | Low |
| Storage | security matrix (8 file cases) + integrations | 3 (storage down on receipt / logo / avatar — QF1) | **High** (QF1) |
| Reports | 21 | 1 (order-list date filter at the Tashkent midnight boundary — QF7) | Low |
| Analytics | 11 | 0 | Low |
| Exports | 11 | 0 | Low |
| API contract (136 ops) | paths, methods, declared errors | response bodies vs the 98 schemas (QF4) | Medium |
| Customer Mobile | 78 | 1 (narrow-screen tour — QF8) | Low |
| Organization Mobile | 91 | 0 | Low |
| Super Admin Web | 80 + 18 e2e | ≈ 6 e2e scenarios (QF8) | Low |

## 4. Business workflows (traced)

**Customer → organization (live, disposable copy, §15):** customer places
an app order (201, `pending`, 1 item, 1 history row, audit
`order.created`) → owner accepts → received → measuring → measurement →
finalize (`final_total` 85,680 from estimate 72,000) → washing refused
before confirmation (422) → customer confirms → washing → drying → ready
→ full payment (remaining 0) → completed (`completed_at` set, 10 history
rows, chain unbroken). Database state checked after every step.
Notifications, after the worker processed them: `order.new` → owner and
employee A only (the one with `orders.view`; B and C and the customer get
nothing); customer: accepted, received, final_priced, washing, drying,
ready, payment.received, completed; staff: price_confirmed. Customer view
hides internal fields; mark-all-read → unread 0.

**Organization:** the same run covers login → orders → measurement →
pricing → confirmation → payment → status. Dashboard, expense → report,
refund → journal are covered by organization journeys G / H and by
`FinanceDashboardTest`, `RefundTest`, `ExpenseManagementTest`.

**Subscription:** covered by `SubscriptionLifecycleTest` (15),
`EntitlementsTest` (10), `SubscriptionGatesTest` (13), reminders (8):
creation with trial / first payment → active → payment during trial /
term / grace / after expiry → grace (`past_due`) → expired → read-only
(every write refused, every read kept) → renewal; cancel at period end /
immediately. Boundaries are tested to the second (term end 11:59:59 vs
12:00:00, grace end, reminder thresholds 7 d / 1 d ± 1 s).

**Notification:** business event → after commit (rolled-back change
publishes nothing; the queued listener also waits for the commit) →
persistence with unique `(recipient, source_key)` → recipients → one push
job per device after commit → dead tokens removed → mark read / all.
*Live:* with the worker stopped the job waited in Redis and nothing was
published; starting the worker processed it (nothing lost).

## 5. Customer mobile

Covered by journeys: login / wrong password / 401 ends the session /
expired stored token never sent / logout revokes and clears cache;
order placement → final price → confirm / decline; cancellation only
where the server allows; payment state from the server; blocked customer;
offline cache with banner and **no mutation from cache**; notifications
badge / list / tap / mark all; push permission denied / no Firebase,
foreground refresh, launch from a notification, sign-out unregisters.
Duplicate taps: every write button is a `BusyButton` (disabled while
busy). Timeouts: the client never retries automatically, but after a
receive timeout it tells the user "Server did not respond. Try again."
(`errorTimeout`) although the order may already exist — see QF2.
Not automated: narrow-screen tour (QF8).

## 6. Organization mobile

Journeys A–H, notifications, a 403 changing nothing, another factory's
order not found; the permission catalogue drives the UI; screen tour of
36 screens × uz / ru at 320 dp. Payment sheet pops once and the detail
screen ignores taps while busy (`AbsorbPointer`, `_busy` guard).
Owner vs employee and every permission are enforced by the API
(`RouteMatrixTest`: each single permission opens only its own routes).

## 7. Super Admin web

18 / 18 e2e (sealed HttpOnly session, forged cookie ignored, non-admin
refused without a session, not-found page), token never in browser
JavaScript (Vitest seal / proxy tests), forms use `SubmitButton`
(disabled while pending). Not covered: smaller viewport, back / forward,
logout in another tab, a session revoked server-side while a page is
open, API / network error page, pagination (QF8).

## 8. API contract and errors

- 136 routes = 136 OpenAPI operations; every operation declares its error
  responses; every endpoint has a markdown section (`ApiDocumentationTest`).
- **Response bodies are not checked against the 98 schemas** (QF4).
- Error envelope: every sampled error (401, 403, 404, 422, 429, business
  422) has `success: false`, `message`, `errors`; production mode exposes
  nothing internal (`ErrorContractTest`; *live* with `APP_DEBUG=false`:
  database / Redis outages answer `{"success":false,"message":"Server
  error.","errors":{}}` — no SQL, host, path or token).
- Pagination (*live*, 15 list endpoints, 4 roles): pages disjoint, a page
  past the end is empty, `per_page=100` accepted; `per_page` 0 / 101 /
  `abc` and `page` 0 / −1 / `abc` / 20 digits → 422 everywhere. Every
  list has a deterministic tie-break (`id`); search escapes `%` / `_`.

## 9. Data integrity, transactions, concurrency

Constraints: 276 (PK / FK / unique / check), 106 indexes, 3 triggers
(append-only order history, immutable item price snapshot, immutable
order calculation). Every multi-write workflow runs inside
`DB::transaction` (32 classes, 60 call sites); order, payment,
refund, status and employee-limit paths lock the parent row.

*Live* concurrency (parallel HTTP requests released by a barrier):

| Case | Result |
|---|---|
| 5 simultaneous full payments on one order | 1 × 201, 4 × 422, remaining 0, 1 payment row |
| 6 simultaneous accepts | 1 × 200, 5 × 422, 1 history row |
| cancel vs progress at once | serialized: accepted → received → cancelled, both valid; history chain unbroken |
| 4 simultaneous customer cancels | 1 × 200; credit = paid |
| 4 simultaneous full refunds | 1 × 201; credit 0, never negative |
| 11 employee creations, 7 free slots | exactly 7 × 201, 4 × 422 `plan_limit_reached`, count = limit |
| paid_amount vs payment rows | equal (no lost update) |
| **2 identical order submissions** (and a third after "try again") | **3 orders** — QF2 |
| **double-submitted half payment** | **2 payments** (bounded by the remaining amount) — QF2 |
| **2 identical subscription payments** | **2 payments, term extended twice** (2027-03-11 → 2027-05-11); subscription row and audit consistent — QF2 |

Atomicity under an injected mid-transaction failure is tested only for
factory creation (QF5). File + row atomicity: `SingleFileCollection`
deletes the uploaded object when the transaction fails, **but a failed
upload is not detected at all** (QF1).

## 10. Mobile release

Package ids `uz.carpetplatform.customer` / `.organization`, versions
0.8.0+1 / 0.9.0+1, labels from resources; permissions: INTERNET,
POST_NOTIFICATIONS (+ location for the customer map); release manifests
`usesCleartextTraffic="false"` (debug / profile allow cleartext for the
local stack); backup disabled (Phase 14); `AppConfig` refuses a missing
or non-https API outside development. **No release signing is available**
(no `key.properties`); the Gradle file falls back to the debug key —
documented as "not publishable". Release-mode (AOT / R8) builds were last
produced in Phases 9–11; none since Firebase (Phase 13) — to be built in
the gates (QF9).

## 11. Mutation history

Mutation testing was run per phase on the code that phase changed:
Phase 2 12 / 12, 3 14 / 14, 4 20 / 20, 5 20 / 20, 6 22 / 22, 7 27 (+1
equivalent), 8 37 (+1 eq.), 9 49 / 51 (2 eq.), 10 99 / 101 (2 eq.), 11
85 / 85, 12 41 / 41, 13 78 / 78, 14 50 / 51 (1 eq.). There has never been
one consolidated run over the business-critical code (§18, step 6).

## 12. Queue, scheduler, timezone

- Queue: Redis (AOF, `noeviction`), worker `--tries=3`, push job
  `tries = 5`, backoff 30 s / 2 min / 10 min / 30 min, `failed_jobs`
  empty. After-commit dispatch, rollback → nothing, dead tokens removed,
  idempotent notifications: tested. *Live:* start-to-processed latency
  1.2 s.
- Scheduler: heartbeat every minute, `subscriptions:sync` then
  `subscriptions:remind` hourly (order asserted), `notifications:prune`
  and `sanctum:prune-expired` daily (00:00 UTC = 05:00 Tashkent; the
  jobs are time-of-day independent). Reminders once each (7 d, 1 d,
  expiry), a missed hour sends only the nearest, a renewed term is
  reminded again. Retention 12 months / 60 idle days: tested.
- Timezone: all business dates go through `ReportPeriod` /
  `BusinessDateRange` (Asia/Tashkent); boundary tests exist in 10 files
  (reports, dashboards, analytics, exports, platform, price history).
  The order-list `from` / `to` filter converts correctly but its tests
  only use ± 1 day (QF7).

## 13. Security regression

All 84 Phase 14 tests pass in all 5 runs. *Live* on the nginx stack:
malformed / 20-digit / negative / `1e3` ids → 404; full header set on
`/up` and on nginx-only responses (`/.env` 403); F13 (owner on an admin
id, existing or unknown → 403). CORS: a foreign origin's preflight is
answered with the single configured origin (`http://localhost:8099`),
never the caller's, and no credentials — browsers block it. The full
67 / 67 and 56 / 56 probes are re-run in the gates.

## 14. Backup / restore, migrations, clean environment

- **Backup → restore (*live*):** `pg_dump -Fc` of the development
  database (182 KB, 0.35 s) → `pg_restore` into a new database (0.76 s)
  → every one of 32 tables identical by row count and content hash;
  constraints 276 / 276, indexes 106 / 106, triggers 3 / 3 → the API
  booted on the copy (`/up` 200, 31 migrations, none pending) → the whole
  critical workflow of §4 ran on it.
- **Existing database → migrate:** "Nothing to migrate"; content hashes
  unchanged.
- **Fresh install:** empty database → 31 migrations (≈ 1 s) → seeders
  (roles, permissions, Super Admin, demo data; re-seeding idempotent) →
  API boots → all four roles log in and read their home screens.
- **Not verified:** a full clean Docker environment (new volumes); it
  needs the development stack to be taken down (fixed container names and
  network) — planned for the execution step with the owner's go-ahead.
  Required variables are listed in `.env.example` files (Phase 14).
- **Production backup automation does not exist** (Phase 16). The object
  store is not part of `pg_dump`: restoring the database alone leaves
  receipt / logo paths pointing to objects that may not exist. Disaster
  recovery is **not** claimed.

## 15. How the live probes were isolated

`pg_dump` of the development database → restored as
`carpet_platform_qa`; a second API process (`artisan serve --no-reload`,
8 workers) and a queue worker on it with their own Redis prefix (cache,
limits and queue separate from the development stack); Playwright ran
against a separate Next.js server pointed at that API. Failure injection
used further instances with an unreachable Redis / database / object
store and `APP_DEBUG=false`. Real outages (PostgreSQL, Redis stopped for
≈ 10 s) were run on the development stack itself.
**Cleanup:** all probe containers removed, the Next.js server stopped,
`carpet_platform_qa` and `carpet_platform_fresh` dropped, the 4 probe
Redis keys deleted, the dump deleted. Afterwards: 8 / 8 healthy, bucket
1 object (= 1 media row), development tables byte-identical to the
pre-audit snapshot except `users.last_login_at` of the six login
accounts. Log files (`storage/logs`, shared mount) received the probe
instances' lines; they were not edited.

## 16. Failure recovery (*live*)

| Failure | Behaviour |
|---|---|
| PostgreSQL stopped | `/up` 500, API 500 (generic); back → 200 without restarting anything |
| Redis stopped | **every** endpoint 500, including the public directory and login (global rate limiter + cache); `/up` 500; back → 200; the queue worker exited and was restarted by Docker (QF6) |
| Queue worker stopped | the job waits in Redis; processed on start, nothing lost |
| Object store unreachable | **upload reported as success, file lost** (QF1) |
| API unreachable / timeout (mobile) | offline banner / cached reads, no mutation from cache; "try again" message (QF2) |

## 17. Performance baseline (*live*, development stack — not a capacity claim)

GET requests through nginx → PHP-FPM (5 workers) with real tokens, 10
sequential then bursts of 10 / 25 / 50 simultaneous requests; all 200
(except the public directory's 60 / min per-IP limit, correctly 429):

| Endpoint | seq p50 | c10 p95 | c25 p95 | c50 p95 | c50 req/s |
|---|---:|---:|---:|---:|---:|
| `/up` | 26 ms | 123 | 231 | 493 | 95 |
| customer orders | 45 | 205 | 400 | 690 | 69 |
| organization orders | 49 | 137 | 351 | 650 | 73 |
| organization dashboard (month) | 55 | 234 | 548 | 1,027 | 45 |
| analytics trend (year) | 61 | 198 | 443 | 728 | 66 |
| notifications | 40 | 154 | 287 | 578 | 82 |
| Super Admin dashboard | 58 | 184 | 410 | 696 | 67 |
| orders summary | 48 | 190 | 383 | 699 | 69 |

Login (bcrypt + token) ≈ 310–340 ms. CSV exports (year) 65–71 ms.
Latency growth under concurrency is queueing behind 5 FPM workers.

Query count / DB time / memory per request (in-process, copy of the
development data): customer orders 5 q / 3.6 ms; order detail 7–8 q;
organization orders 6; summary 11; dashboard 15–16 q / 8.8 ms;
analytics 7–9; customers 5; employees 7; payments 8; expenses 8;
activity 8; audit 6; notifications 5–6; context 6; exports 5 / 15;
admin dashboard 12 (Phase 12 target ≤ 12, asserted ≤ 16); admin
factories 8; ledger 10; admin audit 6; public directory 6; `/up` 1. All
under 10 ms database time and 0.5 MB. N+1 guards exist for most hot
lists; employees, admin factories / ledger / audit logs and the unified
`/notifications` list have none (QF7).

## 17a. Test data hygiene (development database)

9 of 14 factories and 18 of 23 plans (with their owners) are Playwright
residue (`E2E …`): the e2e suite creates records on every run and never
removes them (QF3). 151 personal access tokens for 26 users (30-day
tokens from probes; pruned when expired). No orphaned objects in the
bucket.

## 18. Findings

### QF1 — A failed upload is reported as success and stores a bogus file path (High)

- **Reproduction (*live*):** API instance with the object store
  unreachable; `POST /organization/expenses` with a receipt.
- **Evidence:** **201**, `has_receipt: true`, a signed URL for object
  `0`; the `media` row has `path = '0'`. The next upload anywhere
  (receipt replace, logo) → 500: unique violation on `media_path_unique`
  (`'0'` again). After recovery the expense still claims a receipt that
  does not exist.
- **Cause:** every disk in `config/filesystems.php` has `'throw' =>
  false`; `putFileAs` returns `false`, which `SingleFileCollection::replace`
  stores as the path. Deletes fail silently too.
- **Affected:** expense receipts, factory logo, customer avatar (all use
  `SingleFileCollection`).
- **Impact:** a financial receipt silently lost behind a success
  response; a persistent false record; a platform-wide 500 on uploads for
  the rest of the outage.
- **Proposed fix:** fail loudly — treat a non-string result of the upload
  as a storage failure (and / or `'throw' => true` on the upload disk),
  nothing written, a clear 503-style error with a code (e.g.
  `storage_unavailable`); keep post-commit deletes best-effort (log, never
  fail a committed request). Regression tests with a failing disk for the
  three uploads. Existing bogus rows: none in the development data (the
  only one was in the disposable copy).
- **Approval:** not a business rule — obvious defect; the error code /
  status wording is yours to confirm.

### QF2 — No idempotency on non-idempotent writes; the apps invite a resubmission (Medium)

- **Reproduction (*live*):** two identical `POST
  /customer/factories/{id}/orders` → 2 orders; a third after the
  "timeout → try again" path → 3. Two identical half payments → 2
  payments. Two identical subscription payments → 2 rows, term extended
  by two months.
- **What protects today:** buttons disabled while busy (mobile and web);
  payments bounded by the remaining amount, refunds by the credit, status
  transitions and employee limits serialized by row locks — so money can
  never exceed what is owed, but a real duplicate within those bounds is
  accepted.
- **Impact:** after a lost response (mobile networks, 30 s receive
  timeout) a customer or staff member who follows the app's "try again"
  creates a duplicate order / payment / expense / subscription payment;
  reports and receivables are then wrong until corrected (payments cannot
  be deleted — only refunded where credit exists).
- **Options (business / design decision):**
  (a) an `Idempotency-Key` header on order placement (customer and
  staff), payments, refunds, expenses and subscription payments; the apps
  send one key per submission and reuse it on retry; the server replays
  the first response for 24 h;
  (b) only change the timeout message for writes to "check whether it was
  saved before retrying" and refresh the list;
  (c) accept as is.
  Recommendation: (a), with (b) as the interim wording.
- **Approval:** required (new API contract).

### QF3 — End-to-end tests leave data in the database they run against (Low)

- **Evidence:** development database: 9 / 14 factories and 18 / 23 plans
  are `E2E` residue; this audit's run added 1 factory + 2 plans to the
  disposable copy (and nothing to development).
- **Proposed fix:** run Playwright against a disposable database by
  default (the procedure of §15 as a script / compose profile). Removing
  the existing residue from the development database needs your consent
  (it deletes records; plans that were assigned cannot be deleted through
  the API).
- **Approval:** required for the cleanup; the script is test tooling.

### QF4 — Response bodies are never checked against the OpenAPI schemas (Medium)

- **Evidence:** `ApiDocumentationTest` checks paths, methods, declared
  error statuses and markdown; no test validates a real response against
  its schema (98 schemas). Mobile / web contract tests parse fixtures
  captured at a point in time.
- **Impact:** a renamed / nullable / retyped field can ship with green
  tests and break an app at runtime.
- **Proposed fix:** a contract test that calls every operation's success
  path (and its main error) and validates status + body against
  `openapi.yaml`; needs a JSON-schema / OpenAPI validator as a **dev**
  dependency (e.g. `league/openapi-psr7-validator` or
  `opis/json-schema`). Fix any drift it finds in the document, not in
  behaviour, unless it reveals a bug.
- **Approval:** required (new dev dependency).

### QF5 — Atomicity is not proven under an injected failure (Low)

- **Evidence:** only `test_creation_is_atomic_when_the_owner_phone_is_taken`
  forces a failure inside a transaction. Live concurrency results are
  consistent, and every workflow uses a transaction, but nothing proves
  that e.g. an order without its items or history, a payment without the
  paid amount, or an expense without its audit can never persist.
- **Proposed fix (tests only):** make the last write of each workflow
  fail (e.g. the audit write) and assert nothing changed — order
  placement, measurement / finalize, payment, refund, expense (+ receipt,
  file removed), subscription payment, employee creation, factory
  customer creation, notification publication.
- **Approval:** not required.

### QF6 — Redis is a hard dependency of every request (Low)

- **Evidence (*live*):** Redis down → every endpoint 500 (global API
  limiter + cache), `/up` 500 (correct); the queue worker process exits
  and is restarted by Docker.
- **Impact:** expected for this architecture, but clients see "server
  error" instead of "temporarily unavailable".
- **Proposed:** document the degraded behaviour (done here); optionally
  answer dependency outages with 503 + a code so the apps can say
  "temporarily unavailable"; Redis availability / monitoring is Phase 16.
- **Approval:** required only for the 503 change.

### QF7 — List endpoints: regression guards incomplete (Low)

- **Evidence:** the live sweep passed on all 15 lists; measured query
  counts are low. Missing guards: N+1 (query count constant with more
  rows) for employees, admin factories / ledger / audit logs,
  organization audit logs and `/notifications`; systematic pagination
  boundaries (exact page size, size + 1, empty, invalid) per list; the
  order-list `from` / `to` at Tashkent midnight (18:59:59 / 19:00:00 UTC).
- **Proposed fix (tests only):** one data-driven test over every list
  route; the missing N+1 assertions; the midnight boundary case.
- **Approval:** not required.

### QF8 — UI test gaps (Low)

- **Web:** add e2e for a 390 px viewport, back / forward and refresh on
  protected pages, logout in another tab, a server-revoked session while a
  page is open, API / network error page, list pagination.
- **Customer app:** add a screen tour at 320 / 360 dp in uz / ru (the
  organization app has one) covering login, home, orders, order detail,
  notifications, profile and loading / empty / error states.
- **Approval:** not required (tests only, no UI change).

### QF9 — Release builds unverified since Phase 11; signing falls back silently (Low)

- **Evidence:** no release-mode build since Firebase was added; without
  `key.properties` a release build is signed with the debug key (by
  design, documented).
- **Proposed:** build release APKs of both apps in the gates (debug-key
  signed, marked non-publishable) and inspect the merged manifests;
  optionally make a release build fail without release signing unless
  explicitly allowed.
- **Approval:** required only for the Gradle behaviour change.

### QF10 — No continuous integration (Medium)

- **Evidence:** nothing runs the suites automatically. The only workflow
  files are Laravel skeleton leftovers in `backend/.github/workflows/`
  (GitHub reads only the repository-root `.github`), targeting `master`,
  SQLite and a PHP matrix — they never ran and would not run this
  PostgreSQL suite.
- **Impact:** every gate depends on someone running it by hand; a
  regression can be merged unnoticed.
- **Proposed fix:** a repository-root workflow: backend (PostgreSQL +
  Redis services, full suite, Pint), web (Vitest, tsc, eslint), Flutter
  (analyze + tests for core and both apps); remove the skeleton files.
- **Approval:** required (CI infrastructure, runner minutes).

### QF11 — Informational

- Dev PHP-FPM uses the stock pool (5 workers): p95 ≈ 0.5–1.0 s at 50
  simultaneous requests is queueing, not slow code; production sizing is
  Phase 16. No capacity is claimed from these numbers.
- No production backup automation; object-store backup not covered by
  `pg_dump` (Phase 16).
- The 7 live Flutter contract tests are skipped without environment
  variables; they are run in the gates.
- `artisan serve` without `--no-reload` drops the process environment
  and reads `backend/.env` (framework behaviour) — relevant only for ad-hoc
  test instances; recorded for the QA procedure.

**Totals:** Critical 0 · High 1 (QF1) · Medium 3 (QF2, QF4, QF10) ·
Low 6 (QF3, QF5–QF9) · Info (QF11). No flaky test; no contradiction with
the business rules was found (QF2 needs a design decision, not a rule
change).

## 19. Decisions needed

| # | Finding | Proposal |
|---|---|---|
| Q1 | QF1 | fix: detect failed uploads, refuse with a storage-unavailable error; best-effort post-commit deletes |
| Q2 | QF2 | (a) idempotency keys (+ interim wording), (b) wording only, or (c) accept |
| Q3 | QF3 | disposable-database e2e by default; may the existing `E2E` residue be removed from the development database? |
| Q4 | QF4 | response-schema contract test with a dev dependency (which library) |
| Q5 | QF6 | keep 500, or 503 + code for dependency outages |
| Q6 | QF9 | keep the debug-key fallback, or fail release builds without signing |
| Q7 | QF10 | add CI (GitHub Actions) and remove the skeleton workflows |
| Q8 | clean-environment test | may the development stack be taken down (volumes kept) to start a fresh stack with new volumes, then restored? |

QF5, QF7, QF8 are test additions and need no decision.

## 20. Planned execution (after approval)

1. Approved fixes, each with regression tests (QF1 first).
2. Test additions: QF5, QF7, QF8 (+ QF4 if approved).
3. Consolidated mutation run over authorization / tenant scope,
   subscription gates and entitlements, payments / refunds, notification
   recipients, rate limits, upload validation and the QF1 fix — target
   100 % killed except documented equivalents.
4. Gates: 3 full backend runs + random order; Pint; migrations; the
   disposable-copy live workflow for all four roles with cross-tenant
   checks; Phase 14 probes 67 / 67 and 56 / 56; Vitest / tsc / eslint /
   Playwright; Flutter analyze + tests + live contract tests; debug and
   release APKs with manifest inspection; Docker 8 / 8; clean environment
   (if Q8); `PHASE_15_QA_FINAL.md`; commit and push.
