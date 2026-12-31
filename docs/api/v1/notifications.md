# Notifications and push devices (v1, Phase 13)

Design and decisions D1–D19:
[`docs/architecture/PHASE_13_NOTIFICATIONS_INTEGRATIONS.md`](../../architecture/PHASE_13_NOTIFICATIONS_INTEGRATIONS.md).
Schemas: `Notification`, `RegisterDeviceRequest`, `Device` in
[../openapi.yaml](../openapi.yaml).

All endpoints: Bearer token of a **customer, factory owner or employee**
(Super Admin → 403, no token → 401). Factory owners and employees also need
an active factory membership — an inactive employee or the staff of a
suspended factory get 403 (`You do not have an active factory membership.`)
on every endpoint here, like on the organization surface; their token and
devices are kept, so reactivation restores access (Phase 14, D3).
Everything is the caller's own: a
notification's recipient is resolved on the server from the event (the
order's customer; the factory owner and its active employees holding
`orders.view`; the owner for subscription notices) — no endpoint accepts a
recipient.

## What is sent

| `type` | Recipient | When |
|---|---|---|
| `order.new` | factory staff | a customer placed an order in the app |
| `order.price_confirmed` / `order.price_declined` | factory staff | the customer confirmed / declined the final price in the app |
| `order.cancelled_by_customer` | factory staff | the customer cancelled |
| `order.accepted`, `order.rejected`, `order.pickup`, `order.received`, `order.washing`, `order.drying`, `order.ready`, `order.delivering`, `order.completed`, `order.cancelled` | the order's customer | the factory moved the order (cancelled: by the factory) |
| `order.final_priced` | the order's customer | measured and priced — confirm or decline |
| `payment.received` | the order's customer | a payment was recorded on the order |
| `district.opened` | customers who asked | a district they waited for opened |
| `subscription.expiring` | factory owner | 7 days and 1 day before the running term ends (not if set to cancel at the period end) |
| `subscription.expired` | factory owner | the term expired (after the grace period) |
| `subscription.payment_recorded` | factory owner | the platform recorded a subscription payment |

Walk-in customers (no app account) receive nothing. Suspended accounts,
inactive employees and the staff of a suspended factory receive nothing.
Staff notifications identify the order only (`order_id`, `order_number`) —
never the customer's name, phone or address. Each event notifies each
recipient once (idempotent), only after the change is committed.

`data` holds the parameters; the apps render the text in their language.
Push texts are rendered on the server in the customer's profile language
(`preferred_locale`) or, for staff, the language the app registered
(`locale`). Kept 12 months.

## GET /api/v1/notifications

Newest first (by `created_at`, then by the time-ordered `id` for events in
the same second). Query: `unread` (boolean), `per_page` (1–100, default 20),
`page`. **200** `data.items` (Notification), `data.unread_count`,
`meta.pagination`.

```json
{
  "id": "9d2f…", "type": "order.final_priced",
  "data": { "order_id": 42, "order_number": "GW-2026-000042", "factory_name": "Toza Gilam",
            "status": "measuring", "final_total": 130040 },
  "read_at": null, "created_at": "2026-10-07T09:15:00+00:00"
}
```

## GET /api/v1/notifications/unread-count

**200** `data.unread_count` — for the app badge.

## POST /api/v1/notifications/{notification}/read

Marks one of the caller's notifications read (idempotent). **200**
`data.notification`, `data.unread_count`. Anyone else's id (or an unknown
one) → 404.

## POST /api/v1/notifications/read-all

**200** `data.marked` (how many were unread), `data.unread_count` = 0.

## POST /api/v1/devices

Registers this installation for push. Body: `token` (FCM registration
token, 20–512 characters `[A-Za-z0-9:_-.]`), `platform` (`android` |
`ios` | `web`), `locale` (`uz` | `ru`); `user_id` is prohibited (422).
**201** new / **200** updated: `data.device` (`id`, `platform`, `locale`,
`last_used_at`) — the token is never returned.

- Bound to the caller **and the current session**: signing out, changing
  the password and a suspension end the session and remove the device.
- A token registered by another account moves to the caller (shared
  phone); one device per session (a rotated token replaces the old one).
- The apps re-register on every start; a device unused for 60 days is
  removed. Rate limit `devices`: 20 per minute.

## DELETE /api/v1/devices

Body `token`. Removes the caller's own registration; any other token is a
silent no-op. **200**. The apps call it before signing out.

## Delivery

Push goes through the queue after the change is committed: driver
`PUSH_DRIVER` = `fcm` (Firebase HTTP v1; `FIREBASE_CREDENTIALS_PATH` is a
service-account file mounted at runtime), `log` or `null`. Transient
provider errors are retried with backoff (5 attempts); a token the provider
reports as unregistered or invalid is deleted.

The Phase 8 / 9 feeds `GET customer/notifications` and `GET
organization/activity` are unchanged.
