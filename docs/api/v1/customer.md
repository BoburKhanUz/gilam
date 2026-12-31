# Customer app endpoints (v1)

All endpoints: Bearer token, **CUSTOMER only** (`auth:sanctum → active →
role:customer`). There is no customer id in any path: every endpoint acts
on the signed-in customer's own data. Owners, employees and the Super Admin
get 403; a suspended account gets 403; no token 401. Base URL `/api/v1`.
Design: `docs/architecture/CUSTOMER_MANAGEMENT.md`. Schemas:
`CustomerProfile`, `CustomerAddress`, `CustomerOrder` in
[../openapi.yaml](../openapi.yaml).

## GET /api/v1/customer/profile

```json
{ "success": true, "message": "OK", "data": { "profile": {
  "name": "Nodira Karimova", "first_name": "Nodira", "last_name": "Karimova",
  "phone": "+998901112233", "email": "nodira@example.com",
  "verification": { "phone_verified": false, "phone_verified_at": null, "email_verified": false, "email_verified_at": null },
  "preferred_locale": "uz", "has_password": true, "avatar_url": null, "status": "active", "member_since": "2026-09-27T10:00:00+00:00" } } }
```

## PATCH /api/v1/customer/profile

| Field | Rules |
|---|---|
| `name` | 2–120 (display name) |
| `first_name`, `last_name` | optional, ≤ 60 |
| `email` | valid, unique, lower-cased; **changing it requires `current_password`** (if the account has a password) and clears e-mail verification |
| `current_password` | required only when `email` changes and `has_password` is true |
| `preferred_locale` | `uz`, `ru`, `en` |
| `phone` | **prohibited** until OTP verification exists (D4) |
| `role`, `status`, `password`, `permissions`, `factory_id`, verification timestamps, financial fields, … | prohibited → 422 |

Audited as `customer.profile_updated` with the **names** of changed fields
only (never their values).

## POST /api/v1/customer/profile/avatar

`multipart/form-data`, field `avatar`: jpg/png/webp, ≤ 2 MB, 64–4096 px.
Stored privately; the response's `avatar_url` is a 30-minute signed URL.
Replaces any previous avatar. **Rate limit:** 10/minute per customer.
**503** `code: storage_unavailable` (+ `Retry-After: 30`) when object
storage is unreachable: nothing is saved (Phase 15, QF1).

## DELETE /api/v1/customer/profile/avatar

Removes the avatar (message says so when there was none).

## GET /api/v1/customer/addresses

The whole address book (≤ 20, so not paginated): default first, then
oldest first.

## POST /api/v1/customer/addresses

| Field | Rules |
|---|---|
| `district_id` | optional, from `GET /api/v1/regions`; an order to the address then needs an open district the factory serves |
| `title` | required, ≤ 60 (e.g. Home, Work) |
| `address_line` | required, 3–255 |
| `apartment`, `entrance` | optional, ≤ 20 |
| `floor` | optional, ≤ 10 |
| `latitude`, `longitude` | **required**, ±90 / ±180, ≤ 6 decimals |
| `delivery_notes` | optional, ≤ 500 |
| `is_default` | optional; `true` makes this the default |

The first address always becomes the default. A 21st address → 422.
**201** `data.address`.

## GET /api/v1/customer/addresses/{address}

Own address only; another customer's id → **404** (never 403: existence is
not revealed).

## PATCH /api/v1/customer/addresses/{address}

Partial update of the fields above; `latitude` and `longitude` must be sent
together; `is_default` → 422 (use the default endpoint).

## DELETE /api/v1/customer/addresses/{address}

Deletes the address. Orders keep their own snapshot of any address they
used. If it was the default, the **oldest remaining** address becomes the
default: **200** `data.default_address_id` (or `null`).

## POST /api/v1/customer/addresses/{address}/default

Makes this address the default; the previous default is cleared in the same
transaction. At most one default is guaranteed by a unique index.

## GET /api/v1/customer/district-waitlist

`data.district_ids`: the closed districts the customer asked about
([SERVICE_AREAS.md](../../architecture/SERVICE_AREAS.md) §5).

## POST /api/v1/customer/district-waitlist/{district}

"Tell me when it opens". Idempotent. **201** `data.district_ids`. When the
district opens the customer gets one `district.opened` notification and
leaves the list. Already open → 422 `district_already_open`.

## DELETE /api/v1/customer/district-waitlist/{district}

Leaves the list; idempotent. **200** `data.district_ids`.

## GET /api/v1/customer/orders

Read-only order history across all factories the customer ordered from,
newest first, paginated. Each item: `order_number`, `factory`
(`id`, `display_name`), `status`, pickup/delivery flags, `estimated_total`,
`final_total`, `paid_amount`, `remaining_amount` (whole UZS),
`customer_note`, timestamps. Never the factory's internal note or its
internal customer record. Orders of a walk-in record are **not** included
unless that record was linked to the account on verified evidence. Each
order also carries `credit_amount` (money owed back after a final amount below
the prepayment), `payment_state` (`unpaid`, `partially_paid`, `paid`,
`overpaid` — derived by the server; `null` for a cancelled or rejected order
nothing was paid on, which owes nothing — FINAL_SYSTEM_CHECK.md C7) and
`awaiting_final_confirmation` (Phase 8). `?state=open` lists orders in
progress, `?state=closed` completed / cancelled / rejected ones. The calculation of one order (estimate vs final):
`GET /customer/orders/{order}/calculation` — see [pricing.md](pricing.md).
Placing, viewing, cancelling an order and confirming its final price:
[orders.md](orders.md) (Phase 7).

## GET /api/v1/customer/notifications

Activity feed of the customer's own orders, newest first, paginated
(Phase 8; `docs/architecture/CUSTOMER_MOBILE_APP.md` §15). Derived from the
append-only status history — nothing is stored per notification.

```json
{ "success": true, "message": "OK", "data": { "items": [
  { "id": 91, "event": "final_priced", "status": "measuring", "previous_status": "measuring",
    "reason": null, "final_total": 130040,
    "order": { "id": 3, "order_number": "GW-2026-000003", "factory": { "id": 1, "display_name": "Demo Gilam" } },
    "created_at": "2026-09-27T10:00:00+00:00" } ] },
  "meta": { "pagination": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1 } } }
```

`event`: `created`, `status_changed`, `final_priced` (the final price is
ready — confirm or decline), `final_price_confirmed`,
`final_price_declined`. `reason` only for cancelled / rejected orders;
`final_total` only on final-price events. Never actors or internal notes.
Walk-in orders not linked to the account are excluded. Read state is kept
by the app on the device; push notifications and stored read state are
Phase 13.
