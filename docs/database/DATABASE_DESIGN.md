# Carpet Platform — Database Design

Status: §1 (identity & access) is implemented as of Phase 2; everything else
is the Phase 0 proposal for Phase 3+. Migration policy from Phase 2 onward:
migrations are append-only — never edit one that has been committed.

Target: PostgreSQL. This is the proposed normalized schema for Phase 3
implementation — subject to refinement as each phase is implemented, but the
relationships and tenant-scoping rules below are load-bearing and should not
change casually once migrations exist (per the prompt's migration-safety
rules, §79.11).

Conventions: every table has `id` (bigint PK), `created_at`, `updated_at`
(and `deleted_at` where soft deletes are appropriate). Every tenant-scoped
table has an indexed `factory_id`. Money columns are `bigint` (whole UZS, no
floats — see D2 in `MASTER_ARCHITECTURE.md`). Area/measurement columns are
`numeric(10,3)`.

## 1. Identity & Access — IMPLEMENTED (Phase 2)

Rationale and rules: `docs/architecture/AUTHENTICATION.md`.

**roles** (catalog; rows ship with the migration, labels synced by `RoleSeeder`)
`key varchar(32) PK (super_admin|factory_owner|employee|customer), label, timestamps`

**users** — identity only, no factory/profile data
`id, name, phone varchar(16) nullable unique (E.164), email nullable unique
(lower-cased), password (bcrypt), role varchar(32) indexed FK → roles.key
(on update cascade, on delete restrict), status varchar(16) indexed
(active|suspended), email_verified_at, phone_verified_at, last_login_at,
remember_token, timestamps`

**permissions** (catalog synced from `App\Enums\Permission` by `PermissionSeeder`)
`id, key varchar(64) unique ("orders.view"), group varchar(32) indexed,
label, owner_only bool, timestamps`

**personal_access_tokens** (Laravel Sanctum)
`id, tokenable (morph → users), name (device), token (sha256, unique),
abilities, last_used_at, expires_at, timestamps`

**password_reset_tokens** (Laravel; used when password reset ships)
`email PK, token, created_at`

Removed from the Phase 0 proposal: `role_permissions` — owners implicitly
hold every permission and super admins are platform-wide, so role default
sets would be dead data. A per-role default template can be added in Phase 5
if the owner-facing employee editor needs one.

### Planned (Phase 3 / 5)

**factory_memberships** (replaces the proposed `employees` table as the
user ↔ factory link; employee profile fields such as position live here or
in an `employee_profiles` table decided in Phase 3)
`id, user_id FK users, factory_id FK factories indexed, is_owner bool,
status (active|inactive), created_by FK users, timestamps`

**membership_permissions** (Phase 5; per-employee grants)
`membership_id FK, permission_id FK permissions, PK(membership_id, permission_id)`

## 2. Factories (Tenants)

**factories**
`id, owner_id (FK users, unique — one owner per factory in MVP), name, slug,
logo_media_id, phone, email, description, status
(active|suspended|pending), subscription_id (FK subscriptions, nullable),
created_at, updated_at`

**factory_settings**
`id, factory_id (FK, unique), pickup_enabled, delivery_enabled,
payment_methods (json), currency (default 'UZS'), timestamps`

**factory_working_hours**
`id, factory_id (FK, indexed), day_of_week (0-6), opens_at, closes_at,
is_closed`

**factory_locations**
`id, factory_id (FK, unique), address, latitude, longitude, geo index
(PostGIS or lat/lng range index depending on infra decision in Phase 1)`

## 3. Customers

**customer_profiles**
`id, user_id (FK users, nullable — null for phone-only manual-order
customers who never registered), factory_id (FK factories, indexed —
a customer_profile is factory-scoped: the same person calling two different
factories gets two profiles, linked by phone, so Factory A never sees
Factory B's notes/history on that person), name, phone (indexed), notes,
timestamps`
- Design decision: customer identity in the platform (`users` table, for app
  users) is global, but the factory-facing "customer record" (spending
  history, notes, outstanding balance) is per-factory, matching the business
  rule that a factory only ever sees its own customers.

**customer_addresses**
`id, customer_profile_id (FK, indexed), label, address_line, latitude,
longitude, is_default, timestamps`

## 4. Catalog

**carpet_types**
`id, factory_id (FK, indexed), name, description, image_media_id,
is_active, timestamps`

**carpet_images** (per order item, not catalog — see §5)

**services**
`id, factory_id (FK, indexed), name, pricing_unit (enum:
per_sqm|fixed|per_item|conditional), is_active, timestamps`

**service_prices**
`id, service_id (FK, indexed), carpet_type_id (FK, nullable — some services
apply regardless of carpet type), amount, effective_from, effective_to
(nullable), timestamps`

**price_histories**
`id, factory_id (FK, indexed), carpet_type_id (FK, nullable), service_id (FK,
nullable), amount, effective_from, effective_to (nullable), created_by,
timestamps`
- `service_prices`/`price_histories` are the append-only source that
  `order_items` snapshot from at pricing time (never mutate a historical row;
  a price change inserts a new row with a new `effective_from`).

## 5. Orders

**orders**
`id, factory_id (FK, indexed), customer_profile_id (FK, indexed), source
(app|manual), status (enum, see BUSINESS_RULES.md §10), pickup_required,
delivery_required, pickup_address_id (FK customer_addresses, nullable),
delivery_address_id (FK customer_addresses, nullable), delivery_fee,
discount_amount, discount_type (nullable), estimated_total, final_total
(nullable until confirmed), payment_status (enum, see §7), created_by (FK
users — customer or employee), timestamps`

**order_items**
`id, order_id (FK, indexed), carpet_type_id (FK), estimated_length,
estimated_width, estimated_area, actual_length (nullable), actual_width
(nullable), actual_area (nullable), price_per_unit_snapshot,
price_history_id (FK price_histories, nullable), subtotal_estimated,
subtotal_final (nullable), timestamps`

**order_item_measurements** (append-only measurement audit trail, separate
from the "current" values stored on `order_items` for quick reads)
`id, order_item_id (FK, indexed), type (estimated|actual), length, width,
area, measured_by (FK users, nullable), measured_at`

**carpet_images**
`id, order_item_id (FK, indexed), media_id (FK media), uploaded_by,
timestamps`

**order_additional_services**
`id, order_item_id (FK, indexed, nullable — some services are order-level
e.g. delivery handling fee not tied to one item), service_id (FK),
price_snapshot, quantity, subtotal, timestamps`

**order_status_histories**
`id, order_id (FK, indexed), actor_id (FK users), previous_status,
new_status, note (nullable), created_at`
- Append-only; never updated or deleted.

## 6. Payments

**payments** (logical payment record for an order — one order can have many)
`id, order_id (FK, indexed), factory_id (FK, indexed — denormalized for fast
factory-scoped reporting), amount, method, status
(pending|completed|failed|refunded), created_by, timestamps`

**payment_transactions** (immutable ledger; `payments.status` is derived from
these, never edited directly)
`id, payment_id (FK, indexed), type (charge|refund), amount, provider_ref
(nullable), created_at`

## 7. Expenses

**expense_categories**
`id, name (seed: electricity, water, gas, chemicals, salaries, transport,
rent, repair, advertising, equipment, other)`

**expenses**
`id, factory_id (FK, indexed), expense_category_id (FK), amount, date,
description, attachment_media_id (nullable), created_by, timestamps`

## 8. Subscriptions

**subscription_plans**
`id, name, price, duration_days, is_active, timestamps` (configurable by
Super Admin, never hard-coded in application code)

**subscription_plan_features**
`id, subscription_plan_id (FK, indexed), feature_key (e.g.
"employee_limit", "branch_limit", "advanced_reports", "api_access"),
value (json/scalar depending on feature type)`

**subscriptions**
`id, factory_id (FK, unique, indexed), subscription_plan_id (FK), status
(active|expired|cancelled|grace_period), starts_at, ends_at, timestamps`

**subscription_payments**
`id, subscription_id (FK, indexed), amount, status, paid_at, provider_ref,
timestamps`

## 9. Notifications, Media, Promotions, Reviews, Audit

**notifications**
`id, user_id (FK, indexed), type, title, body, data (json), read_at,
created_at`

**media**
`id, disk, path, mime_type, size, owner_type, owner_id, uploaded_by,
created_at`
- Polymorphic-style owner reference (factory logo, carpet image, expense
  attachment) rather than one column per use-case.

**promotions**
`id, factory_id (FK, indexed), name, type (percentage|fixed), value,
min_order_amount (nullable), valid_from, valid_to, carpet_type_id (nullable
FK), service_id (nullable FK), first_order_only (bool), timestamps`

**promotion_usages**
`id, promotion_id (FK, indexed), order_id (FK, indexed), customer_profile_id
(FK), discount_applied, created_at`

**reviews**
`id, order_id (FK, unique — enforces one review per order), factory_id (FK,
indexed), customer_profile_id (FK), rating (1-5), comment, created_at`

**audit_logs**
`id, actor_id (FK, nullable), action, entity_type, entity_id, before (json,
nullable), after (json, nullable), ip_address (nullable), created_at`

## 10. Indexing Plan (initial)

Indexed at minimum: every `factory_id` FK, `orders.status`,
`orders.created_at`, `subscriptions.status`, `subscriptions.ends_at`,
`payments.status`, `payment_transactions.created_at`, `expenses.date`,
`customer_profiles.phone`, `factory_locations` geo lookup (strategy —
PostGIS `ST_DWithin` vs bounding-box + Haversine — to be finalized in Phase 1
based on whether the PostGIS extension is enabled in the Postgres image).
Do not index every column speculatively — only these access-pattern-driven
ones, expanded as query patterns are confirmed during Phase 3 implementation.

## 11. Notes / Deviations From the Prompt's Example List

- `customer_profiles` is factory-scoped (not global) — see rationale in §3.
  This is the one deliberate normalization deviation from the prompt's literal
  entity list, made to satisfy the explicit rule that a factory must never see
  another factory's customer data even for a person who used multiple
  factories. Flagging this per §11 of the prompt ("do not blindly use this
  exact schema if a better normalized design is justified... document all
  relationships").
- `permissions`/`role_permissions`/`employee_permissions` are split three ways
  (role defaults + per-employee overrides) instead of a single
  `role_permissions` table, because the prompt requires both role-based
  defaults (§34) and the ability for an owner to manage individual employee
  permissions.
