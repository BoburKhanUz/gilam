# Finance & Analytics (Phase 10)

Status: **implemented (Phase 10)** — designed in `0e0f489`, decisions D1–D5
approved (§17), implemented and verified as described here; §18 lists where
the implementation refined the design. The repository is the source of
truth; where it disagrees with an older specification the conflict is listed
in §1.3 and resolved in favour of the repository (or of the verified
business rules), never silently.

Related: `BUSINESS_RULES.md` §13–§16, §19 · `FACTORY_MANAGEMENT.md` §6 ·
`PRICING_ENGINE.md` · `ORDER_MANAGEMENT.md` · `DATABASE_DESIGN.md` §4.6 ·
`ORGANIZATION_MOBILE_APP.md`.

---

## 1. Current-state audit

Baseline (before any Phase 10 change), verified on branch
`claude/awesome-maxwell-eas2nn` at `10edf7d`:

| Check | Result |
|---|---|
| Backend tests | 480 passed / 11,546 assertions |
| API routes | 102 |
| Migrations | 28, 0 pending |
| Docker | 7/7 healthy |
| Working tree | clean |

### 1.1 What exists (reusable)

| Area | Existing piece | Notes |
|---|---|---|
| Dashboard | `App\Domain\Reports\FactoryDashboard::build()` + `GET organization/dashboard` (`reports.view`) | Pipeline, orders created / completed / cancelled / rejected, billed value, average order value (half-up), area washed, cash collected, refunds, net cash, expenses, operating result, receivables. `from`/`to` (Y-m-d, ≤ 366 days, default today), Asia/Tashkent days → UTC half-open range |
| Payments ledger | `payments` table + `RecordPayment` action + `POST organization/orders/{order}/payments` (`payments.create`) | Payment rows are never deleted. The action only records `type=payment`, as completed. Overpayment is rejected, and so are cancelled/rejected orders. Row lock on the order. `payment.recorded` audit |
| Payments journal | `GET organization/payments` (`payments.view`) | Filters: `from`, `to` (on `paid_at`, Tashkent days), `method`, `type`. `totals` = completed rows of the whole filter (payments, refunds, net, count) |
| Order money | `orders.paid_amount`; generated `remaining_amount` and `credit_amount` | Cancelled/rejected → remaining 0, credit = paid. `OrderPaymentState` = unpaid / partially_paid / paid / overpaid. Orders list `?payment_state=` filter |
| Customer statistics | `CustomerStatistics::for()` + `GET organization/customers/{id}/statistics` | Per customer: billed, paid, outstanding, average completed value |
| Order summary | `GET organization/orders/summary` | Counts by status / attention (Phase 9) |
| Expenses schema | `expenses` table, `Expense` model (BelongsToFactory, SoftDeletes, `media()` morph), `ExpenseCategory` enum (10 fixed categories) | CHECK `amount > 0`. `created_by` NOT NULL; `updated_by`, `deleted_by`. Indexes `(factory_id, spent_on)`, `(factory_id, category)`. Receipt = `media` collection `receipt` (DATABASE_DESIGN §4.6) |
| Media | `SingleFileCollection` (private object storage, signed URLs 30 min, one file per collection, audited in-transaction) | Already used for the factory logo and the customer avatar |
| Permissions | `expenses.view/create/update/delete`, `payments.view/create`, `reports.view`, `analytics.view` exist in `Permission`, are assignable to employees, and are labelled in the organization app | |
| Time | `BusinessDateRange` trait, `config('platform.business_timezone')` = Asia/Tashkent | |
| Money math | `App\Support\Decimal` (`divideRoundHalfUp`, scaled ints); money is `bigint` soʻm everywhere | |
| Indexes | orders `(factory_id, completed_at)`, `(factory_id, created_at)`, `(factory_id, status)`; payments `(factory_id, paid_at)`, `(factory_id, status)`, `order_id`; expenses `(factory_id, spent_on)`, `(factory_id, category)`; order_items `(factory_id, service_id)`, `order_id` | |
| Organization app | `ReportScreen` (today / last 7 / last 30 days), home "today's money" card, payments journal screen (totals shown), permission labels | The 7/30-day windows are computed on the client. This is date arithmetic only, but it does not match the plan's calendar presets |

### 1.2 What is missing

| # | Gap | Evidence |
|---|---|---|
| G1 | No expense endpoints at all | No controller or route. `expenses.*` keys are assignable but do nothing, so the dashboard's `expenses` and `operating_result` never reflect reality |
| G2 | No refund recording | `PaymentType::REFUND` exists, reports and journal read refunds, `credit_amount` is "to be refunded (Phase 10)" (BUSINESS_RULES §13, ORDER_MANAGEMENT O4, IMPLEMENTATION_PLAN "carried into Phase 6+"), but only `RecordPayment` exists |
| G3 | No expense or refund audit actions | BUSINESS_RULES §19: "payment, expense … entries are added with their endpoints". Only `payment.recorded` exists |
| G4 | No period presets | The plan requires today / week / month / quarter / year / custom. The API accepts only `from`/`to` |
| G5 | No breakdowns | No split by payment method or by expense category. No service figures. No customer counts |
| G6 | `analytics.view` is unused | No endpoint checks it |
| G7 | No credit (to-refund) figure in reports | Money owed back to customers is invisible outside single orders |
| G8 | Organization app has no expenses, refund or analytics UI | Deferred to Phase 10 by Phase 9 (IMPLEMENTATION_PLAN) |

### 1.3 Contradictions (repository wins)

| # | Older text | Repository / verified rule | Resolution |
|---|---|---|---|
| X1 | IMPLEMENTATION_PLAN: "revenue/expense/**profit** reporting" | BUSINESS_RULES §15: cash-basis operating result, labelled "operating result / profit indicator", **never plain "profit"** | Keep §15. No accrual profit, no cost of goods |
| X2 | DATABASE_DESIGN §4.5: `remaining_amount` = total − paid, "negative = refund owed" | Phase 6 migration: `remaining_amount ≥ 0` plus a separate generated `credit_amount`; cancelled/rejected → remaining 0, credit = paid | Fix the stale DATABASE_DESIGN line |
| X3 | Plan: period filters today/week/month/quarter/year/custom | API has only from/to; app offers rolling 7 / 30 days | Server-resolved calendar presets (§6.3); app switches to them |
| X4 | "Analytics" in the phase name / the `analytics.view` key | No analytics requirement is written beyond "dashboards"; BUSINESS_RULES §16 lists analytics, advanced reports and **exports** as Phase 11 plan-gated features | Phase 10 builds a small, defined analytics set behind `analytics.view` (§9). Plan gating stays Phase 11. **Export is deferred** |
| X5 | BUSINESS_RULES §13: "corrections are new rows (refunds) **or status changes**" | No endpoint changes a payment's status | Refund recording is in scope (it is carried to Phase 10). Voiding a mistaken payment is **decision D2** (recommended: defer) |
| X6 | Docs examples use "UZS" (e.g. PRICING_ENGINE) | UI rule: `189 980 soʻm` / `189 980 сум`; never $, USD or UZS on screen | Docs examples may keep the ISO code; UI strings are checked by a test / scan |
| X7 | Phase 9 PROJECT_STATE lists "Manager" as a pending decision | No new role, no "manager" | Unchanged: permissions only |

---

## 2. Requirements (verified sources only)

| # | Requirement | Source |
|---|---|---|
| R1 | Revenue / refunds / net revenue / expenses / operating result per BUSINESS_RULES §15 | IMPLEMENTATION_PLAN Phase 10; BUSINESS_RULES §15 |
| R2 | Outstanding receivables (point in time) | Plan; §15 |
| R3 | Dashboards | Plan |
| R4 | Period filters: today, week, month, quarter, year, custom | Plan |
| R5 | Reports computed server-side only | Plan (verify line) |
| R6 | Profit never conflated with revenue or with cash vs receivable | Plan (verify line); §15 |
| R7 | Expenses: fixed categories, amount, date, description, optional attachment, creator, audited | BUSINESS_RULES §14; DATABASE_DESIGN §4.6 |
| R8 | Refund recording (settles credit) and payment state in reports | BUSINESS_RULES §13; IMPLEMENTATION_PLAN "carried into 6+"; ORDER_MANAGEMENT O4 |
| R9 | Audit entries for payments and expenses | BUSINESS_RULES §19 |
| R10 | Organization app: expenses and analytics screens | IMPLEMENTATION_PLAN Phase 9 deferrals |
| R11 | Payment methods exactly cash, card, bank_transfer, online | DB CHECK; Phase 10 prompt |
| R12 | Asia/Tashkent business days; integer soʻm; uz + ru | BUSINESS_RULES; Phase 10 prompt |

Not required (therefore not built): accrual accounting, taxes / VAT,
payroll, invoices, cost allocation, budgets, forecasts, exports (X4),
subscription gating (Phase 11), Super Admin platform revenue (Phase 12),
notifications (Phase 13), payment gateway (Phase 13).

---

## 3. Existing reusable functionality (kept as is)

- `FactoryDashboard` stays the single implementation of the §15 metrics.
  Phase 10 extends it additively; existing keys keep their meaning and
  shape, so the organization app's home card and report screen keep
  working unchanged.
- `RecordPayment` locking and audit pattern → mirrored by `RecordRefund`.
- `BusinessDateRange` → extended by a `ReportPeriod` resolver (presets).
- `SingleFileCollection` → expense receipt.
- `ListRequest` pagination / envelope → expenses list.
- Orders list `?payment_state=unpaid|partially_paid|overpaid` → drill-down
  from the receivables and credits figures. No new list endpoint is needed.
- Payments journal (`type=refund`) → refunds list. No new endpoint.

---

## 4. Gaps → Phase 10 work items

| Gap | Work |
|---|---|
| G1 | Expense CRUD + receipt (backend, app) |
| G2 | `RecordRefund` action + endpoint + `staff_actions.refund` (backend, app) |
| G3 | Audit actions `payment.refunded`, `expense.created`, `expense.updated`, `expense.deleted`, `expense.receipt_updated`, `expense.receipt_removed` |
| G4 | `ReportPeriod` presets on the dashboard, expenses list, payments journal and analytics |
| G5 | Dashboard: `by_method`, `expenses_by_category`. Analytics: trend, services, customers |
| G6 | `analytics.view` on `organization/analytics/*` |
| G7 | Dashboard `credits` block (outstanding credit, orders with credit) |
| G8 | Organization app: expenses (list / form / detail), refund sheet, report screen presets + breakdowns, analytics screen |

---

## 5. Data model

**No migration is required.**

- `expenses` already has every column §14 needs. The receipt uses the
  existing polymorphic `media` table (collection `receipt`).
- A refund is a `payments` row with `type=refund`. The type, method and
  status CHECKs, the `amount > 0` CHECK and the "completed ⇒ paid_at" CHECK
  already cover it.
- Audit actions are `varchar` values of a PHP enum. New cases need no
  schema change.
- Indexes: every period filter runs on an existing `(factory_id, <date>)`
  index. The cancelled/rejected count filters `(factory_id, status)` then
  `cancelled_at`. That is small per factory, so no `(factory_id,
  cancelled_at)` index is added unless the performance check (§13) shows a
  sequential scan on a factory-sized set. If an index is needed, it becomes
  a forward-only, additive migration with a rollback test and docs.

Invariants that stay enforced (tested):

- `paid_amount = Σ completed payments − Σ completed refunds ≥ 0`
- `refund.amount ≤ credit_amount` at the time of the refund (under the
  order lock)
- A payment or refund row is never deleted
- An expense is soft-deleted only (`deleted_by`, `deleted_at`), and deleted
  expenses disappear from every figure

---

## 6. API design

All routes are under `/api/v1/organization`, use the standard envelope, and
run through the chain `auth:sanctum → active →
role:factory_owner,employee → tenant → can:<permission>`. Money is always an
integer (soʻm). Dates are `Y-m-d` business days (Asia/Tashkent), and
timestamps are ISO-8601 UTC.

### 6.1 Expenses (`expenses.*`)

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `expenses` | `expenses.view` | Period filter (§6.3) on `spent_on`, `?category=`, pagination; `totals: {amount, count, by_category[]}` for the whole filter |
| POST | `expenses` | `expenses.create` | `{category, amount, spent_on, description?}`; multipart `receipt?` (jpg/png/webp/pdf ≤ 5 MB) |
| GET | `expenses/{expense}` | `expenses.view` | Includes a signed `receipt_url`, creator and editor names |
| PUT | `expenses/{expense}` | `expenses.update` | The same fields |
| DELETE | `expenses/{expense}` | `expenses.delete` | Soft delete; sets `deleted_by`. The row stays in the database and is traceable in the audit log |
| POST | `expenses/{expense}/receipt` | `expenses.update` | Replace the receipt |
| DELETE | `expenses/{expense}/receipt` | `expenses.update` | Remove the receipt |

Validation:
- `category` is in the fixed enum.
- `amount` is an integer, 1 … 10 000 000 000.
- `spent_on` is a date, not after today in Tashkent, and not before 2020-01-01.
- `description` is at most 500 characters.
- `factory_id`, `created_by` and the `*_by` fields are never accepted from
  the client.

Another factory's expense returns 404: the global scope and route binding
apply.

### 6.2 Refunds (`payments.create`)

`POST orders/{order}/refunds` `{amount, method, reference?, notes?}`

1. Lock the order row.
2. Refuse with 422 `rule: no_credit` when `credit_amount = 0`.
3. Refuse with 422 `rule: refund_exceeds_credit` when `amount > credit_amount`.
4. Insert a completed `refund` row with `paid_at = now()`.
5. Set `paid_amount -= amount`.
6. Audit `payment.refunded` with `{order_id, amount, method, credit_before, credit_after}`.
7. Return the updated order detail and the payment row.

A refund is allowed in any status, including cancelled, rejected and
completed, because credit only exists when money was over-collected.

`OrderDetailResource.staff_actions` gains `refund: {max_amount}`, present
only when `credit_amount > 0` and the viewer holds `payments.create`.
`max_amount` is computed by the server, so the client never subtracts.

### 6.3 Period resolution (`ReportPeriod`)

Query: `?period=today|week|month|quarter|year|custom&date=Y-m-d&from=&to=`

| period | Range (Tashkent business days, inclusive) |
|---|---|
| `today` (default) | `date` … `date` |
| `week` | ISO week containing `date`: Monday … Sunday |
| `month` | 1st … last day of `date`'s month |
| `quarter` | First … last day of `date`'s calendar quarter |
| `year` | 1 Jan … 31 Dec of `date`'s year |
| `custom` | `from` … `to` (both required, `to ≥ from`, ≤ 366 days) |

- `date` defaults to today in Tashkent. Passing an earlier date navigates to
  previous periods.
- Periods are full calendar periods. Days after today simply have no data.
- Every response echoes `period: {type, from, to, timezone, previous: {from, to}}`.
  The server computes `previous`, so the app's "‹ ›" navigation never does
  date arithmetic on the client.
- Backward compatibility: plain `from`/`to` without `period` keeps working
  (it is treated as `custom`).
- Conversion: `from 00:00 Asia/Tashkent → UTC` inclusive, `(to + 1 day)
  00:00 Tashkent → UTC` exclusive (existing trait).

### 6.4 Dashboard (extended, `reports.view`)

`GET dashboard` accepts §6.3. It adds (the existing keys are unchanged):

- `by_method: [{method, collected, refunds, net}]`, always 4 rows in the
  fixed order cash, card, bank_transfer, online
- `expenses_by_category: [{category, amount, count}]`, non-zero categories
  only, sorted by amount descending
- `credits: {outstanding, orders_with_credit}`, point in time

### 6.5 Analytics (`analytics.view`)

| Path | Returns |
|---|---|
| `analytics/trend` | `series[]` of `{bucket_start, bucket_end, gross_revenue, refunds, net_revenue, expenses, operating_result, orders_completed, billed_order_value}`. `bucket` = `day` (period ≤ 31 days), `week` (≤ 92 days) or `month` (otherwise), chosen by the server; an override is allowed while the series has ≤ 62 buckets. Empty buckets are included as zeros |
| `analytics/services` | `items[]` of `{service_id, service_name, pricing_unit, orders, items, quantity, amount, share_bp}` for orders **completed** in the period, sorted by amount; `totals: {items_amount, billed_order_value, order_adjustments}` |
| `analytics/customers` | `{active, new, returning, with_balance, top_by_billed[≤10]}`. `top_by_billed` is included only when the viewer also holds `customers.view` (it carries names and phones) |

---

## 7. Permission model

Only existing keys are used. There is no new role, no "manager" and no new
permission key.

| Capability | Key | Owner | Employee |
|---|---|---|---|
| Dashboard / report (incl. breakdowns, credits) | `reports.view` | ✓ | if granted |
| Analytics (trend, services, customers) | `analytics.view` | ✓ | if granted |
| Customer names in top customers | `analytics.view` **and** `customers.view` | ✓ | if both granted |
| List / view expenses, see receipts | `expenses.view` | ✓ | if granted |
| Create expense | `expenses.create` | ✓ | if granted |
| Edit expense / receipt | `expenses.update` | ✓ | if granted |
| Delete expense | `expenses.delete` | ✓ | if granted |
| Record refund | `payments.create` | ✓ | if granted |
| Refund list | `payments.view` (journal `type=refund`) | ✓ | if granted |

- The factory owner holds every key through the membership, as today.
- A missing key returns 403, another factory's record returns 404, a
  customer token returns 403 (role middleware), and a blocked or suspended
  user returns 401/403 (existing).
- The app hides entry points without the key, but the server enforces every
  rule.

Decision D1: should refunds need a stronger key than `payments.create`?
Recommendation: no. A refund is a payment-ledger row and is capped by
credit. There is no new key (rule 8).

---

## 8. Calculation ownership

Every number shown in the app comes from the server. The app never adds,
subtracts, averages, rounds money or derives percentages. It only formats
integers (`189 980 soʻm`) and server strings.

| Figure | Owner |
|---|---|
| All §15 metrics, breakdowns, credits | `FactoryDashboard` |
| Period bounds, previous period, buckets | `ReportPeriod` |
| Expense totals / by category | Expenses list query |
| Refund cap | Order `credit_amount` (generated column) → `staff_actions.refund.max_amount` |
| Service share | `share_bp` (basis points, integer, half-up) from the server |
| Trend | `analytics/trend` |

The existing Phase 9 client-computed 7/30-day windows are removed in
favour of server presets.

---

## 9. Analytics definitions

Common to every metric:
- **Currency:** integer soʻm.
- **Timezone:** Asia/Tashkent days converted to a UTC half-open range.
- **Tenant:** `factory_id` = the current membership.
- **Rounding:** none unless stated (integers are summed). Half-up where a
  division occurs.

| Metric | Formula | Source | Included / excluded | Rounding | Permission |
|---|---|---|---|---|---|
| Gross revenue (`cash_collected`) | Σ amount | payments `type=payment` | `status=completed`, `paid_at` in period; pending / failed / cancelled excluded | — | reports.view |
| Refunds | Σ amount | payments `type=refund` | completed, `paid_at` in period | — | reports.view |
| Net revenue (`net_cash`) | gross − refunds | derived | | — | reports.view |
| Expenses | Σ amount | expenses | `deleted_at IS NULL`, `spent_on` in period | — | reports.view |
| Operating result | net revenue − expenses; label "operating result / profit indicator" | derived | | — | reports.view |
| Billed order value | Σ final_total | orders | `status=completed`, `completed_at` in period | — | reports.view |
| Average order value | billed ÷ completed count; null when there are 0 completed orders | orders | as billed | half-up to a whole soʻm | reports.view |
| Orders created / completed / cancelled / rejected | count | orders | created_at / completed_at / cancelled_at in period (by status) | — | reports.view |
| Area washed | Σ final_quantity of m² items | order_items ⋈ orders | orders completed in period | 4-decimal scaled | reports.view |
| Receivables | Σ remaining_amount > 0, count | orders | not cancelled / rejected; **point in time** (ignores the period) | — | reports.view |
| Credits | Σ credit_amount > 0, count | orders | all statuses; point in time | — | reports.view |
| By method | per method: collected, refunds, net | payments | completed, paid_at in period; all 4 methods listed | — | reports.view |
| Expenses by category | Σ amount, count per category | expenses | not deleted, spent_on in period | — | reports.view |
| Trend bucket | the metrics above per bucket | as above | as above | — | analytics.view |
| Service amount | Σ final_amount of items (fallback estimated_amount only when final is null, which cannot happen on completed orders) | order_items ⋈ orders | orders completed in period; child/extra items attributed to their own service | — | analytics.view |
| Service share | amount × 10 000 ÷ items_amount | derived | | half-up, basis points | analytics.view |
| Order adjustments | billed_order_value − Σ item amounts = minimum-order top-up − discount (delivery is itself an item of the delivery service) | derived | | — | analytics.view |
| Active customers | distinct factory_customer_id | orders | created_at in period, any status | — | analytics.view |
| New customers | active customers whose **first** order (any status) is in the period | orders | | — | analytics.view |
| Returning customers | active − new | derived | | — | analytics.view |
| Customers with balance | distinct customers with remaining_amount > 0 | orders | not cancelled / rejected; point in time | — | analytics.view |
| Top customers by billed | Σ final_total per customer, top 10 | orders | completed in period | — | analytics.view + customers.view |

Reconciliation tests (§14):
- Σ `by_method.net` = `net_cash`
- Σ `expenses_by_category.amount` = `expenses`
- Σ trend buckets = the period totals
- Σ service amounts + `order_adjustments` = `billed_order_value`
- The journal `totals.net` for the same period = `net_cash`

---

## 10. UX requirements (organization app)

- **Report screen:**
  - period chips: Bugun / Hafta / Oy / Chorak / Yil / Boshqa, with a custom
    date-range picker;
  - "‹ ›" previous/next navigation using the server's `previous`;
  - the period title comes from the server `from`/`to`, formatted in
    Tashkent;
  - sections: Money, By payment method, Expenses by category, Orders,
    Receivables (tap → orders `payment_state=unpaid|partially_paid`),
    Credits to refund (tap → orders `payment_state=overpaid`);
  - the operating result always carries its "profit indicator" caption.
- **Expenses:**
  - list with the period filter, a category filter, the server total and
    per-category totals;
  - add / edit form: category picker (10 localized categories), soʻm amount
    field (digits only, grouped display), date picker (not later than
    today), description, receipt photo (camera / gallery);
  - detail screen with the receipt preview (signed URL);
  - delete with confirmation.
  - Entry points are gated by the `expenses.*` keys.
- **Refund:** an order-detail action "Qaytarish / Возврат", shown only when
  `staff_actions.refund` is present. The sheet shows the refundable amount
  from the server, prefilled, and lets the user pick a method from the 4.
  Confirm, then refresh.
- **Analytics** (`analytics.view`):
  - trend bars drawn with plain Flutter widgets, with no new chart
    dependency;
  - services table with the server's share;
  - customer counts;
  - the top-customers list only when the server returns it.
- **Everywhere:**
  - uz (Latin) and ru;
  - `189 980 soʻm` / `189 980 сум`, never $, USD or UZS on screen;
  - long numbers use FittedBox / wrap instead of overflowing at 320 dp;
  - empty, zero, loading and error states on every screen.

## 11. Mobile / web impact

- `mobile-app-organization`:
  - new `features/expenses`, `features/analytics`;
  - changed `factory/report_screen`, `orders` detail (refund), `more_screen`
    menu and router;
  - l10n uz/ru;
  - tests;
  - APK rebuilt.
- `carpet_mobile_core`: at most a `ReportPeriod` model / date formatting
  helper, if it is shared. No money arithmetic is added.
- `mobile-app-customer`: no feature change. Regression only: after a refund,
  its order shows the reduced `credit_amount` ("Sizga qaytariladi") and the
  payment state, both from the server. The 68 tests must stay green.
- Super Admin web: none (Phase 12).

## 12. Security considerations

- Every new query is scoped by `BelongsToFactory` or an explicit
  `factory_id` from `TenantContext`, never from input. Cross-tenant tests
  cover each endpoint: 404 on another factory's expense or order, and
  another factory's data absent from all sums.
- Mass assignment: expense fillable excludes `factory_id` and the `*_by`
  fields. Refund input never takes `order_id`, `type`, `status` or
  `paid_at` from the client.
- Refund race: the order row lock plus a re-read of `credit_amount` inside
  the transaction. A concurrent double refund is tested and cannot exceed
  the credit.
- Receipts are private; URLs are signed with a 30-minute TTL; uploads are
  validated by MIME type and size; there is no public path.
- Audit metadata holds amounts and ids only, never tokens.
- Rate limit: the existing `api` limiter; the upload uses the existing
  pattern.
- Customer phones appear only in `top_by_billed` and only with
  `customers.view`.
- Scans before completion: secrets, keys, tokens, `.env`, signing keys,
  production URLs, debug prints, sensitive logs, cross-tenant queries,
  unauthorized financial endpoints.

## 13. Performance considerations

- Every aggregate is a single SQL `SUM` / `COUNT` with `GROUP BY` on
  indexed `(factory_id, date)` columns. No N+1 queries and no PHP loops over
  rows.
- Trend: one grouped query per source (payments, expenses, orders) using
  `date_trunc` on `AT TIME ZONE 'Asia/Tashkent'`. Buckets are filled with
  zeros in PHP (≤ 366 buckets).
- The period is capped at 366 days (existing).
- Verification runs EXPLAIN on the dashboard, trend and services queries
  against the dev database, and records the query count per request in a
  test (upper bound).

## 14. Testing strategy

Backend (PostgreSQL `_test` DB):

- **Period resolver:**
  - each preset;
  - ISO week across a year boundary (2026-12-31 → week of 2026-12-28 …
    2027-01-03);
  - month, quarter and year transitions;
  - leap day;
  - custom validation (missing / inverted / > 366 days);
  - `previous`.
- **Timezone** (on payments, expenses and orders):
  - same Tashkent day;
  - a payment at 23:59:59 Tashkent vs 00:00:00 the next day;
  - 19:00 UTC = 00:00 Tashkent;
  - month and year transitions.
- **Metrics:** every row of §9, including excluded statuses (pending /
  failed / cancelled payments, deleted expenses, cancelled orders in
  receivables) and the reconciliation identities.
- **Expenses:** CRUD, validation, soft delete excluded from totals, receipt
  replace / remove, audit entries.
- **Permissions:** each key, owner vs employee, customer 403.
- **Tenant isolation.**
- **Refund:**
  - no credit → 422;
  - over credit → 422;
  - partial and full refunds;
  - cancelled order refund;
  - paid_amount / credit updated;
  - journal and dashboard reflect it;
  - staff_actions.refund presence;
  - concurrency;
  - audit.
- **Analytics:** trend buckets (day / week / month, zero fill), services
  (shares sum ≈ 10 000 with half-up), customers (new vs returning), the
  top-customers gate.
- **Regression:** all 480 existing tests.

Mutation testing:
- A harness in the style of `mutate9.py`: mutate each boundary (`<` / `<=`
  on range ends), each status filter, each sign in the derived formulas, the
  permission middleware, the tenant scope and the refund caps.
- Target: every mutant killed, or documented as logically equivalent.

Flutter:
- Unit tests for model parsing.
- Widget tests for each new screen (uz / ru, 320 / 360 dp, empty, zero,
  large, long names, loading, error).
- A journey: add an expense → the report shows it; refund an overpaid order.
- A live contract test against Docker, with credentials from environment
  variables only.
- Customer app regression.

## 15. Deferred functionality

| Item | Why | Phase |
|---|---|---|
| Export (CSV / XLSX / PDF) | Only listed as a plan-gated feature (BUSINESS_RULES §16) | 11 (gating) — no verified requirement in 10 |
| Plan / feature gating of analytics | Subscription system | 11 (done: feature `analytics`, `advanced_reports`) |
| Voiding a mistaken payment (status change) | Changes past cash-basis reports retroactively; needs a rule (D2) | Pending decision |
| Refund beyond credit (goodwill refund) | Not a verified rule; discounts cover goodwill before completion | — |
| Per-factory expense categories | C8: fixed list by spec | — |
| Platform-wide revenue | Super Admin web | 12 |
| Gateway refunds (online) | Payment gateway integration | 13 |
| Audit-log viewer screen | Not in the Phase 10 tasks | not scheduled |
| Accrual profit, tax, payroll, budgets, forecasts | Not in any verified requirement | — |

## 16. Verification plan

1. Backend:
   - suite green (480 + new);
   - Pint;
   - `php -l` syntax;
   - OpenAPI lint with unique operationIds;
   - docs-sync check;
   - route list;
   - `migrate:status` (0 pending, no new migration expected);
   - `infra:check`;
   - `/up`;
   - Docker health.
2. Mutation run on the Phase 10 code; report killed / equivalent.
3. Live contract against Docker:
   - owner / employee credentials from env;
   - create, edit and delete an expense;
   - refund an overpaid demo order;
   - dashboard, trend, services and customers for each preset;
   - the dashboard `net_cash` equals the journal net;
   - another factory's owner gets 404 / no data.
4. Flutter:
   - org, customer and core suites;
   - analyze;
   - format;
   - live test;
   - release APK (cleartext off, INTERNET only).
5. Screens:
   - web build screenshots in uz / ru at 360 and 320 dp;
   - long numbers, long names, empty / zero / large;
   - loading and error states.
6. Security scan (§12) + tenant-isolation tests.
7. Docs:
   - IMPLEMENTATION_PLAN, PROJECT_STATE, MASTER_ARCHITECTURE;
   - `docs/api/v1/organization.md`, `orders.md`, OpenAPI;
   - BUSINESS_RULES §13–§15 (refund rule, periods);
   - DATABASE_DESIGN (X2);
   - FACTORY_MANAGEMENT §6;
   - `docs/mobile/organization/*`;
   - this file.
8. Commits in logical groups; push; clean tree.

## 17. Decisions (approved)

| # | Question | Decision |
|---|---|---|
| D1 | Refunds under `payments.create`? | **Approved:** `payments.create`, credit > 0, amount ≤ current credit; no new key or role |
| D2 | Void a mistaken completed payment (status → cancelled)? | **Approved: not implemented.** Payment rows stay immutable; corrections only through refunds where credit exists |
| D3 | Analytics set | **Approved:** exactly trend, services, customers (+ top customers with `customers.view`) |
| D4 | Export | **Approved: not implemented** (CSV / XLSX / PDF belong to plan feature gating, Phase 11) — delivered in Phase 11 as CSV over this document's queries (`SUBSCRIPTION_SAAS.md` D6 / D7) |
| D5 | Periods | **Approved:** full calendar periods (week Monday … Sunday) resolved by the server with previous / next; custom ≤ 366 days |

## 18. Implementation notes (refinements of the design)

- **Period echo:** every report response carries `period: {type, from, to,
  timezone, previous, next}`; `next` is null when it would start after
  today. The dashboard keeps `from` / `to` / `timezone` (existing clients
  unaffected). `date` is only for presets, `from` / `to` only for custom
  (422 otherwise). The payments journal and the expenses list take the same
  period but it is optional there (no period = all time, as before;
  `data.period` is then null).
- **`staff_actions.refund`** is omitted (not `false` / `null`) unless the
  order holds credit and the caller has `payments.create`.
- **`top_by_billed`** is `null` (not an empty list) without
  `customers.view`; an empty list means no completed orders.
- **Services** are grouped by service **and pricing unit** (quantities in
  different units are never summed); the name is the service's current name.
- **Expense list** items carry `has_receipt` and creator / editor names but
  no receipt URL; the detail adds `receipt` with a 30-minute signed URL.
  The organization app attaches photos (camera / gallery); PDF receipts are
  accepted by the API (other clients) and opened externally in the app.
- **Tenant context** is method-injected in the new controllers: Laravel
  caches controller instances per route, so constructor-injected request
  state could leak between requests in long-lived workers (found by the
  analytics permission test, fixed before completion).
- **Mobile:** the payments journal also moved from device-computed rolling
  7 / 30-day windows to server periods; no report date arithmetic remains on
  the device. Trend bar lengths are a visual scale of server figures only.
