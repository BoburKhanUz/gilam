# Super Admin — platform views (v1, Phase 12)

All endpoints: Bearer token, **SUPER_ADMIN only** (`role:super_admin`);
owner, employee and customer tokens get 403, no token 401. Read-only, except the service areas at the end.
Design and decisions: `docs/architecture/SUPER_ADMIN_WEB.md` (D2, D4, D6).
Schemas: `PlatformDashboard`, `PlatformSubscriptionPayment`,
`PlatformAuditLog` in [../openapi.yaml](../openapi.yaml). Money: whole soʻm.
Periods: the report period of the organization dashboard (`period` /
`date` / `from` / `to`, Asia/Tashkent days, custom ≤ 366 days).

## GET /api/v1/admin/dashboard

Default period: this month. `data.dashboard`:

| Field | Meaning |
|---|---|
| `factories` | non-deleted factories: `total`, `active`, `suspended` |
| `subscriptions` | factories by the effective state of their latest term **now** (`trialing`, `active`, `past_due`, `expired`, `cancelled`, `none`) — the rules the API enforces, not stored status |
| `plans` | `[{plan, factories}]` among running terms (trialing / active / past due), by plan sort order |
| `employees` | `total` non-deleted employees; `factories_at_limit` running terms whose `max_employees` is reached |
| `payments_received` | `amount`, `count` of subscription payments with `paid_at` in the period (cash recorded — not revenue) |
| `new_subscriptions` | terms created in the period |
| `cancellations` | terms with `cancelled_at` in the period |
| `expirations` | terms that became `expired` in the period (from the hourly sync's audit entries) |
| `payments_by_month` | `[{month: "2026-10", amount, count}]`, every calendar month of the period, zero-filled |

No revenue, profit or MRR is reported (D6).

## GET /api/v1/admin/subscription-payments

The subscription ledger of every factory, newest `paid_at` first. Query:
the period (optional — all time without one), `factory_id`, `plan_id`
(the plan in force when the payment was recorded, or `none`), `method`,
`per_page` (1–100), `page`. Each row: the payment (with `notes`,
`recorded_by`), `factory` (`id`, `display_name`), `plan`, `plan_recorded`,
`recorded_by_name`. `data.totals`: `amount`, `count`, `by_plan`,
`by_method` of the whole filter; `data.period`: the resolved period or null.

Payments recorded before Phase 12 have `plan: null`, `plan_recorded:
false` — the plan at the time was not stored and is not guessed (D4).

## GET /api/v1/admin/audit-logs

Every factory's and the platform's audit trail, newest first. Query:
`scope` (`platform` | `factory`), `action`, `factory_id`, `actor_id`, the
period (optional, on `created_at`), `per_page`, `page`.

- **Platform actions** (`factory.*`, `owner.*`, `subscription.*`,
  `subscription_payment.*`, `subscription_plan.*`): full entry — actor name,
  metadata (field diffs, reasons, amounts), subject, request id.
- **Factory-internal actions** (orders, customers, employees, services,
  payments, expenses, the customer app): `metadata: null`,
  `details_withheld: true`, actor `name: null` (id and role only) — they can
  contain personal data the platform does not need (D2).

`data.actions` lists every audit action with its scope (filter choices).

## GET /api/v1/admin/regions

The switches of the service areas
([SERVICE_AREAS.md](../../architecture/SERVICE_AREAS.md) §2), not read-only
like the views above. `data.regions` (`Region`): `is_open`,
`open_districts_count` of `districts_count`, `factories_count` (active, takes
orders, serves a district there), `waiting_count` (customers).

## GET /api/v1/admin/regions/{region}

The same with `districts` (`District`), each with its own `is_open`,
`required_factories`, `factories_count` and `waiting_count`.

## PATCH /api/v1/admin/regions/{region}

`is_open` (required). The districts keep their own switches. Audit:
`region.opened` / `region.closed`.

## PATCH /api/v1/admin/districts/{district}

`is_open` and / or `required_factories` (1–100). The number is advice: a
district can be opened with fewer. Audit: `district.opened` /
`district.closed` (with the factories counted at that moment),
`district.updated` (the number).
