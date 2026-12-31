# Super Admin — factories and owners (v1)

All endpoints: Bearer token, **SUPER_ADMIN only** (`role:super_admin`);
every other role gets 403, no token 401. Base URL `/api/v1`. Schemas:
`AdminFactory`, `Staff`, `CreateFactoryRequest` in [../openapi.yaml](../openapi.yaml).
Every change is written to the audit log (`docs/architecture/FACTORY_MANAGEMENT.md` §8).

## GET /api/v1/admin/factories

Paginated (`data.items`, `meta.pagination`). Query: `search` (display name,
legal name, phone, city), `status` (`active` | `suspended`), `per_page`
(1–100, default 20), `page`, `plan_id` (Phase 12: the plan of the factory's latest
subscription term). Each item includes `owner`, `employees_count`,
`rating` (`{ average, count }` of the customers' reviews, or `null`)
and `subscription` (state, read-only, plan, features, dates).

## POST /api/v1/admin/factories

Creates a factory **and its owner account** in one transaction — the only
way a FACTORY_OWNER is created. The owner can log in immediately with the
given phone/email and password.

| Field | Rules |
|---|---|
| `legal_name` | required, 2–255 |
| `display_name` | required, 2–120 |
| `phone` | required, normalized to E.164 |
| `secondary_phone`, `email`, `description`, `address_line`, `city`, `district` | optional |
| `latitude`, `longitude` | optional, both or neither, ≤ 6 decimals |
| `accepts_orders`, `accepts_pickup`, `accepts_delivery` | optional booleans |
| `minimum_order_amount` | optional, integer UZS ≥ 0 |
| `owner.first_name`, `owner.last_name` | required, ≤ 60 |
| `owner.phone` | required, E.164, unique among all users |
| `owner.email` | optional, unique |
| `owner.password` + `owner.password_confirmation` | required, 8–72, letters and numbers |
| `subscription_plan_id` | required (Phase 11, D1): the plan the factory starts on |
| `subscription_payment` | `amount`, `method`, optional `reference`, `paid_at`, `notes` — required for a plan without a trial (else 422 `subscription_payment_required`) |
| `owner_id`, `status`, `factory_id`, `created_by`, `owner.role`, `owner.status`, `owner.permissions`, … | **prohibited** → 422 |

**201** `data.factory` (AdminFactory, with `subscription`: the entitlement
summary). Audit: `factory.created`, `owner.created`, `subscription.assigned`
(+ `subscription_payment.recorded`, `subscription.renewed` with a payment).
Subscription management: [subscriptions.md](subscriptions.md).

## GET /api/v1/admin/factories/{factory}

**200** `data.factory`. 404 if unknown.

## PATCH /api/v1/admin/factories/{factory}

Partial update of profile and settings fields (same rules as above).
`owner_id`, `owner`, `status` → 422. Audit: `factory.profile_updated`,
`factory.settings_updated` with a field diff.

## POST /api/v1/admin/factories/{factory}/suspend

Body `{ "reason": "Unpaid subscription" }` (required, 3–500). The factory
becomes `suspended`: its owner and employees get **403 on every
organization endpoint**, it disappears from the public directory, **nothing
is deleted**. Already suspended → 422. Audit: `factory.suspended` with
`from`, `to`, `reason`.

## POST /api/v1/admin/factories/{factory}/activate

Body `{ "reason": "…" }` (required). Restores access. Already active → 422.
Audit: `factory.activated`.

## GET /api/v1/admin/factory-owners/{owner}

`{owner}` binds **only** users whose role is `factory_owner` — any other user
id (customer, employee, super admin) is 404. **200**
`data.owner` (Staff) and `data.factory` (`id`, `display_name`, `status`).

## PATCH /api/v1/admin/factory-owners/{owner}

`first_name`, `last_name`, `phone` (unique), `email` (unique). `role`,
`status`, `password` and other privileged fields → 422. Audit: `owner.updated`.

## POST /api/v1/admin/factory-owners/{owner}/suspend

Body `{ "reason": "…" }`. Login blocked and **every session revoked**
immediately. Audit: `owner.suspended`.

## POST /api/v1/admin/factory-owners/{owner}/activate

Restores login. Audit: `owner.activated`.

## POST /api/v1/admin/factory-owners/{owner}/reset-password

Body `password` + `password_confirmation`. Sets the password and revokes
every session. The password is never logged. Audit: `owner.password_reset`.
There is no password *display* or email flow (D4: no SMS/email dependency);
the admin hands the new password over out of band.
