# Organization — factory management (v1)

All endpoints: Bearer token, **FACTORY_OWNER or EMPLOYEE** with an active
membership (`auth:sanctum → active → role → tenant → can:<permission>`).
The factory is **always the caller's own**, resolved server-side; ids of
another factory's records return **404** (indistinguishable from unknown).
Permissions: `docs/architecture/FACTORY_MANAGEMENT.md` §3. A suspended
factory → 403 everywhere. Money: whole UZS integers. Lists are paginated
(`data.items`, `meta.pagination`; `per_page` 1–100, default 20).
Every change is audited (`GET organization/audit-logs`).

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

## GET /api/v1/organization/settings

`settings.view`. **200** `data.settings`: `accepts_orders`,
`accepts_pickup`, `accepts_delivery`, `minimum_order_amount`.

## PATCH /api/v1/organization/settings

`settings.manage`. Any of the four settings. `accepts_orders: false`
pauses new orders without suspending the factory. `minimum_order_amount`
must be a non-negative integer (decimals → 422).

## GET /api/v1/organization/settings/working-hours

`settings.view`. **200** `data.working_hours` (up to 7 entries, Monday = 1).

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
and the employment in **the owner's factory**.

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

`services.view`. Display order. Query: `search`, `status` (`active` | `inactive`).
Each item has `current_price` (or `null`).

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

`reports.view`. Query `from`, `to` (`YYYY-MM-DD`, business-timezone dates,
inclusive, both or neither, max 366 days; default today). Every figure has
one exact definition (FACTORY_MANAGEMENT.md §6):

```json
{ "dashboard": {
  "period": { "from": "2026-09-27", "to": "2026-09-27", "timezone": "Asia/Tashkent" },
  "pipeline": { "new": 1, "accepted": 0, "awaiting_measurement": 1, "in_process": 0, "ready": 0, "delivering": 0 },
  "orders": { "created": 5, "completed": 1, "cancelled": 1, "rejected": 1 },
  "billed_order_value": 189980, "average_order_value": 189980, "area_washed_sqm": "12.9150",
  "cash_collected": 279980, "refunds": 10000, "net_cash": 269980,
  "expenses": 50000, "operating_result": 219980,
  "receivables": { "outstanding": 109980, "orders_with_balance": 2 } } }
```

`operating_result` = net cash − expenses: the approved profit *indicator*,
not accounting profit.

## GET /api/v1/organization/payments

`payments.view` (Phase 9). The factory's payments journal: payments and
refunds of its own orders, newest `paid_at` first, each with
`order_number` and `customer` (`id`, `name`). Query: `from` + `to`
(business-timezone dates on `paid_at`, inclusive, both or neither),
`method` (`cash` | `card` | `bank_transfer` | `online`), `type`
(`payment` | `refund`), `per_page`, `page`. `data.totals` sums the
**completed** rows of the whole filter (not only the page), same
definition as the dashboard's cash figures:

```json
{ "items": [ { "id": 81, "order_id": 40, "order_number": "CP-2026-000040", "type": "payment", "method": "cash",
    "status": "completed", "amount": 50000, "reference": null, "paid_at": "2026-09-27T09:15:00+00:00",
    "created_at": "2026-09-27T09:15:00+00:00", "customer": { "id": 12, "name": "Aziza Yusupova" } } ],
  "totals": { "payments": 50000, "refunds": 0, "net": 50000, "count": 1 } }
```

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
