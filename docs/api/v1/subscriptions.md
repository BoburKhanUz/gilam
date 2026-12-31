# Subscriptions and exports (v1, Phase 11)

Design and decisions D1–D11: `docs/architecture/SUBSCRIPTION_SAAS.md`.
Schemas: `SubscriptionSummary`, `SubscriptionOverview`, `SubscriptionPlan`,
`SubscriptionPayment`, `SubscriptionPaymentInput` in [../openapi.yaml](../openapi.yaml).
Money: whole soʻm integers. No payment is collected through the API:
subscription payments are recorded after the money arrived (manual payments,
no gateway).

## How a subscription decides access

The state is computed from the latest term's dates **on every request**;
the hourly `subscriptions:sync` job only persists it and writes the audit
entries (access never waits for the job).

| State | When | Organization API |
|---|---|---|
| `trialing` / `active` | inside the term | everything the plan includes |
| `past_due` | the term ended; grace (`SUBSCRIPTION_GRACE_DAYS`, default 7) runs | everything the plan includes; `grace_ends_at` is set |
| `expired` | grace ended without a payment | **read-only** |
| `cancelled` | cancelled immediately, or the term ended with cancel-at-period-end | **read-only** |
| `none` | the factory never had a plan (D1: no automatic backfill) | **read-only** |

Read-only (D3): every GET keeps working (including analytics and exports
when the plan lists them); every other request is refused with **403**
`code: subscription_read_only` — except the two previews that store
nothing (`POST organization/pricing/preview`,
`POST organization/orders/{order}/calculation/preview`). Customers cannot
place new app orders at a read-only factory (D10: 422
`factory_not_accepting_orders`, `accepts_orders: false` in the directory);
they keep viewing and cancelling existing orders.

Plan features (catalogue, never plan codes):

| Feature | Gates | Refusal |
|---|---|---|
| `analytics` | `GET organization/analytics/*` | 403 `feature_not_in_plan`, `feature: analytics` |
| `exports` | `GET organization/exports/*` | 403 `feature_not_in_plan`, `feature: exports` |
| `advanced_reports` | dashboard and report export periods: quarter, year, custom > 31 days (D5) | 403 `feature_not_in_plan`, `feature: advanced_reports` |
| `max_employees` | creating an employee: non-deleted employees of any status count, the owner never (D4); null = unlimited, 0 = none | 422 `plan_limit_reached`, `limit`, `allowed`, `used` |

Gate order: `auth → active → role → tenant → route binding → permission →
subscription gates → business rule` — another factory's id stays 404 and a
missing permission stays a plain 403 (no `code`).

## GET /api/v1/admin/subscription-plans

SUPER_ADMIN only. `data.plans`: every plan (active and inactive) by
`sort_order`, each with `features` (the whole catalogue) and
`subscriptions_count`. `data.features_catalogue` (Phase 12): `[{key, type:
flag | limit}]` — forms render from it.

## POST /api/v1/admin/subscription-plans

SUPER_ADMIN only. Creates a plan.

| Field | Rules |
|---|---|
| `code` | required, `^[A-Z][A-Z0-9_]{1,31}$`, unique; fixed afterwards |
| `name` | required, 2–120 |
| `description` | optional, ≤ 2000 |
| `price` | required, integer 0 … 1,000,000,000 per interval |
| `billing_interval` | required, `month` \| `year` |
| `trial_days` | required, 0 … 365 (0: the first payment is needed at assignment) |
| `sort_order` | optional, 0 … 10000 |
| `features` | required object: `analytics`, `exports`, `advanced_reports` (strict booleans), `max_employees` (integer ≥ 0 or null); other keys → 422 |
| `is_active`, `limits`, `id` | **prohibited** |

**201** `data.plan`. Audit: `subscription_plan.created` (no factory).

## GET /api/v1/admin/subscription-plans/{plan}

SUPER_ADMIN only. `data.plan`; unknown id → 404.

## PATCH /api/v1/admin/subscription-plans/{plan}

SUPER_ADMIN only. Any subset of the create fields except `code` (422).
`features` merges into the current values. Factories on the plan get a
feature change on their next request; their price snapshot never changes.
Audit: `subscription_plan.updated` with the changes (nothing when nothing
changed). Plans are never deleted (`DELETE` → 405).

## POST /api/v1/admin/subscription-plans/{plan}/activate

SUPER_ADMIN only. Offers the plan again. Idempotent. Audit
`subscription_plan.activated`.

## POST /api/v1/admin/subscription-plans/{plan}/deactivate

SUPER_ADMIN only. Stops new assignments (422 `subscription_plan_inactive`);
factories already on the plan keep it. Idempotent. Audit
`subscription_plan.deactivated`.

## GET /api/v1/admin/factories/{factory}/subscription

SUPER_ADMIN only. `SubscriptionOverview`: `subscription` (summary + `price`,
`billing_interval`, `current_period_starts_at`), `usage.max_employees`
(`used`, `allowed`), `payments` (with `recorded_by`, `notes`) and `history`
(every term, newest first).

## POST /api/v1/admin/factories/{factory}/subscription

SUPER_ADMIN only. Body: `plan_id` (required), optional `payment`
(`amount`, `method`, `reference`, `paid_at`, `notes` — no other keys).

- A running term: the plan changes, the dates stay, the new price is
  snapshotted (no proration). Audit `subscription.plan_changed`
  (`from` / `to` codes).
- No running term: a plan with `trial_days > 0` starts the trial; a plan
  without a trial needs `payment` (422 `subscription_payment_required`); an
  inactive plan → 422 `subscription_plan_inactive`. Audit
  `subscription.assigned`.

The factory row is locked for the change (one live term per factory is also
a database constraint). **200** the overview.

## POST /api/v1/admin/factories/{factory}/subscription/payments

**Idempotent** (Phase 15): send an `Idempotency-Key` header and reuse it on
retries — see [README › Idempotent writes](../README.md#idempotent-writes-phase-15).

SUPER_ADMIN only. Records money that already arrived: `amount` (1 …
1,000,000,000), `method` (`cash` \| `card` \| `bank_transfer` \| `online`),
optional `reference` (≤ 100), `paid_at` (default now, not in the future),
`notes` (≤ 500). The paid term is one billing interval starting at the end
of a running trial / paid term, otherwise now (late payment in grace, or a
new term on the latest plan after expiry / cancellation). Clears
cancel-at-period-end. 422 `no_subscription` if the factory never had a
plan. Since Phase 12 the payment stores the plan in force
(`subscription_payments.subscription_plan_id`); the platform ledger is
`GET admin/subscription-payments` ([admin-platform.md](admin-platform.md)). **201** `data.payment` + the overview. Audit
`subscription_payment.recorded`, `subscription.renewed`.

## POST /api/v1/admin/factories/{factory}/subscription/cancel

SUPER_ADMIN only. Body `immediately` (boolean, default false). Default:
access continues until the end of the current term, then `cancelled` (no
grace). `immediately: true`: read-only now. 422 `no_live_subscription`
without a running term. No data is deleted. Audit `subscription.cancelled`.

## GET /api/v1/organization/subscription

`subscription.view`. The caller's own factory only: the overview without
`history` and without the internal payment fields (`recorded_by`, `notes`).
There is no organization-side change endpoint: `subscription.manage` stays
in the permission catalogue unused (D8); renewals are arranged with the
platform.

## Excel exports

`GET organization/exports/*` need the list's view permission **and** the
plan feature `exports`; rate limit 10 per minute per user (429). Files are
`.xlsx` workbooks with one sheet: a bold, frozen header row, column widths,
typed numbers and dates (Asia/Tashkent; amounts whole soʻm) and the list's
totals in bold below. Labels are Uzbek or Russian by `Accept-Language`
(default Uzbek). Text is always a text cell, never a formula, whatever it
starts with. The file is built before the response starts (constant memory)
and deleted from the server once sent.
Filename: `<kind>_<from>_<to>.xlsx`, or `<kind>_all.xlsx` without a period.
Every figure comes from the Phase 10 query / report code — nothing is
recomputed for the export.

## GET /api/v1/organization/exports/payments

`payments.view` + `exports`. Query as the payments journal: the report
period (optional; all time without one), `method`, `type`. Rows = the
journal's rows for the same filter, same order. Columns: id, paid at,
order number, customer, type, method, status, amount, reference; below them
received, refunded and net = the journal's `totals` (completed rows).

## GET /api/v1/organization/exports/expenses

`expenses.view` + `exports`. Query as the expense list: the report period
(optional), `category`. Columns: id, date, category, amount,
description, created by, created at; below them the list's `totals.amount`;
deleted expenses are never included.

## GET /api/v1/organization/exports/report

`reports.view` + `exports`. The dashboard of the period (same period rules,
default today, D5's `advanced_reports` rule) as metric / value rows under
section titles: period, orders (with the area washed), money (billed and
average order value — empty when no order was completed — cash collected,
refunds, net cash, expenses, operating result), payment methods, expenses by
category, debts and credits now, orders in progress now.
