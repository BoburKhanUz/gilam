# Subscription / SaaS (Phase 11)

Status: **implemented (Phase 11).** Decisions D1–D11 (§15) were approved
as recommended; §1–§14 are the audit and design they were approved on, and
§17 records what was built, including every point where the build is more
specific than the proposal. The repository is the source of truth for
existing behaviour; the master specification (§42–§45, §47, §51) and
`BUSINESS_RULES.md` §16 are the requirements.

Related: `BUSINESS_RULES.md` §1, §16, §19 · `DATABASE_DESIGN.md` §4.7, §13,
§14 · `MASTER_ARCHITECTURE.md` §8 (D3 payments) · `FINANCE_ANALYTICS.md`
§15 (export and gating deferred here) · `IMPLEMENTATION_PLAN.md` Phase 11 /
Phase 12.

---

## 1. Current state (audit)

Baseline verified at `152943e` on `claude/awesome-maxwell-eas2nn`, clean
tree: 535 backend tests / 14,196 assertions, 113 API routes, 28 migrations
(0 pending), Docker 7/7 healthy, `/up` 200, `infra:check` 5/5.

### 1.1 What exists

| Area | Existing piece | Notes |
|---|---|---|
| Schema | `subscription_plans` (code U, name, description, `price` bigint ≥ 0, `billing_interval` month/year, `trial_days` ≥ 0, `limits` jsonb, `is_active`, `sort_order`) | Migration `2026_09_28_000008`. "Keys defined with feature gating (Phase 11)" — DATABASE_DESIGN §4.7 |
| Schema | `subscriptions` (factory FK, plan FK, `status` trialing / active / past_due / cancelled / expired, snapshot `price` + `billing_interval`, `trial_ends_at`, `current_period_starts_at` / `_ends_at` (CK ends > starts), `grace_ends_at`, `cancel_at_period_end`, `cancelled_at`, `ended_at`, `created_by`) | Partial unique index: at most one live (trialing / active / past_due) per factory; IX `(factory_id, status)`, `(status, current_period_ends_at)`; never deleted |
| Models / enums | `SubscriptionPlan`, `Subscription` (BelongsToFactory), `SubscriptionStatus::live()`, `BillingInterval`, `Factory::subscriptions()`, `Factory::currentSubscription()` | Morph alias `subscription` |
| Permissions | `subscription.view`, `subscription.manage` in `App\Enums\Permission` | Assignable to employees, labelled in the organization app; **no route uses them** |
| Demo data | Plans STARTER 99,000 / BUSINESS 199,000 / PRO 399,000 soʻm per month, 14-day trial, `limits` = `{max_employees: 2/10/50, advanced_reports: false/true/true}`; demo factory on a BUSINESS trial | Dev DB: factory 1 trialing until 2026-10-11; factories 2 and 3 (smoke) have **no subscription** |
| Tests | One-live-subscription constraint, price snapshot relationship | `DatabaseIntegrityTest`, `RelationshipsTest` |
| Factory status | `active` / `suspended` (Super Admin, audited) — suspended factory: 403 everywhere | Separate from subscription state (Phase 4) |

### 1.2 What does not exist

No subscription service, lifecycle transitions, scheduler job, entitlement
resolution, feature gate, limit check, subscription payments, audit
actions, routes (admin or organization), OpenAPI entries, mobile screens,
or export of any kind (searched: `subscription`, `plan`, `feature`,
`quota`, `limit`, `entitlement`, `billing`, `trial`, `grace`, `export`,
`csv`, `xlsx`, `pdf` across backend, both apps, the shared package and
docs). Factory creation (`CreateFactoryWithOwner`) creates no subscription.
Employee creation has no limit check.

## 2. Requirements (verified sources only)

| # | Requirement | Source |
|---|---|---|
| S1 | Plans with price, duration, features; configurable by the Super Admin without a deploy; never hard-coded | Spec §42, §47; BUSINESS_RULES §16; plan Phase 11 verify line |
| S2 | Subscription lifecycle: active status, expiration, renewal, grace period | Spec §42, §44; plan Phase 11 |
| S3 | Subscription payment history | Spec §42 ("payment history"), §47 ("Subscription Payments"); plan Phase 11; DATABASE_DESIGN §14 (`subscription_payments` deferred to 11) |
| S4 | Expiry: state `EXPIRED`, "configured grace / read-only rules", never delete factory data | Spec §44; BUSINESS_RULES §16 |
| S5 | Feature-based checks, enforced server-side: employee limits, branches, advanced reports, exports, analytics, promotions, advanced CRM, API access, storage limits | Spec §43; BUSINESS_RULES §16; plan Phase 11 verify line |
| S6 | Super Admin can change a factory's subscription and manage plans | Spec §47 |
| S7 | Organization app has a Subscription screen (owner; employees by permission) | Spec §51 |
| S8 | Audit "subscription changed" | Spec §48; BUSINESS_RULES §19 |
| S9 | Export (deferred from Phase 10) | FINANCE_ANALYTICS §15 (D4); spec §43 lists "exports" as a plan feature — **no format is specified anywhere** |
| S10 | No real payment collection yet: manual / internal payments only (D3) | MASTER_ARCHITECTURE §8 D3; gateways Phase 13 |

Not Phase 11 (by the roadmap): the Super Admin **web** screens and
platform-revenue dashboards (Phase 12 — `IMPLEMENTATION_PLAN.md`: "Super
Admin Web … subscriptions, plans, platform revenue"), gateway integration
(Phase 13), marketplace commissions (spec §46).

## 3. Reconciliation (requirement → code → action)

| Requirement | Source | Existing code | Missing | Phase 11 action |
|---|---|---|---|---|
| Plans configurable | §42, §47 | table + model + demo seed | Admin API, validation of feature keys | Admin plan endpoints (create / update / activate / deactivate; never delete) |
| Features / limits | §43, DB §4.7 | `limits` jsonb, keys `max_employees`, `advanced_reports` (demo only) | Key catalogue, meaning, enforcement | A fixed **feature catalogue** in code (§6); plan values in `limits` jsonb — no new table (see X3) |
| Lifecycle | §42, §44 | status enum + dates + one-live index | Transitions, timing, grace | `SubscriptionLifecycle` domain service + hourly `subscriptions:sync` job; entitlements computed from timestamps so gating never waits for the job (§7) |
| Renewal + payment history | §42, §47 | — (DATABASE_DESIGN §14 defers `subscription_payments` to 11) | Ledger | **Migration:** `subscription_payments` (manual, D3); recording a payment renews the term |
| Grace / read-only | §44 | `grace_ends_at` column | Rule, length | Grace length from configuration; expired ⇒ read-only (decision D2 / D3) |
| Change subscription (admin) | §47 | — | Endpoints | Admin: assign / change plan, record payment (renew), cancel |
| Subscription screen | §51 | permission labels only | API + screen | `GET organization/subscription` (`subscription.view`) + app screen; `context` carries the entitlement summary for every member |
| Employee limits | §43 | `max_employees` key (demo) | Enforcement | Hard limit on employee creation, race-safe (§8) |
| Advanced reports | §43 | `advanced_reports` key (demo) | Meaning | Decision D5 |
| Analytics | §43 | Phase 10 `analytics/*` (`analytics.view`) | Plan gate | Feature `analytics` on `analytics/*` |
| Exports | §43, Phase 10 D4 | — | Everything | Decision D6 (formats) / D7 (datasets, app) |
| Branches, promotions, advanced CRM, API access, storage limits | §43 | no branch, promotion, public-API or storage-quota concept exists | Their modules | **Deferred** — no gate without a feature to gate (§14) |
| Audit | §48 | AuditLogger | actions | `subscription.*`, `subscription_plan.*`, `subscription_payment.recorded` |
| Platform revenue | §45 | — | Aggregations + screens | Phase 12 (Super Admin web); Phase 11 stores the ledger it needs |

### 3.1 Contradictions and how they are resolved

| # | Text | Repository / verified rule | Resolution |
|---|---|---|---|
| X1 | Spec §11 lists `subscription_plan_features` as a table | `subscription_plans.limits` jsonb, documented as "keys defined with feature gating (Phase 11)" | Keep the jsonb (no duplicate table); the **catalogue of allowed keys lives in code** (`PlanFeature` enum) and every write is validated against it |
| X2 | Spec example plan names STARTER / BUSINESS / PRO | "Do NOT hard-code" (§42) | Codes live only in data (demo seeder); application code checks **features**, never plan codes |
| X3 | Phase 11 prompt suggests features like `reports.view`, `exports.csv` | Permission keys already use those names — permission ≠ entitlement | Feature keys are a separate namespace (`analytics`, `exports`, `advanced_reports`, `max_employees`); a request needs the permission **and** the feature |
| X4 | "past_due" in the enum; spec speaks of "grace period" | No payment collection (D3) — nothing is "due" automatically | `past_due` = the grace window after a term ended unpaid (§7); no dunning, no automatic charge |
| X5 | Phase 10 deferral said "Export CSV/XLSX/PDF" | The spec names no format | Formats need a decision (D6); unspecified formats are deferred, not invented |
| X6 | `subscription.manage` exists | No factory-side mutation is specified (the Super Admin changes subscriptions, §47) | Decision D8 |
| X7 | "suspended" appears in the Phase 11 prompt's state list | Suspension is a **factory** status (Phase 4), not a subscription status | Unchanged: suspended factory ⇒ 403 everywhere, independent of the subscription |

## 4. Design overview

```
subscription_plans (Super Admin)          feature catalogue (code: PlanFeature)
   │  limits jsonb {analytics: bool, exports: bool,
   │                advanced_reports: bool, max_employees: int|null}
   ▼
subscriptions (one live per factory, history kept) ── subscription_payments (manual ledger)
   ▼
SubscriptionEntitlements::for(factory)  → state, read_only, features, limits, usage
   ▼
gates (server): read-only writes · feature:<key> routes · limits in the creating action
   ▼
API errors with stable codes → apps adapt (never decide)
```

## 5. Data model

**Existing, unchanged:** `subscription_plans`, `subscriptions` (no column
changes needed: status, periods, `grace_ends_at`, `cancel_at_period_end`,
`cancelled_at`, `ended_at` cover the lifecycle).

**New (one migration, forward-only):**

**subscription_payments** — the platform's ledger of what a factory paid
for its subscription (manual / internal, D3). Never deleted or edited.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `factory_id` | FK factories (restrict) | tenant of the row |
| `subscription_id` | FK subscriptions (restrict) | composite FK `(factory_id, subscription_id)` via a unique `(factory_id, id)` on `subscriptions` so a payment can never point at another factory's subscription |
| `amount` | bigint > 0 | whole soʻm |
| `method` | enum cash / card / bank_transfer / online | same list as order payments |
| `reference` | varchar(100) nullable | receipt / bank reference |
| `paid_at` | timestamp | when the money arrived |
| `period_starts_at`, `period_ends_at` | timestamp, CK ends > starts | the term this payment pays for |
| `recorded_by` | FK users (restrict) | the Super Admin |
| `notes` | varchar(500) nullable | |
| `created_at` | timestamp | append-only (no `updated_at`) |

Indexes: `(factory_id, paid_at)`, `(paid_at)` (platform revenue by period,
Phase 12), `subscription_id`. Rollback drops the table and the added unique
index; tested forward / rollback / forward on the test database; the dev
database is migrated forward only, never reset.

## 6. Feature / entitlement model

Plan values live in `subscription_plans.limits`; the **catalogue** is code:

| Key | Type | Gates | Default when absent |
|---|---|---|---|
| `analytics` | bool | `GET organization/analytics/*` | false |
| `exports` | bool | the export endpoints (D6 / D7) | false |
| `advanced_reports` | bool | decision D5 | false |
| `max_employees` | int ≥ 0 or null (= unlimited) | employee creation | 0? → decision D4 |

Unknown keys are refused when a plan is saved (422). Application code asks
`Entitlements::allows(Feature::ANALYTICS)` / `limit(Feature::MAX_EMPLOYEES)` —
never a plan code.

`SubscriptionEntitlements::for(factoryId)` returns one immutable value,
resolved once per request (memoised on the tenant context, no cross-request
cache — so a Super Admin change applies on the next request, no
invalidation problem):

```json
{ "state": "trialing|active|past_due|expired|cancelled|none",
  "read_only": false,
  "plan": {"id": 2, "code": "BUSINESS", "name": "Business"},
  "features": {"analytics": true, "exports": true, "advanced_reports": true},
  "limits": {"max_employees": 10},
  "trial_ends_at": "…", "current_period_ends_at": "…", "grace_ends_at": null,
  "cancel_at_period_end": false }
```

## 7. Lifecycle

State is derived from the live row **and the clock**, so an overdue job
never grants extra access; the hourly job only persists what the clock
already says and writes the audit entries.

| State | Begins | Ends | Staff can | API |
|---|---|---|---|---|
| `trialing` | Super Admin assigns a plan with `trial_days > 0` (and on factory creation, D1) | `trial_ends_at` | everything the plan includes | normal |
| `active` | a subscription payment is recorded (renewal) — term = `[start, start + interval)` | `current_period_ends_at` | everything the plan includes | normal |
| `past_due` | a trial / paid term ended without a new payment | `grace_ends_at` = end + configured grace days | everything the plan includes; the app shows a renewal warning | normal + `subscription.state` says so |
| `expired` | grace ended without payment | a payment (→ `active`) or a new assignment | **read-only**: every GET works (history, reports, analytics / exports only if the plan still lists them — D3), every write is refused | writes: 403 `code: subscription_read_only` |
| `cancelled` | Super Admin cancels immediately, or the term ends with `cancel_at_period_end` | a new assignment | same as expired | same as expired |
| `none` | the factory never had a subscription | an assignment | decision D1 | — |

Data is never deleted in any state (spec §44). Suspension stays a factory
status (X7). No state collects money (D3): renewal = the Super Admin
records a payment that arrived outside the platform.

## 8. Limits

Only `max_employees` has an underlying concept today.

- **Counts:** employees of the factory that are not soft-deleted (active,
  inactive and suspended count — re-activating must not bypass the limit);
  the owner is not an employee and never counts.
- **When:** checked in `CreateEmployee` inside its transaction, with the
  factory row locked (`SELECT … FOR UPDATE`) so two concurrent creations
  cannot both pass; tested with two database connections.
- **Hard limit:** refused with 422 `code: plan_limit_reached`
  (`limit: max_employees`, `allowed`, `used`). A downgrade never removes
  existing employees; it only blocks new ones.
- **Reset:** none (a count of current records, not a per-period quota).

## 9. Access / gating order

```
auth:sanctum → active → role → tenant → can:<permission> → subscription gates → business rule
```

- Permission, role and ownership are unchanged; entitlement is an
  additional, separate gate (X3).
- **Read-only gate:** one middleware on the organization group refuses
  non-GET requests when `read_only` (after the permission check, so a
  missing permission still reads 403 "no permission").
- **Feature gate:** `feature:<key>` route middleware → 403
  `code: feature_not_in_plan` (`feature`).
- **Limit:** in the domain action → 422 `code: plan_limit_reached`.
- Every code is documented in OpenAPI and mapped to localized text in the
  app. (402 was considered and not used: the API has no billing flow and
  clients already treat 403 as "not allowed"; decision D9.)

## 10. API

Super Admin (`role:super_admin`, never reachable with organization or
customer tokens):

| Method | Path | Purpose |
|---|---|---|
| GET / POST | `admin/subscription-plans` | list / create a plan (features validated against the catalogue) |
| GET / PATCH | `admin/subscription-plans/{plan}` | show / update (existing subscriptions keep their price snapshot) |
| POST | `admin/subscription-plans/{plan}/activate`, `/deactivate` | retire without deleting |
| GET | `admin/factories/{factory}/subscription` | current entitlement + history + payments |
| POST | `admin/factories/{factory}/subscription` | assign / change plan (starts a trial if the plan has one, else waits for a payment — D1) |
| POST | `admin/factories/{factory}/subscription/payments` | record a manual payment → renews the term (`active`) |
| POST | `admin/factories/{factory}/subscription/cancel` | at period end (default) or immediately |

Organization:

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `organization/context` (existing) | any member | + `subscription` summary (state, read_only, features, dates) — what the app needs to adapt, no prices |
| GET | `organization/subscription` | `subscription.view` | plan, state, dates, features, limits with usage, payment history of this factory |
| GET | exports (D6 / D7) | the underlying view permission + feature `exports` | |

Errors: 401, 403 (permission / `feature_not_in_plan` /
`subscription_read_only`), 404 (other factory / unknown), 409 (a second live
subscription — the partial unique index), 422 (validation,
`plan_limit_reached`), 429 where throttled. All operationIds unique; the
docs-sync test covers every route.

## 11. Security

- Organization endpoints read only the tenant's own subscription through
  the tenant context; the admin endpoints are the only cross-tenant code.
- Organization responses never include other factories, internal notes,
  `recorded_by`, or platform totals; prices of the factory's own plan are
  shown only with `subscription.view`.
- No billing secrets exist (D3); nothing to store.
- Tests: factory A cannot read / consume / export factory B; customer and
  organization tokens get 403 on `admin/*`; Super Admin gets 403 on
  `organization/*` (no tenant); employees need `subscription.view`.
- Audit: `subscription.assigned`, `subscription.renewed`,
  `subscription.cancelled`, `subscription.status_changed` (job, system
  actor), `subscription_plan.created / updated / activated / deactivated`,
  `subscription_payment.recorded`.

## 12. Exports (D6 / D7)

Whatever is approved reuses the Phase 10 query layer (`ReportPeriod`,
`FactoryDashboard`, the journal and expense queries) — no second set of
formulas. Rows are streamed (cursor, `StreamedResponse`), Asia/Tashkent
dates, integer soʻm, the same period rules and permissions, plus the
`exports` feature. Phase 11 shipped CSV; since 31 December 2026 the files are
Excel (`.xlsx`, `openspout/openspout`) with labels in the app language and
the list's totals. PDF would need another library.

## 13. Mobile

- **Organization app:** a "Obuna / Подписка" screen (`subscription.view`):
  plan, state with dates, what the plan includes, employees used / allowed,
  payment history, "renewal is arranged with the platform" (no in-app
  payment, D3). App-wide banner when `past_due` (renew soon) or read-only
  (writes disabled, reading works). Feature-unavailable state on analytics
  (and exports) when the plan lacks it; limit-reached message on
  "add employee". All from the server (`context.subscription`, error
  codes); the app never decides entitlement.
- **Customer app:** no subscription UI (customers never pay the platform).
  Only indirect effect: decision D10.

## 14. Deferred (with reasons)

| Item | Why |
|---|---|
| Branch limits, promotions, advanced CRM, API access, storage limits | No underlying module exists; a gate without a feature is meaningless — added with each module |
| Real payment collection, gateways, invoices, automatic renewal | D3 / Phase 13 |
| Super Admin web screens, platform revenue dashboards (§45) | **Done in Phase 12** — `SUPER_ADMIN_WEB.md`: plans, factory subscriptions and the payments ledger in the web app; "subscription payments received" (cash, no revenue / MRR, D6) on the dashboard; payments now snapshot their plan (D4) |
| Unspecified export formats | Not in the specification (D6) |
| Proration, plan-change credit, coupons, taxes | Not specified |

## 15. Decisions (approved as recommended)

| # | Question | Recommendation |
|---|---|---|
| D1 | Factories with **no** subscription (dev factories 2–3 today) and new factories | Factory creation assigns a plan chosen by the Super Admin (trial per plan). Existing factories without one are `none` = treated like `expired` (read-only) until the Super Admin assigns a plan — no automatic backfill, because plans are data |
| D2 | Grace period length ("configured") | `SUBSCRIPTION_GRACE_DAYS` configuration (default 7) applied to every term end (trial or paid); Super Admin-editable settings arrive with Phase 12 *(Phase 12 deferred platform settings — `SUPER_ADMIN_WEB.md` D5; the value stays configuration)* |
| D3 | Read-only scope | Every GET keeps working (orders, customers, history, reports); every write is refused (403 `subscription_read_only`). Features the plan lists (analytics, exports) stay readable — reading is never blocked by expiry |
| D4 | `max_employees` semantics | Count non-deleted employees (all statuses), owner excluded; hard limit at creation; missing key = unlimited? → recommend **absent = unlimited**, explicit `0` = none |
| D5 | What "advanced reports" gates | Dashboard periods beyond the current month's scope: `quarter`, `year` and custom ranges longer than 31 days; today / week / month stay basic |
| D6 | Export formats | **CSV only** (UTF-8 with BOM so Excel shows Cyrillic and ʻ; semicolon-free comma CSV); XLSX and PDF deferred (not specified, need new libraries) — **replaced by Excel (`.xlsx`) on 31 December 2026** at the owner's request |
| D7 | Export datasets and where | Payments journal, expenses, report summary (dashboard figures) for a period — API endpoints; organization app offers "Share CSV" (needs `share_plus` + a temp file) — or API-only now and UI in Phase 12 web |
| D8 | `subscription.manage` | Unused in Phase 11 (the Super Admin changes subscriptions, §47); documented, not removed |
| D9 | HTTP status for gates | 403 with codes `feature_not_in_plan` / `subscription_read_only`; 422 `plan_limit_reached` (not 402) |
| D10 | Customer orders to a read-only factory | Refused like a factory not accepting orders (existing 422 `factory_not_accepting_orders`); the factory stays in the directory with `accepts_orders: false`; customers keep viewing / cancelling their existing orders |
| D11 | Phase split with Phase 12 | Phase 11 delivers the admin **API** (plans, assignment, payments, cancel); the admin **web** and platform-revenue reports stay Phase 12 |

## 16. Testing and verification plan

- **Backend:** lifecycle transitions at exact boundaries (trial end, term
  end, grace end ±1 s; job idempotent), entitlement resolution per state,
  feature gates per route (owner / employee / missing permission / wrong
  plan / expired / other tenant / customer / Super Admin), read-only on every
  organization write (swept like the Phase 4 security sweep), limit at /
  below / above / concurrent (two connections) / deleted employee, plan
  validation, payment ledger, audit entries, exports (period, Tashkent
  boundaries, empty, large streamed, reconciliation with the Phase 10 API,
  tenant isolation), query counts, EXPLAIN on export queries; all 535
  existing tests stay green.
- **Mutation:** entitlement checks, `<` / `<=` on every boundary, state
  transitions, limit arithmetic, tenant scopes, permission / feature
  middleware, export filters; every survivor killed or documented
  equivalent.
- **Flutter:** parsing of captured fixtures, subscription screen, banners,
  feature-unavailable and limit-reached states, uz / ru, 320 / 360 dp; live
  contract test against Docker (credentials from env only).
- **Gate:** as Phase 10 (Pint, syntax, OpenAPI + unique ids, docs sync,
  routes, migrations incl. rollback test, infra, `/up`, Docker, Flutter
  analyze / format / tests, APK, screenshots, security scan, logical
  commits, clean tree, local HEAD = remote HEAD).

## 17. Implementation (as built)

### 17.1 Backend

| Piece | Where |
|---|---|
| Feature catalogue (`analytics`, `exports`, `advanced_reports`, `max_employees`) | `App\Enums\PlanFeature`; values in `subscription_plans.limits` (no new table — the jsonb column already models it) |
| Effective state (`trialing`, `active`, `past_due`, `expired`, `cancelled`, `none`) | `App\Enums\SubscriptionState`; `Domain\Subscriptions\Entitlements::resolve()` — from the latest term's dates and the clock only |
| Per-request resolution, memoised on the tenant context | `SubscriptionEntitlements` (one query per request, reset with the context — no cache to invalidate) |
| Lifecycle: assign / change plan, record payment (renewal), cancel, sync | `SubscriptionLifecycle` — every change locks the factory row; payments go to the ledger |
| Ledger | migration `2026_10_05_000001_create_subscription_payments_table` (forward only; `down()` tested on the test database): `subscription_payments` + unique `subscriptions(factory_id, id)` for the composite foreign key |
| Plans | `ManageSubscriptionPlans`; stored features are always the whole catalogue |
| Grace | `SUBSCRIPTION_GRACE_DAYS` (default 7) → `config('platform.subscriptions.grace_days')` |
| Read-only gate | middleware `writable` (`EnsureSubscriptionWritable`) on the organization group; priority after `Authorize`, so binding (404) and permission (403) answer first; the two previews that store nothing stay open |
| Feature gate | middleware `feature:<key>` (`RequirePlanFeature`) — `analytics/*` and `exports/*`; `AdvancedReports` for the dashboard and report export periods (D5) |
| Employee limit | `CreateEmployee` — factory row lock, count of non-deleted employees, 422 `plan_limit_reached` with `limit`, `allowed`, `used` |
| Read-only factories and customers (D10) | `Factory::acceptsAppOrders()` — `PlaceOrder` (app source), directory, profile and estimate `accepts_orders` |
| Factory creation (D1) | `subscription_plan_id` required, optional `subscription_payment` |
| Exports (D6 / D7) | `ExportController` over `PaymentJournal`, `ExpenseJournal` (the Phase 10 list queries, extracted — the list endpoints use the same classes) and `FactoryDashboard`; `App\Support\ExcelExport` (typed cells, no formulas, constant memory; CSV until 31 December 2026); limiter `exports` 10 / min per user |
| Scheduler | `subscriptions:sync`, hourly, without overlapping |
| Audit | `subscription.assigned`, `subscription.plan_changed`, `subscription.renewed`, `subscription.cancelled`, `subscription.status_changed` (system actor), `subscription_payment.recorded`, `subscription_plan.created / updated / activated / deactivated` |

Routes (14 new; 127 in total): `admin/subscription-plans` (GET, POST),
`admin/subscription-plans/{plan}` (GET, PATCH), `…/{plan}/activate`,
`…/{plan}/deactivate`, `admin/factories/{factory}/subscription` (GET, POST),
`…/subscription/payments`, `…/subscription/cancel`,
`organization/subscription`, `organization/exports/payments | expenses |
report`. Reference: `docs/api/v1/subscriptions.md`, `openapi.yaml`.

More specific than the proposal:

- A payment during a running trial starts the paid term at the trial's
  end; during a paid term it extends it; in grace or after expiry it starts
  now (after expiry: a new term on the latest plan). A plan without a trial
  gets a one-second placeholder term that the first payment replaces within
  the same transaction.
- Cancel at period end has no grace period; an immediate cancel is
  read-only at once.
- Changing to the plan a factory already has is a no-op (no audit entry);
  an inactive plan can be kept but not newly assigned.
- The admin factory list and detail carry the subscription summary
  (`latestSubscription`, eager-loaded).
- The organization subscription endpoint shows the factory's own payments
  without `recorded_by` / `notes`; the Super Admin view adds them and the
  term history.

### 17.2 Organization app

`features/subscription/`: summary parsed from the context (an older
contract without it hides nothing), Obuna screen (`subscription.view`),
banner above the tab bar (past due with the grace date / read-only),
feature-unavailable view on analytics (no request is made), locks on the
quarter / year chips without `advanced_reports` (the server's refusal
shows a lock, no retry), employees usage and limit message, "Share CSV"
(`share_plus`) on the report, the expenses list and the payments journal
when the plan includes exports. Error codes `subscription_read_only`,
`feature_not_in_plan`, `plan_limit_reached` have uz / ru texts.

### 17.3 Verification

Backend 70 subscription tests (lifecycle boundaries, gate sweep over every
organization write, limits incl. two-connection concurrency, exports
reconciled with the Phase 10 endpoints, tenant / role isolation, query
counts); mutation 85 / 85 killed; live verification against Docker (items
1–9 of the Phase 11 prompt); EXPLAIN of the export and entitlement queries
(indexes `payments(factory_id, paid_at)`, `expenses(factory_id, spent_on)`,
`subscriptions(factory_id, id)`, `employees(factory_id, status)`). The
export reads 500 rows per query; a very large range therefore sorts the
matching rows once per chunk — acceptable at one factory's volume and
documented as a known cost.

