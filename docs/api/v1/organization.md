# Organization — factory management (v1)

All endpoints: Bearer token, **FACTORY_OWNER or EMPLOYEE** with an active
membership (`auth:sanctum → active → role → tenant → can:<permission>`).
The factory is **always the caller's own**, resolved server-side; ids of
another factory's records return **404** (indistinguishable from unknown).
Permissions: `docs/architecture/FACTORY_MANAGEMENT.md` §3. A suspended
factory → 403 everywhere. Money: whole UZS integers. Lists are paginated
(`data.items`, `meta.pagination`; `per_page` 1–100, default 20).
Every change is audited (`GET organization/audit-logs`).

Subscription (Phase 11, [subscriptions.md](subscriptions.md)): while the
factory's subscription is read-only (expired, cancelled or none) every
non-GET request answers **403** `code: subscription_read_only` (after the
permission check); plan features gate analytics, exports and long report
periods (403 `feature_not_in_plan`); the plan's `max_employees` limits
employee creation (422 `plan_limit_reached`).

Common 422 rule: fields the server controls (`factory_id`, `owner_id`,
`user_id`, `role`, `status` where it has its own endpoint, `created_by`, …)
are **prohibited** — sending them fails validation rather than being
silently ignored.

## Profile and settings

## GET /api/v1/organization/profile

`factory.view`. **200** `data.factory` (Factory, with `settings` and `working_hours`).

## PATCH /api/v1/organization/profile

`factory.manage`. Partial: `legal_name`, `display_name`, `phone`,
`secondary_phone`, `email`, `description`, `address_line`, `city`,
`district`, `latitude`+`longitude` (both or neither). Phones normalized to
E.164.

## POST /api/v1/organization/profile/logo

`factory.manage`. `multipart/form-data`, field `logo`: jpg/png/webp,
≤ 2 MB, 64–4096 px. Stored in the private bucket; replaces the previous
logo. **200** `data.logo_url` (signed, 30 min).
Rate limit `organization-uploads`: 10 file uploads per minute per user,
shared with receipt uploads and expenses created with a receipt (429 +
`Retry-After`; Phase 14, D11).
**503** `code: storage_unavailable` (+ `Retry-After: 30`) when object
storage is unreachable: nothing is saved (Phase 15, QF1).

## GET /api/v1/organization/settings

`settings.view`. **200** `data.settings`: `accepts_orders`,
`accepts_pickup`, `accepts_delivery`, `minimum_order_amount`.

## PATCH /api/v1/organization/settings

`settings.manage`. Any of the four settings. `accepts_orders: false`
pauses new orders without suspending the factory. `minimum_order_amount`
must be a non-negative integer (decimals → 422).

## GET /api/v1/organization/settings/working-hours

`settings.view`. **200** `data.working_hours` (up to 7 entries, Monday = 1).

## GET /api/v1/organization/settings/districts

`settings.view`. **200** `data.district_ids`: the districts the factory
drives to (ids from `GET /regions`).

## PUT /api/v1/organization/settings/districts

`settings.manage`. `district_ids`: the whole list, from any region, also
districts that are not open yet; `[]` = none. Unknown or repeated ids → 422.
Customers of a district see the factory once it is open
([SERVICE_AREAS.md](../../architecture/SERVICE_AREAS.md) §3).
Audited: `factory.districts_updated`.

## PUT /api/v1/organization/settings/working-hours

`settings.manage`. Replaces the whole week:

```json
{ "days": [
  { "day_of_week": 1, "is_closed": false, "opens_at": "09:00", "closes_at": "19:00" },
  "… days 2–6 …",
  { "day_of_week": 7, "is_closed": true }
] }
```

Exactly 7 entries, each ISO day once; open days need `opens_at` <
`closes_at` (`HH:MM`). Opening at or after closing (including overnight
ranges) → 422 on `days.N.closes_at`; the database rejects it too.

## Employees (owner only)

`employees.create/update/delete` are owner-only permissions: they never take
effect for an employee, even if stored (Decision 1). Employees with
`employees.view` can list and read.

## GET /api/v1/organization/permissions

`employees.view`. The **grantable** catalog (`key`, `group`, `label`) —
owner-only permissions are not listed.

## GET /api/v1/organization/employees

`employees.view`. Query: `search` (name, phone, email, position), `status`
(`active` = employment and login active, `inactive` = deactivated,
`suspended` = login blocked).

## POST /api/v1/organization/employees

Owner only. Creates the login account (role `employee`, fixed server-side)
and the employment in **the owner's factory**. Phase 11 (D4): refused with
422 `plan_limit_reached` (`limit`, `allowed`, `used`) when the factory
already has the plan's `max_employees` non-deleted employees (any status;
the owner does not count); concurrent creations are serialized.

| Field | Rules |
|---|---|
| `first_name`, `last_name` | required, ≤ 60 |
| `phone` | required, E.164, unique among users |
| `email` | optional, unique |
| `password` + `password_confirmation` | required, 8–72, letters and numbers |
| `position` | optional, ≤ 100 |
| `hired_on` | optional, `YYYY-MM-DD` |
| `permissions` | optional list of catalog keys; **default none** (Decision 2); owner-only keys → 422 |
| `factory_id`, `role`, `user_id`, `owner_id`, `status`, `is_owner`, … | prohibited → 422 |

**201** `data.employee`:

```json
{ "id": 12, "position": "Measurer", "hired_on": "2026-09-01", "status": "active", "has_access": true,
  "account": { "id": 40, "first_name": "Jasur", "last_name": "Aliyev", "name": "Jasur Aliyev",
    "phone": "+998907654321", "email": null, "role": "employee", "status": "active",
    "last_login_at": null, "created_at": "2026-09-27T10:00:00+00:00" },
  "permissions": [] }
```

## GET /api/v1/organization/employees/{employee}

`employees.view`. Includes `permissions`.

## PATCH /api/v1/organization/employees/{employee}

Owner only. `first_name`, `last_name`, `phone`, `email`, `position`,
`hired_on`. `status`, `password`, `permissions` have their own endpoints
(→ 422 here).

## DELETE /api/v1/organization/employees/{employee}

Owner only. Ends the employment (soft delete, history kept), suspends the
login and revokes every session.

## POST /api/v1/organization/employees/{employee}/activate

Owner only. Employment **and** login set active.

## POST /api/v1/organization/employees/{employee}/deactivate

Owner only. Employment inactive: 403 on organization endpoints; the person
can still log in (e.g. to see their own profile).

## POST /api/v1/organization/employees/{employee}/suspend

Owner only. Login blocked and every session revoked immediately.

## POST /api/v1/organization/employees/{employee}/revoke-access

Owner only. Signs the employee out of every device. **200**
`data.revoked_sessions`.

## POST /api/v1/organization/employees/{employee}/reset-password

Owner only. `password` + `password_confirmation`; revokes every session.
Never logged.

## GET /api/v1/organization/employees/{employee}/permissions

`employees.view`. **200** `data.permissions` (sorted keys).

## PUT /api/v1/organization/employees/{employee}/permissions

Owner only. Body `{ "permissions": ["orders.view", "orders.measure"] }` —
the **complete** new set (`[]` removes all). Owner-only keys → 422, unknown
or duplicate keys → 422. Takes effect on the employee's next request.
**200** `data.permissions`, `data.granted`, `data.revoked`.

## Services and prices

Pricing models: `pricing_unit` `sqm` (per m²), `piece` (per item/unit),
`fixed` (flat); `kind` `main`, `additional` (attached to a main item),
`delivery`. Both are fixed once created.

## GET /api/v1/organization/services

`services.view`, or `orders.update` to add a service to an order — then the
active services only (FINAL_SYSTEM_CHECK.md C1). Display order. Query:
`search`, `status` (`active` | `inactive`). Each item has `current_price`
(or `null`).

## POST /api/v1/organization/services

`services.manage`. `name` (2–120), `description`, `kind`, `pricing_unit`,
`is_active`, optional `price` (integer UZS ≥ 0 — **also requires
`pricing.manage`**, 403 otherwise). Added at the end of the display order.

## PUT /api/v1/organization/services/order

`services.manage`. `{ "service_ids": [5, 2, 9] }` → positions 1, 2, 3.
Unknown, duplicate or other factories' ids → 422.

## GET /api/v1/organization/services/{service}

`services.view`.

## PATCH /api/v1/organization/services/{service}

`services.manage`. `name`, `description` only; `kind`, `pricing_unit`,
`price`, `is_active`, `sort_order` → 422.

## POST /api/v1/organization/services/{service}/activate

`services.manage`.

## POST /api/v1/organization/services/{service}/deactivate

`services.manage`. There is no delete: services carry order history.

## GET /api/v1/organization/services/{service}/prices

`pricing.view`. Full history, newest first: `amount`, `effective_from`,
`effective_to`, `is_current`, `created_by`.
With `?at=<ISO 8601>` the response also has `effective_price`: the price in
effect at that moment (`effective_from <= at < effective_to`), or `null`.

## POST /api/v1/organization/services/{service}/prices

`pricing.manage`. `{ "amount": 14000 }` (integer UZS ≥ 0; `12000.5` or
strings → 422). Closes the current price and starts the new one now.
**Existing orders keep the price they were created with** (snapshot).
**201** `data.service` with the new `current_price`.

## Customers

A factory's customers are its own records: walk-in customers it creates,
and app customers who ordered from it (linked by the customer's own action).
Creating a customer manually never links to or reveals a platform account.
Each record has a derived `type` (`registered` | `walk_in`), a `source`
(`manual` | `app`) and a per-factory `status` (`active` | `blocked`).
Financial figures are derived from orders and can never be written.
Details: `docs/architecture/CUSTOMER_MANAGEMENT.md`.

## GET /api/v1/organization/customers

`customers.view`. Query: `search` (name, e-mail or phone digits;
trigram-indexed), `type` (`registered` | `walk_in`), `status` (`active` |
`blocked`), `balance=outstanding`. The Phase 4 values
`status=registered|walk_in|with_balance` still work (deprecated aliases).
Each item has aggregates over the customer's orders that are not
cancelled/rejected: `orders_count`, `total_billed` (Σ final or estimated
total), `total_paid` (Σ paid, net of refunds), `outstanding` (Σ positive
remaining), `last_order_at`. Ordered newest first.

## POST /api/v1/organization/customers

`customers.create`. `name` (2–120), `phone` (E.164; unique among this
factory's walk-in records), optional `email`, `address_line`,
`latitude`+`longitude` (together), `notes` (factory-internal). Prohibited
(422): `user_id`, `factory_id`, `customer_profile_id`, `status`, `source`,
`type`, `blocked_*` and every financial field.

## GET /api/v1/organization/customers/{customer}

`customers.view`. With aggregates, `type`, `source`, `status`,
`blocked_at`, `blocked_reason`.

## PATCH /api/v1/organization/customers/{customer}

`customers.update`. Same fields and prohibitions as create; coordinates
change together (clearing both with `null` is allowed).

## GET /api/v1/organization/customers/{customer}/statistics

`customers.view`. Derived from orders only:

```json
{ "statistics": {
  "orders": { "total": 4, "open": 1, "completed": 1, "cancelled": 1, "rejected": 1,
    "by_status": { "pending": 0, "measuring": 1, "completed": 1, "cancelled": 1, "rejected": 1, "…": 0 } },
  "total_billed": 379960, "total_paid": 229980, "outstanding": 149980,
  "average_completed_order_value": 189980,
  "first_order_at": "2026-09-27T05:00:00+00:00", "last_order_at": "2026-09-27T05:10:00+00:00" } }
```

No orders → counts and sums 0, average and dates `null`.

## POST /api/v1/organization/customers/{customer}/block

`customers.update`. Body `{ "reason": "Unpaid twice" }` (3–500). The factory
takes no new orders from this customer (enforced by order creation); all
history, payments and balances stay. Already blocked → 422. Audited.

## POST /api/v1/organization/customers/{customer}/unblock

`customers.update`. Not blocked → 422. Audited.

## GET /api/v1/organization/customers/{customer}/orders

`customers.view` **and** `orders.view`. Order summaries, newest first,
with the pickup/delivery address **snapshots** of those orders — the
customer's address book is never exposed to factories.

## GET /api/v1/organization/customers/{customer}/payments

`customers.view` **and** `payments.view`. Payments and refunds on the
customer's orders, newest first.

## Dashboard and audit

## GET /api/v1/organization/dashboard

`reports.view`. Phase 11 (D5): quarter, year and custom periods longer than
31 days need the plan feature `advanced_reports` (403
`feature_not_in_plan`). The report period (Phase 10, shared by the dashboard,
expenses list, payments journal and analytics — FINANCE_ANALYTICS.md §6.3):

| Query | Meaning |
|---|---|
| `period=today` (default) | the business day `date` (default today, Asia/Tashkent) |
| `period=week` | Monday … Sunday of the week containing `date` |
| `period=month` / `quarter` / `year` | the full calendar month / quarter / year containing `date` |
| `period=custom&from=&to=` | any range, `to ≥ from`, at most 366 days inclusive |
| `from=&to=` (no `period`) | the same as custom — Phase 4 consumers keep working |

`date` is only for presets; `from`/`to` only for custom (else 422). Every
response echoes `period` with the server's `previous` and `next` periods
(`next` is null when it would start after today), so clients never do date
arithmetic. Every figure has one exact definition (FACTORY_MANAGEMENT.md §6,
FINANCE_ANALYTICS.md §9):

```json
{ "dashboard": {
  "period": { "type": "today", "from": "2026-09-27", "to": "2026-09-27", "timezone": "Asia/Tashkent",
              "previous": { "from": "2026-09-26", "to": "2026-09-26" }, "next": null },
  "pipeline": { "new": 1, "accepted": 0, "awaiting_measurement": 1, "in_process": 0, "ready": 0, "delivering": 0 },
  "orders": { "created": 5, "completed": 1, "cancelled": 1, "rejected": 1 },
  "billed_order_value": 189980, "average_order_value": 189980, "area_washed_sqm": "12.9150",
  "cash_collected": 279980, "refunds": 10000, "net_cash": 269980,
  "expenses": 50000, "operating_result": 219980,
  "receivables": { "outstanding": 109980, "orders_with_balance": 2 },
  "credits": { "outstanding": 37020, "orders_with_credit": 1 },
  "by_method": [
    { "method": "cash", "collected": 189980, "refunds": 10000, "net": 179980 },
    { "method": "card", "collected": 90000, "refunds": 0, "net": 90000 },
    { "method": "bank_transfer", "collected": 0, "refunds": 0, "net": 0 },
    { "method": "online", "collected": 0, "refunds": 0, "net": 0 } ],
  "expenses_by_category": [ { "category": "rent", "amount": 50000, "count": 1 } ] } }
```

`operating_result` = net cash − expenses: the approved profit *indicator*,
not accounting profit. `receivables` and `credits` (money to pay back,
Σ `credit_amount`) are point in time, not bound to the period. `by_method`
always has the four methods in this order; Σ `net` = `net_cash`.
`expenses_by_category` lists non-zero categories, largest first; Σ = `expenses`.
Phase 10 added `period.type/previous/next`, `credits`, `by_method` and
`expenses_by_category`; every earlier field is unchanged.

## GET /api/v1/organization/payments

`payments.view` (Phase 9). The factory's payments journal: payments and
refunds of its own orders, newest `paid_at` first, each with
`order_number` and `customer` (`id`, `name`). Query: the report period
(`period` / `date` / `from` / `to`, as for the dashboard, on `paid_at`;
optional — without one the journal covers all time), `method` (`cash` | `card` | `bank_transfer` | `online`), `type`
(`payment` | `refund`), `per_page`, `page`. `data.totals` sums the
**completed** rows of the whole filter (not only the page), same
definition as the dashboard's cash figures:

```json
{ "items": [ { "id": 81, "order_id": 40, "order_number": "CP-2026-000040", "type": "payment", "method": "cash",
    "status": "completed", "amount": 50000, "reference": null, "paid_at": "2026-09-27T09:15:00+00:00",
    "created_at": "2026-09-27T09:15:00+00:00", "customer": { "id": 12, "name": "Aziza Yusupova" } } ],
  "totals": { "payments": 50000, "refunds": 0, "net": 50000, "count": 1 },
  "period": { "type": "today", "from": "2026-09-27", "to": "2026-09-27", "timezone": "Asia/Tashkent", "previous": { "from": "2026-09-26", "to": "2026-09-26" }, "next": null } }
```

`period` echoes the resolved period (null: all time). For the same period,
`totals.net` equals the dashboard's `net_cash`.

## Expenses (Phase 10)

Business costs (BUSINESS_RULES §14): a fixed category (`electricity`,
`water`, `gas`, `rent`, `salary`, `detergent`, `transport`,
`equipment_repair`, `advertising`, `other`), a whole-soʻm `amount`
(1 … 10,000,000,000), the business date `spent_on` (Asia/Tashkent, not in
the future, not before 2020-01-01), an optional `description` (≤ 500) and an
optional private receipt. The server sets the factory, creator, editor and
timestamps — `factory_id`, `created_by`, `updated_by`, `deleted_by` → 422.
Other factories' and deleted expenses → 404. Every change is audited.

```json
{ "expense": { "id": 14, "category": "electricity", "amount": 1250000, "spent_on": "2026-09-25",
  "description": "September bill", "has_receipt": true,
  "receipt": { "url": "https://…signed…", "mime_type": "application/pdf", "size_bytes": 307200, "original_name": "receipt.pdf" },
  "created_by": { "id": 3, "name": "Demo Owner" }, "updated_by": null,
  "created_at": "2026-09-27T05:00:00+00:00", "updated_at": "2026-09-27T05:00:00+00:00" } }
```

## GET /api/v1/organization/expenses

`expenses.view`. Newest `spent_on` first. Query: the report period on
`spent_on` (optional — without one, all time), `category`, `per_page`,
`page`. List items carry `has_receipt` (no URL). `data.totals` covers the
whole filter: `{ "amount": 3250000, "count": 3, "by_category": [ { "category":
"rent", "amount": 3000000, "count": 1 }, … ] }` (largest first);
`data.period` echoes the resolved period (null: all time).

## POST /api/v1/organization/expenses

`expenses.create`. JSON `{ "category": "rent", "amount": 3000000,
"spent_on": "2026-09-01", "description": null }`, or multipart with an
optional `receipt` (jpg / png / webp / pdf, ≤ 5 MB). **201** `data.expense`.
A request carrying a receipt counts against `organization-uploads`
(10 file uploads / min per user; JSON-only expenses are not counted).
Audited as `expense.created`. With a receipt and storage unreachable:
**503** `storage_unavailable`, and the expense is **not** created either
(one transaction; Phase 15, QF1).

## GET /api/v1/organization/expenses/{expense}

`expenses.view`. The expense with creator, last editor and `receipt`
(signed URL, valid 30 minutes; null without a receipt).

## PUT /api/v1/organization/expenses/{expense}

`expenses.update`. Replaces `category`, `amount`, `spent_on`,
`description` (same rules as create; the receipt has its own endpoints).
Audited as `expense.updated` with `{field: [old, new]}` changes.

## DELETE /api/v1/organization/expenses/{expense}

`expenses.delete`. Soft delete (`deleted_at`, `deleted_by`): the expense
leaves every list, total, dashboard and analytics figure but stays
traceable. Audited as `expense.deleted`.

## POST /api/v1/organization/expenses/{expense}/receipt

`expenses.update`. Multipart `receipt` (jpg / png / webp / pdf, ≤ 5 MB).
Private object storage, one receipt per expense (the previous file is
removed). Audited as `expense.receipt_updated` (never with the URL).
Rate limit `organization-uploads` (10 / min per user, shared; 429).
**503** `code: storage_unavailable` (+ `Retry-After: 30`) when object
storage is unreachable: the current receipt is kept (Phase 15, QF1).

## DELETE /api/v1/organization/expenses/{expense}/receipt

`expenses.update`. Removes the receipt; audited as `expense.receipt_removed`
(nothing is audited when there was none).

## Analytics (Phase 10)

`analytics.view`. Every endpoint takes the report period (default today)
and echoes it. Definitions: FINANCE_ANALYTICS.md §9. Phase 11: the plan
must include `analytics` (403 `feature_not_in_plan`); Excel exports are in
[subscriptions.md](subscriptions.md).

## GET /api/v1/organization/analytics/trend

Money and orders per bucket: `bucket_start`, `bucket_end`, `gross_revenue`,
`refunds`, `net_revenue`, `expenses`, `operating_result`,
`orders_completed`, `billed_order_value`. Buckets cover the period exactly
(clipped at its ends; weeks Monday … Sunday); empty buckets are zeros. The
server picks `day` (≤ 31 days), `week` (≤ 92) or `month`; `?bucket=` may
override while the period has at most 62 buckets (else 422). `data.trend.totals`
= Σ buckets = the dashboard for the same period.

## GET /api/v1/organization/analytics/services

Items of orders **completed** in the period, per service and pricing unit
(extras and delivery under their own service): `service_id`,
`service_name`, `pricing_unit`, `orders`, `items`, `quantity` (decimal
string, 4 places), `amount`, `share_bp` (basis points of the items amount,
10000 = 100 %, half up per row). `totals`: `items_amount`,
`billed_order_value`, `order_adjustments` (= billed − items: minimum-order
top-up − discount). Σ amounts + adjustments = billed value.

## GET /api/v1/organization/analytics/customers

`active` (distinct customers with an order created in the period, any
status), `new` (their first order at this factory is in the period),
`returning` (= active − new), `with_balance` (point in time: owing on a
non-cancelled / non-rejected order), `top_by_billed` (up to 10: `factory_customer_id`,
`name`, `phone`, `orders`, `billed` of orders completed in the period,
ties by id) — **only with `customers.view` as well**, otherwise null.

## GET /api/v1/organization/activity

`orders.view` (Phase 9). Events of the factory's own orders, newest first,
derived from the append-only status history: `created`, `status_changed`,
`final_priced`, `final_price_confirmed`, `final_price_declined`. Each
event: `status`, `previous_status`, `note` (as on the staff order view),
`final_total` (price events only), `actor` (`role`, `name`), `order`
(`id`, `order_number`, `customer_name`). `actor=customer` keeps what
customers did (new app orders, confirmations, declines, cancellations);
`actor=staff` the rest. In-app only — push notifications are Phase 13.

## GET /api/v1/organization/audit-logs

`audit_log.view`. Newest first. Query: `action` (e.g.
`employee.permissions_changed`), `actor_id`. Each entry: `action`, `actor`
(`id`, `name`, `role`), `subject_type`, `subject_id`, `metadata` (e.g.
`{"changes": {"display_name": ["Old", "New"]}}`), `request_id`,
`created_at`. Passwords, tokens and secrets are never recorded.
