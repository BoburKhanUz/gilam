# Carpet Platform — Database Design (Final Domain Model)

Status: **final domain model, Phase 3; extended forward in Phases 4, 5 and 6.**
Identity tables were implemented in Phase 2; everything in §3–§9 is
implemented by Phase 3 migrations; §15 lists the Phase 4 forward
migrations, §16 the Phase 5 and §17 the Phase 6 ones. Items in §14 are deliberately deferred
to the phase that needs them (forward migrations only).

Migration policy: migrations are **append-only**. A committed migration is
never edited or deleted; schema changes are new forward migrations.

---

## 0. Conflicts with earlier documents and how they were resolved

The Phase 0 draft and the Phase 3 requirements disagree in these places.
Resolution rule: the Phase 3 requirements win; nothing was dropped silently.

| # | Earlier draft (Phase 0 / Phase 2 docs) | Final decision | Why |
|---|---|---|---|
| C1 | `customer_profiles` was **factory-scoped** (a factory's record of a person) | Split into two concepts: **`customer_profiles`** (platform customer, 1:1 with a CUSTOMER user) and **`factory_customers`** (a factory's CRM record; may have no user — phone/walk-in customers of manual orders) | Phase 3: "Customer is a platform user"; master spec §22 manual orders need customers without app accounts; factories may only see their own customers |
| C2 | `factory_locations` table | Address + latitude/longitude **on `factories`** | Phase 3: no Company→Branch complexity; the factory is the tenant. Branches later = new table |
| C3 | `employees` + `role_permissions`; Phase 2 plan named it `factory_memberships` with `is_owner` | **Owner = `factories.owner_id`** (unique); **employees = `employees`** table + `employee_permissions` | Phase 3 separates Factory Owner and Employee; owner rights are structural, not a permission (Decision 1) |
| C4 | `carpet_types` table + `services` | **`services` only.** A carpet type ("Wool carpet washing, per m²") is a service of kind `main` | Smallest complete model; a carpet type had exactly a service's attributes (name, description, image, active, price) |
| C5 | `price_histories` **and** `service_prices` | One append-only **`service_prices`** table (history = all rows, current = open row) | Two tables stored the same thing |
| C6 | `order_item_measurements`, `order_additional_services`, `carpet_images` tables | Estimated and final measurement columns **on `order_items`**; add-on services are order items of kind `additional` (optionally linked to the carpet via `parent_item_id`); photos in `media` | Phase 3 item model lists these as item attributes; fewer joins, same traceability |
| C7 | `payment_transactions` ledger beside `payments` | **`payments`** is the ledger (one immutable row per payment/refund, status changes only) | One ledger is enough without a gateway; provider fields are added in Phase 13 |
| C8 | `expense_categories` table | `expenses.category` **enum** (electricity, water, gas, rent, salary, detergent, transport, equipment_repair, advertising, other) | Fixed list per spec; no per-factory categories required |
| C9 | Order statuses `NEW, …, PICKUP_SCHEDULED, PICKED_UP, PRICE_CONFIRMED, DELIVERY` | `PENDING, ACCEPTED, PICKUP, RECEIVED, MEASURING, WASHING, DRYING, READY, DELIVERING, COMPLETED` + terminal `CANCELLED`, `REJECTED` | Phase 3 lifecycle. `REJECTED` kept (master spec: factory accepts/rejects). "Price confirmed" is recorded as `final_priced_at` instead of a status |

---

## 1. Entity list

| Area | Table | Tenant-owned (`factory_id`) |
|---|---|---|
| Identity (Phase 2) | `roles`, `users`, `permissions`, `personal_access_tokens`, `password_reset_tokens` | – |
| Customer | `customer_profiles`, `customer_addresses` | – (owned by the customer) |
| Tenant | `factories`, `factory_working_hours`, `employees`, `employee_permissions` | ✓ (except `employee_permissions`, via employee) |
| CRM | `factory_customers` | ✓ |
| Catalog & pricing | `services`, `service_prices` | ✓ |
| Orders | `orders`, `order_items`, `order_status_histories` | ✓ (histories via order) |
| Money | `payments`, `expenses` | ✓ |
| SaaS | `subscription_plans`, `subscriptions` | plans: platform; subscriptions ✓ |
| Files | `media` | via owning record |

Concept mapping (Phase 3 domain principle):

- **User** — authentication/identity only (`users`).
- **Factory** — the tenant (`factories`).
- **Factory Owner** — a user with `role = factory_owner` referenced by `factories.owner_id`.
- **Employee** — a user with `role = employee` plus an `employees` row in one factory, with explicit `employee_permissions`.
- **Customer** — a user with `role = customer` plus a `customer_profiles` row; a factory sees them only through its own `factory_customers` record.

## 2. Relationship diagram

```
users ─┬─1:1── customer_profiles ──1:N── customer_addresses
       │
       ├─1:1 (owner_id, unique)──────────────┐
       │                                     ▼
       ├─1:N (user_id)── employees ──N:1── factories ──1:N── factory_working_hours
       │                    │                 │
       │     employee_permissions ─N:1─ permissions
       │                                      ├──1:N── services ──1:N── service_prices
       │                                      ├──1:N── factory_customers ──(user_id?)── users
       │                                      ├──1:N── orders ──1:N── order_items ──N:1── services / service_prices
       │                                      │          ├──1:N── order_status_histories
       │                                      │          └──1:N── payments
       │                                      ├──1:N── expenses
       │                                      └──1:N── subscriptions ──N:1── subscription_plans
       │
orders.factory_customer_id ──► factory_customers (same factory, composite FK)
orders.pickup/delivery_address_id ──► customer_addresses (reference only; the order keeps a snapshot)
media (model_type, model_id) ──► factories (logo), order_items (photos), expenses (receipts), customer_profiles (avatar)
```

## 3. Money, measurements and time

- **Money:** `bigint`, whole UZS (decision D2). Never float/decimal. All
  money columns carry `CHECK (… >= 0)` (or `> 0` where zero is meaningless).
- **Lengths:** `numeric(8,2)` metres (centimetre precision).
- **Quantities:** `numeric(12,4)` — area in m² (`length × width`, stored
  exactly: 3.15 × 4.10 = 12.9150), piece count, or 1 for fixed-price items.
- **Coordinates:** `numeric(9,6)` (≈ 0.1 m), with range checks.
- **Timestamps:** Laravel `timestamp(0)` columns, always stored in UTC
  (application timezone UTC).
- **Enumerations:** stored as `varchar` + database `CHECK` (Laravel `enum()`
  on PostgreSQL), mirrored by PHP enums in `app/Enums`.

## 4. Tables

Notation: **PK**, **FK → table (on delete)**, **U** unique, **IX** index,
**CK** check constraint. Every table has `created_at`/`updated_at` unless
stated otherwise.

### 4.1 Customer side

**customer_profiles** — the platform customer (created at registration)
- `id` PK; `user_id` FK → users (restrict), **U**
- `preferred_locale` varchar(5) default `uz` (uz/ru/en; notifications, UI)
- Avatar: `media` collection `avatar`. Name/phone/email stay on `users`.

**customer_addresses** — hard-deletable; orders keep their own snapshot
- `id` PK; `customer_profile_id` FK → customer_profiles (**cascade**) IX
- `title` varchar(60), `address_line` varchar(255)
- `apartment`, `entrance`, `floor` varchar(20) nullable
- `latitude`, `longitude` numeric(9,6) **not null** (pinned on the map), CK ranges
- `delivery_notes` varchar(500) nullable; `is_default` bool
- **U** partial: one default per customer (`WHERE is_default`)

### 4.2 Tenant

**factories** — soft-deleted
- `id` PK; `owner_id` FK → users (restrict), **U** (one factory per owner in the initial architecture)
- `legal_name` varchar(255), `display_name` varchar(120)
- `phone` varchar(16) E.164; `email` nullable; `description` text nullable
- `address_line` varchar(255) nullable; `latitude`/`longitude` numeric(9,6) nullable — CK both set or both null, ranges
- `status` enum `active|suspended` IX
- `accepts_pickup`, `accepts_delivery` bool; `minimum_order_amount` bigint ≥ 0 (applied by the pricing engine, Phase 6)
- `created_by`, `deleted_by` FK → users (restrict) nullable; `deleted_at`
- **IX** partial `(latitude, longitude)` for active, non-deleted, located factories (nearby search, §10)
- Logo: `media` collection `logo`. Subscription: `subscriptions` (§4.7).

**factory_working_hours**
- `id`; `factory_id` FK → factories (**cascade**)
- `day_of_week` smallint 1–7 (ISO, Monday = 1) CK; `opens_at`, `closes_at` time nullable; `is_closed` bool
- **U** `(factory_id, day_of_week)`; CK `is_closed OR opens_at < closes_at`

**employees** — soft-deleted
- `id`; `factory_id` FK → factories (restrict); `user_id` FK → users (restrict)
- `position` varchar(100) nullable; `hired_on` date nullable
- `status` enum `active|inactive`
- `created_by` FK → users (restrict) **not null** (the owner who created them); `updated_by`, `deleted_by` nullable
- **U** partial `(user_id) WHERE deleted_at IS NULL` — one factory per employee; history kept in soft-deleted rows
- **U** `(factory_id, id)`; **IX** `(factory_id, status)`

**employee_permissions** — explicit grants (Decision 2: none by default)
- **PK** `(employee_id, permission_id)`; `employee_id` FK → employees (**cascade**); `permission_id` FK → permissions (restrict)
- `granted_by` FK → users (restrict); `created_at` only
- Owner-only permissions (`employees.create/update/delete`) are never effective for an employee (Decision 1) — enforced in code, and the grant API (`PUT organization/employees/{id}/permissions`, Phase 4) rejects them with 422.

### 4.3 CRM

**factory_customers** — a factory's record of a customer; soft-deleted
- `id`; `factory_id` FK → factories (restrict); `user_id` FK → users (restrict) **nullable** (null = phone/walk-in customer)
- `name` varchar(120); `phone` varchar(16) E.164; `notes` text nullable (factory-internal)
- `created_by`, `deleted_by` nullable
- **U** `(factory_id, id)` (composite-FK target)
- **U** partial `(factory_id, phone) WHERE user_id IS NULL AND deleted_at IS NULL` — walk-in records only (narrowed in Phase 4, §15)
- **U** partial `(factory_id, user_id) WHERE user_id IS NOT NULL AND deleted_at IS NULL`
- **IX** `user_id` ("my orders" for app customers)

### 4.4 Catalog & pricing

**services** — soft-deleted (orders keep referencing discontinued services)
- `id`; `factory_id` FK → factories (restrict)
- `name` varchar(120); `description` text nullable
- `kind` enum `main|additional|delivery`: `main` = the cleaning itself (carpet, rug, blanket, mattress, sofa…); `additional` = add-on (disinfection, stain removal, drying, special cleaning); `delivery` = pickup/delivery logistics
- `pricing_unit` enum `sqm|piece|fixed`
- `is_active` bool; `sort_order` int
- `created_by`, `updated_by`, `deleted_by` nullable
- **U** `(factory_id, id)`; **U** partial `(factory_id, lower(name)) WHERE deleted_at IS NULL`; **IX** `(factory_id, is_active)`

**service_prices** — append-only price history; never deleted
- `id`; `factory_id`; `service_id` — composite FK `(factory_id, service_id)` → services `(factory_id, id)` (restrict)
- `amount` bigint ≥ 0 (UZS per m² / per piece / per order, by the service's unit)
- `effective_from` timestamp; `effective_to` timestamp nullable — CK `effective_to >= effective_from` (two changes in the same second leave a zero-length, still recorded period; history is ordered by id)
- `created_by` nullable; `created_at` only
- **U** partial `(service_id) WHERE effective_to IS NULL` — exactly one current price
- **U** `(service_id, id)` (composite-FK target); **IX** `(service_id, effective_from)`
- A price change closes the current row and inserts a new one in one transaction.

### 4.5 Orders

**orders** — never deleted (cancellation is a status); no soft delete
- `id`; `factory_id` FK → factories (restrict)
- `order_number` varchar(32) **U** — customer-facing, see §7
- `factory_customer_id` — composite FK `(factory_id, factory_customer_id)` → factory_customers `(factory_id, id)` (restrict)
- `source` enum `app|manual`; `status` enum (§8)
- `pickup_required`, `delivery_required` bool
- `pickup_address`, `delivery_address` jsonb nullable — **snapshot** (title, address_line, apartment, entrance, floor, latitude, longitude, notes, contact_phone) taken when the order is placed
- `pickup_address_id`, `delivery_address_id` FK → customer_addresses (**set null**) — reference only
- `customer_note`, `internal_note` text nullable
- Estimated: `estimated_subtotal`, `estimated_additional_total`, `estimated_delivery_total`, `estimated_discount`, `estimated_total` bigint not null default 0
- Final: `final_subtotal`, `final_additional_total`, `final_delivery_total`, `final_discount`, `final_total` bigint nullable (set together)
- Discount input: `discount_type` enum `fixed|percent` nullable; `discount_value` bigint nullable (UZS, or basis points: 1000 = 10.00 %)
- `paid_amount` bigint ≥ 0 default 0 (Σ completed payments − Σ completed refunds)
- `remaining_amount` bigint **generated**, never negative: what the customer still owes = `max(payable − paid_amount, 0)`, payable = `coalesce(final_total, estimated_total)` (0 for cancelled / rejected orders)
- `credit_amount` bigint **generated**, never negative: money owed back to the customer = `max(paid_amount − payable, 0)` (all of `paid_amount` for cancelled / rejected orders); settled by refunds (Phase 10). `remaining_amount` and `credit_amount` are separate concepts and at most one of them is non-zero
- `final_priced_at`, `final_priced_by` (FK users, nullable); `completed_at`, `cancelled_at`, `cancellation_reason`
- `created_by` FK → users nullable (customer for app orders, staff for manual)
- **CK** every amount ≥ 0; `estimated_total = subtotal + additional + delivery − discount`; same for final when set; all-or-none final columns; discount ≤ subtotal + additional; discount type/value together; percent ≤ 10000
- **U** `(factory_id, id)`; **IX** `(factory_id, status)`, `(factory_id, created_at)`, `(factory_id, completed_at)`, `factory_customer_id`

**order_items**
- `id`; `order_id`; `factory_id` — composite FK `(factory_id, order_id)` → orders (restrict)
- `service_id` — composite FK `(factory_id, service_id)` → services (restrict): an item can only use a service of the order's own factory
- `service_price_id` — composite FK `(service_id, service_price_id)` → service_prices `(service_id, id)` (restrict): the snapshot price must belong to that service
- `parent_item_id` FK → order_items (**cascade**) nullable — an add-on/delivery line attached to a carpet
- Snapshots: `service_name` varchar(120), `kind`, `pricing_unit`, `unit_price` bigint ≥ 0
- Estimate: `estimated_length`, `estimated_width` numeric(8,2) nullable; `estimated_quantity` numeric(12,4) > 0; `estimated_amount` bigint
- Final: `final_length`, `final_width`, `final_quantity`, `final_amount` nullable; `measured_by` FK users nullable; `measured_at`
- `notes` varchar(1000); `sort_order` smallint
- **CK** length/width set together; if set, `quantity = length × width` (exact); `amount = round(quantity × unit_price)`; `fixed` ⇒ quantity 1; `piece` ⇒ whole quantity; final quantity/amount together; a final `sqm` measurement must have dimensions
- **IX** `order_id`, `(factory_id, service_id)`
- Hard-deletable only while the order is not finally priced (domain rule, Phase 7)

**order_status_histories** — append-only
- `id`; `order_id` FK → orders (restrict); `from_status` nullable (creation), `to_status`
- `changed_by` FK → users nullable (null = system); `note` varchar(500) nullable; `created_at` only
- **IX** `(order_id, id)`

### 4.6 Money

**payments** — the ledger; never deleted, corrections are new rows
- `id`; `factory_id`; `order_id` — composite FK `(factory_id, order_id)` → orders (restrict)
- `type` enum `payment|refund`; `method` enum `cash|card|bank_transfer|online`
- `status` enum `pending|completed|failed|cancelled`; CK completed ⇒ `paid_at` set
- `amount` bigint > 0; `reference` varchar(100) nullable (receipt / gateway transaction id); `paid_at` nullable
- `notes` varchar(500) nullable; `created_by` FK users nullable
- **IX** `order_id`, `(factory_id, paid_at)`, `(factory_id, status)`

**expenses** — soft-deleted (a mistaken entry disappears from reports but stays traceable)
- `id`; `factory_id` FK → factories (restrict)
- `category` enum (C8); `amount` bigint > 0; `spent_on` date; `description` varchar(500) nullable
- `created_by` FK users **not null**; `updated_by`, `deleted_by` nullable
- **IX** `(factory_id, spent_on)`, `(factory_id, category)`; receipts: `media` collection `receipt`

### 4.7 SaaS subscription

**subscription_plans** — configured by the Super Admin; never deleted (deactivate)
- `id`; `code` varchar(32) **U**; `name`; `description` nullable
- `price` bigint ≥ 0 per `billing_interval` enum `month|year`; `trial_days` smallint ≥ 0
- `limits` jsonb — the plan's feature values (Phase 11, `App\Enums\PlanFeature`): `analytics`, `exports`, `advanced_reports` (bool; absent = false), `max_employees` (int ≥ 0 or null = unlimited). Written through the Super Admin API, which stores every catalogue key and refuses unknown ones
- `is_active` bool; `sort_order` int

**subscriptions** — one row per subscription term history; never deleted
- `id`; `factory_id` FK → factories (restrict); `subscription_plan_id` FK → subscription_plans (restrict)
- `status` enum `trialing|active|past_due|cancelled|expired`
- `price`, `billing_interval` — **snapshot** of the plan at subscription time
- `trial_ends_at`, `current_period_starts_at`, `current_period_ends_at` (CK ends > starts), `grace_ends_at` nullable
- `cancel_at_period_end` bool; `cancelled_at`, `ended_at` nullable; `created_by` nullable
- **U** partial `(factory_id) WHERE status IN ('trialing','active','past_due')` — at most one live subscription per factory
- **IX** `(status, current_period_ends_at)` (expiry job)
- **U** `(factory_id, id)` (Phase 11) — target of the ledger's composite foreign key
- Relationship: the **factory** subscribes; the owner is the paying platform customer. Customers placing orders never pay the platform.
- Access is computed from the latest term's dates (`SUBSCRIPTION_SAAS.md` §7); `status` is persisted by the hourly `subscriptions:sync`.

**subscription_payments** (Phase 11) — the manual subscription ledger; append-only (no update / delete API)
- `id`; `factory_id` FK → factories (restrict); `subscription_id` with composite FK `(factory_id, subscription_id)` → `subscriptions(factory_id, id)` (a payment can never name another factory's term)
- `amount` bigint (whole soʻm), `method` enum `cash|card|bank_transfer|online`, `reference` varchar(100) nullable, `notes` varchar(500) nullable
- `paid_at`; `period_starts_at`, `period_ends_at` — the term the payment bought; **CK** `amount > 0 AND period_ends_at > period_starts_at`
- `recorded_by` FK → users (restrict) — the Super Admin; `created_at` (no `updated_at`)
- `subscription_plan_id` FK → subscription_plans (restrict), **nullable** (Phase 12, D4) — the plan in force on the term when the payment was recorded; `NULL` = plan not recorded (every payment written before Phase 12). Never backfilled.
- **IX** `(factory_id, paid_at)`, `(paid_at)` (platform payments received, Phase 12), `(subscription_id)`, `(subscription_plan_id, paid_at)` (Phase 12)

### 4.8 Files

**media** — metadata only; bytes live in S3-compatible storage (D5)
- `id`; `model_type`, `model_id` (polymorphic owner); `collection` varchar(32)
- `disk`, `path` (U), `original_name`, `mime_type`, `size_bytes` bigint > 0
- `uploaded_by` FK users nullable; **IX** `(model_type, model_id, collection)`
- Access is always authorized through the owning record; objects are private (signed URLs).

## 5. Delete behaviour summary

| Rule | Tables |
|---|---|
| **Never deleted** (no delete API; FKs restrict) | users (suspended instead), orders (cancelled instead), order_status_histories, payments (cancel/refund rows instead), service_prices (closed instead), subscriptions, subscription_plans (deactivated), customer_profiles |
| **Soft delete** (history must survive; hidden from normal queries) | factories, employees, factory_customers, services, expenses |
| **Hard delete** (no historical value on its own) | customer_addresses (orders keep a snapshot; FK set null), factory_working_hours, employee_permissions (revocation), order_items (only before final pricing), media |
| **Cascade** | factory_working_hours ← factories; employee_permissions ← employees; customer_addresses ← customer_profiles; add-on order_items ← parent item |

Soft-delete decisions: a soft-deleted **factory** or **employee** loses its
tenant membership immediately (the resolver ignores trashed rows); a
soft-deleted **service** can't be used for new items but existing items keep
their snapshot and can still load it (`withTrashed`); a soft-deleted
**factory customer** no longer appears in the factory's list, while its
orders keep pointing at it. Hard-deleting a factory, service or customer
record that has orders is rejected by the database.

## 6. Price snapshot strategy

1. A service's price history is `service_prices`; the current price is the
   single open row.
2. When an item is added to an order, the item stores **`unit_price`,
   `service_price_id`, `service_name`, `kind`, `pricing_unit`** from the
   service and its current price at that moment.
3. Both the estimate and the final calculation use that snapshot. A price
   change afterwards never alters the order (tested: 12,000 → 15,000 UZS/m²).
4. Items added later (e.g. the factory adds a second carpet during
   measurement) snapshot the price current when they are added.
5. Reports on past periods sum stored item/order amounts; they never look up
   current prices.

## 7. Order number

`{PREFIX}-{YYYY}-{NNNNNN}`, e.g. `GW-2026-000001`: prefix from
`ORDER_NUMBER_PREFIX` (default `GW`), the year of creation, and a value from
the PostgreSQL sequence `order_number_seq` (zero-padded to 6, grows beyond if
needed). Globally unique (U index), assigned once on insert, never changed.
The database id is never shown to customers. Sequence gaps (rolled-back
transactions) are acceptable.

## 8. Order calculation strategy

Implemented in `App\Domain\Orders\OrderCalculator` (integer arithmetic only) and
guarded by the CHECK constraints in §4.5.

```
item.quantity  = length × width   (sqm, exact numeric)
               | count            (piece)
               | 1                (fixed)
item.amount    = round_half_up(quantity × unit_price)       → whole UZS

subtotal         = Σ amount of `main` items
additional_total = Σ amount of `additional` items
delivery_total   = Σ amount of `delivery` items
discount         = fixed:   min(value, subtotal + additional_total)
                   percent: round_half_up((subtotal + additional_total) × bp / 10000)
                   (delivery is not discounted)
total            = subtotal + additional_total + delivery_total − discount
```

Computed twice and stored side by side: **estimated_*** from the customer's
estimates, **final_*** from the factory's measurements (all items must be
measured). The estimate is never overwritten.

Worked example (tested): 3.15 × 4.10 = 12.915 m² × 12,000 = **154,980**;
+ disinfection 20,000 (additional) + delivery 15,000 − 0 = **189,980**.

Payments: `paid_amount = Σ completed payments − Σ completed refunds`,
maintained in the same transaction that records a payment (row-locked);
`remaining_amount` is a generated column. A payment larger than the
remaining amount is rejected. Since Phase 6 the minimum order is applied
(`minimum_adjustment`, see §17), `remaining_amount` is never negative and
`credit_amount` holds money owed back. The canonical composition is
`App\Domain\Pricing\PricingEngine` (docs/architecture/PRICING_ENGINE.md).

## 9. Order lifecycle

Transitions (enforced by `App\Enums\OrderStatus` + `ChangeOrderStatus`, each
one recorded in `order_status_histories`) are specified in
`docs/business/BUSINESS_RULES.md` §10.

## 10. Tenant isolation strategy

1. Every tenant-owned table has `factory_id` (not null, indexed).
2. **Composite foreign keys** make cross-tenant references impossible in the
   database: an order's customer, an item's service and a payment's order
   must belong to the same factory; an item's price must belong to its
   service.
3. **`BelongsToFactory`** model trait: a global scope filters every query by
   `TenantContext::factoryId()` when a tenant context is active; on create it
   fills `factory_id` from the context and rejects a different one; changing
   `factory_id` later is rejected.
4. Tenant context comes only from the server-side membership resolver
   (`EloquentFactoryMembershipResolver`: owner → `factories.owner_id`;
   employee → active `employees` row) — never from client input.
5. Customer-owned data (profile, addresses, own orders) is authorized by
   ownership in policies (`CustomerAddressPolicy`, `OrderPolicy`);
   factories see a customer only through their own `factory_customers` rows
   and order snapshots, never the customer's address book.
6. Super Admin requests have no tenant context and are authorized by role.

Nearby-factory search (Phase 8) uses a bounding box on the
`(latitude, longitude)` index plus a Haversine distance in SQL; PostGIS can
replace it later without schema changes to the business tables.

## 11. Indexing summary

Tenant lists: `(factory_id, status)` / `(factory_id, created_at)` /
`(factory_id, spent_on)` / `(factory_id, paid_at)`; customer lookups:
`factory_customers.user_id`, `customer_addresses.customer_profile_id`;
uniqueness: order_number, one open price per service, one live subscription
per factory, one default address, one active employment per user; geo:
partial `(latitude, longitude)` on factories. No speculative indexes.

## 12. Identity & access (implemented in Phase 2)

See `docs/architecture/AUTHENTICATION.md`. `roles(key PK, label)`,
`users` (identity only: name, phone, email, password, role FK, status,
verification timestamps, last_login_at), `permissions(id, key U, group,
label, owner_only)`, `personal_access_tokens`, `password_reset_tokens`.

## 13. Subscription relationship

`factories 1 ── N subscriptions N ── 1 subscription_plans`. The current
subscription is the live one (trialing/active/past_due; at most one). Price
and interval are snapshotted so plan edits never rewrite existing terms.
Expiry never deletes factory data (master spec §44).

## 14. Deliberately deferred (forward migrations in the owning phase)

| Table/columns | Phase | Reason for deferring |
|---|---|---|
| `promotions`, `promotion_usages`, `orders.promotion_id` | promotions phase | no promotion logic yet |
| ~~`reviews`~~ | after Phase 16 | **added** (§14e) |
| ~~`notifications`~~ | 13 | **added in Phase 13** (§14d) |
| gateway fields on `payments` / `subscription_payments`, `payment_transactions` | when a provider is approved | no gateway yet (D3, Phase 13 D10: contract + manual driver only, no schema) |

## 14a. Phase 10 (finance & analytics) — no migration

Phase 10 reuses the existing schema unchanged (28 migrations, none added):
refunds are `payments` rows with `type = refund`; expenses and their
receipts use `expenses` and the polymorphic `media` table (collection
`receipt`); new audit actions are values of the `audit_logs.action` string.
Every period query runs on an existing `(factory_id, <date>)` index; see
`docs/architecture/FINANCE_ANALYTICS.md` §5, §13.

## 14b. Phase 11 (subscription / SaaS) — one forward migration

`2026_10_05_000001_create_subscription_payments_table`: the ledger above
plus the unique `subscriptions(factory_id, id)` its composite foreign key
needs. Applied forward to the development database (no reset, no data
change); `down()` and re-migrate verified on the test database. Feature
values stay in `subscription_plans.limits` — a `subscription_plan_features`
table (master spec §5) was not added: the four features are a fixed
catalogue in code, one jsonb object per plan models them completely, and a
second table would need its own validation and joins for no requirement
(`SUBSCRIPTION_SAAS.md` §5, X3). 29 migrations in total.

## 14c. Phase 12 (Super Admin web) — one forward migration

`2026_10_06_000001_add_plan_snapshot_to_subscription_payments_table`
(decision D4): nullable `subscription_payments.subscription_plan_id` and the
index `(subscription_plan_id, paid_at)`. New payments copy the plan of the
term at payment time, so a later plan change never re-attributes them.
Existing rows stay `NULL` and are reported as "plan not recorded"
(`plan: null`, `plan_recorded: false`, a separate `by_plan` bucket) — a
backfill from the term's *current* plan could be wrong and is deliberately
not done. Applied forward to the development database; `down()` and
re-migrate verified on the test database. 30 migrations in total.

## 14d. Phase 13 (notifications) — one forward migration

`2026_10_07_000001_create_notifications_and_device_tokens_tables`
(`PHASE_13_NOTIFICATIONS_INTEGRATIONS.md` §18):

| Table | Columns | Constraints / indexes |
|---|---|---|
| `notifications` | `id` uuid PK, `type` varchar(64) (a `NotificationType` value), `notifiable_type` + `notifiable_id` (the recipient user, morph alias `user`), `factory_id` nullable FK → factories (restrict), `source_key` varchar(100) (the event, e.g. `order_status_history:42`, `subscription:7:<end>:expiring:1`), `data` jsonb (parameters only — no texts), `read_at`, timestamps | **unique (notifiable_type, notifiable_id, source_key)** — idempotency: one row per recipient and event, however often a job or the reminder command runs; index (notifiable, created_at) for the list; partial index `notifications_unread_index` (notifiable) `WHERE read_at IS NULL` for the badge; indexes on `created_at` (retention) and `factory_id` |
| `device_tokens` | `id`, `user_id` FK → users (cascade), `personal_access_token_id` nullable FK → personal_access_tokens (**cascade**), `token` varchar(512) **unique**, `platform` (`android` / `ios` / `web`, CHECK), `locale` (`uz` / `ru`, CHECK), `last_used_at`, timestamps | the session FK removes a device when its Sanctum session ends (logout, password change, suspension); a token belongs to one user at a time |

Rows are written only by the server (recipients are resolved from the
order / factory, never taken from a request). Retention: notifications
older than 12 months and devices unused for 60 days are deleted daily
(`notifications:prune`). Applied forward to the development database (no
reset); `down()` and re-migrate verified on the test database. 31
migrations in total.

## 14e. Customer reviews — one forward migration

`2026_12_31_000001_create_reviews_table`: `factory_id`, `order_id` (unique:
one review per order; composite foreign key to the order of the same
factory), `rating` (CHECK 1–5), `created_at`. The customer is the order's
and is not stored again. Never updated or deleted (`App\Models\Review`). A
factory's average and count are computed when read, from the
`(factory_id, rating)` index; nothing is denormalized.

## 14f. Service areas — one forward migration

`2026_12_31_000002_create_service_area_tables`
(`docs/architecture/SERVICE_AREAS.md`):

- `regions` (14) and `districts` (206: 175 districts, 31 cities) with Uzbek
  and Russian names, inserted by the migration from
  `database/data/service_areas.php`, all closed. `code` is permanent: **U**
  for a region, **U** (`region_id`, `code`) for a district.
  `required_factories` **CK** 1–100.
- `factory_districts` **PK** (`factory_id`, `district_id`): what a company
  serves.
- `district_waitlist` **PK** (`district_id`, `user_id`): customers to tell;
  a row goes once they are told.
- `customer_addresses.district_id` **FK → districts (restrict)**, null for
  addresses that name none.

## 15. Phase 4 forward migrations

All additive; applied to the existing development database without data
changes (row counts and user rows verified identical before/after);
rollback and re-migrate verified on the test database.

| Migration | Change | Why |
|---|---|---|
| `2026_09_29_000001_add_name_parts_to_users_table` | `users.first_name`, `users.last_name` varchar(60) nullable | Staff first/last name (FACTORY_MANAGEMENT F7). `name` stays the display name; for staff it is maintained as "first last". Customers keep using `name`. |
| `2026_09_29_000002_add_profile_fields_to_factories_table` | `factories.secondary_phone` varchar(16), `city`, `district` varchar(80), `accepts_orders` bool default true | Profile fields and order-acceptance pause (F9) |
| `2026_09_29_000003_create_audit_logs_table` | new table (below) | Audit logging now required (F2) |
| `2026_09_29_000004_scope_factory_customer_phone_uniqueness` | `factory_customers_phone_unique` becomes `(factory_id, phone) WHERE user_id IS NULL AND deleted_at IS NULL` | A factory's walk-in records stay unique by phone, while an app customer's linked record may share a phone with an unverified walk-in record (no silent merge — see below) |

**audit_logs** — append-only (updates and deletes refused by the model; no
`updated_at`)
- `id`; `factory_id` FK → factories (restrict) nullable (platform-level entries); `actor_id` FK → users (restrict) nullable (system)
- `action` varchar(64) (`App\Domain\Audit\AuditAction`, e.g. `employee.permissions_changed`)
- `subject_type` varchar(32) (morph alias, e.g. `employee`), `subject_id` bigint nullable
- `metadata` jsonb default `{}` — e.g. `{"changes": {"field": [old, new]}}`, `reason`, `granted`/`revoked`; keys matching `password|token|secret` are stripped before storage
- `ip_address` varchar(45), `request_id` varchar(64) nullable; `created_at`
- **IX** `(factory_id, id)` (tenant timeline), `(subject_type, subject_id)`, `(actor_id, id)`
- Tenant-scoped (`BelongsToFactory`): the organization audit endpoint only ever reads the caller's factory.

**Linking a platform customer to a factory record**
(`ManageFactoryCustomer::forPlatformCustomer`, used by app orders in
Phase 7): reuse the record already linked to the user; otherwise, **only if
the user's phone is verified**, claim the factory's unlinked walk-in record
with the same phone; otherwise create a new linked record. Factories can
never link records themselves (F4).

## 16. Phase 5 forward migrations

Applied to the development database with row counts and user rows
unchanged; rollback and re-migrate verified on the test database.
Design: `docs/architecture/CUSTOMER_MANAGEMENT.md`.

| Migration | Change |
|---|---|
| `2026_09_30_000001_add_crm_fields_to_factory_customers_table` | `factory_customers.email`, `address_line`, `latitude`/`longitude` numeric(9,6) (both or neither, ranges), `source` (`manual`\|`app`, backfilled `app` for linked rows), `status` (`active`\|`blocked`, default active), `blocked_at`, `blocked_reason`; CHECK `(status = 'blocked') = (blocked_at IS NOT NULL)`; IX `(factory_id, status)` |
| `2026_09_30_000002_add_customer_search_index` | `pg_trgm` extension (trusted, ships with PostgreSQL) + GIN trigram index `factory_customers_search_trgm` on name, phone, e-mail — substring search without a table scan |
| `2026_09_30_000003_tighten_factories_coordinates_check` | **Defect fix (Phase 3):** the old CHECK `(lat IS NULL AND lng IS NULL) OR (lat BETWEEN … AND lng BETWEEN …)` evaluates to NULL — i.e. passes — when exactly one coordinate is NULL. Replaced by `(latitude IS NULL) = (longitude IS NULL) AND (…ranges…)`. Rows with half a location would be cleared (none existed) |

No customer financial columns were added: totals, balances and statistics
are always derived from `orders` (and `payments` through
`orders.paid_amount`). `customer_profiles` and `customer_addresses`
(Phase 3) were reused unchanged; `customer_addresses.is_default` is no
longer mass-assignable (only `CustomerAddressBook` sets it). The avatar is a
`media` row (collection `avatar`, morph alias `customer_profile`); address
audit entries use the morph alias `customer_address`.

## 17. Phase 6 forward migrations

No new tables: the engine reuses `service_prices`, `order_items`
snapshots and `orders` totals. Applied to the development database with row
counts unchanged; rollback and re-migrate verified on the test database.

| Migration | Change |
|---|---|
| `2026_10_01_000001_add_minimum_order_to_orders_table` | `orders.minimum_order_amount` (snapshot, default 0), `estimated_minimum_adjustment` (default 0), `final_minimum_adjustment` (null until final); total checks now include the adjustment; `orders_final_complete_check` includes it; new `orders_minimum_check`: adjustment ≥ 0 and, when > 0, service charge + adjustment = minimum. Existing orders: snapshot 0, adjustment 0 |
| `2026_10_01_000002_split_remaining_and_credit_on_orders_table` | `remaining_amount` regenerated as `GREATEST(COALESCE(final_total, estimated_total) − paid_amount, 0)`; new generated `credit_amount = GREATEST(paid_amount − COALESCE(final_total, estimated_total), 0)` |
| `2026_10_01_000003_protect_calculation_snapshots` | triggers `order_items_snapshot_immutable` (service/price snapshot and tenancy of an item never change; measurements/amounts frozen once the order is finally priced) and `orders_calculation_immutable` (minimum snapshot never changes; estimate, final, discount frozen once finally priced). Functions are `CREATE OR REPLACE` so `migrate:fresh` stays re-runnable |

`ChangeServicePrice` now locks the service row (`SELECT … FOR UPDATE`)
before closing/opening price periods, so concurrent changes are serialized
(tested with two real connections).

## 18. Phase 7 forward migrations

No new tables. Applied forward to the development database with row
counts, users and order totals unchanged; rollback and re-migrate verified
on the test database. Design: `docs/architecture/ORDER_MANAGEMENT.md`.

| Migration | Change |
|---|---|
| `2026_10_02_000001_extend_order_status_histories_table` | `order_status_histories.factory_id` (backfilled from the order, NOT NULL, composite FK `(factory_id, order_id) → orders(factory_id, id)`), `metadata jsonb` (default `{}`: actor role, event, totals), index `(factory_id, id)`; trigger `order_status_histories_append_only` refuses UPDATE and DELETE |
| `2026_10_02_000002_add_final_confirmation_to_orders_table` | `orders.final_confirmed_at`, `final_confirmed_by → users`; `orders_final_confirmation_check` (both or neither; only once finally priced); `orders_status_consistency_check` (washing … completed need `final_priced_at`; completed needs `completed_at`; cancelled / rejected need `cancelled_at`) |
| `2026_10_02_000003_cancelled_orders_owe_nothing` | generated `remaining_amount` = 0 and `credit_amount` = `paid_amount` for cancelled / rejected orders, otherwise unchanged (Phase 6 formulas) |
| `2026_10_02_000004_add_order_search_index` | GIN trigram index `orders_order_number_trgm` for order-number search |

