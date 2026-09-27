# Customer Management & Customer Order Readiness (Phase 5) — Design

Builds on the Phase 3 domain (`docs/database/DATABASE_DESIGN.md`) and the
Phase 4 factory API (`FACTORY_MANAGEMENT.md`). No second API convention, no
second authorization system, no second financial ledger.

## 1. Audit: what already existed before Phase 5

| Area | Already implemented | Phase |
|---|---|---|
| Identity | `users` (name, first/last name, phone, email, role, status active/suspended, phone/email verification timestamps) | 2, 4 |
| Platform customer | `customer_profiles` (1:1 with a CUSTOMER user, `preferred_locale`), created at registration | 3 |
| Address book | `customer_addresses` table (title, address line, apartment, entrance, floor, lat/lng `numeric(9,6)` with range CHECK, delivery notes, `is_default` with a partial unique index "one default per customer"), `CustomerAddressPolicy` (owner only), `toSnapshot()` for orders | 3 |
| Factory customer | `factory_customers` (factory, optional `user_id`, name, phone, notes, soft delete), walk-in phone unique per factory | 3, 4 |
| Factory API | `organization/customers` list/search/filter, create, show, update, orders, payments; aggregates `orders_count`, `total_billed`, `total_paid`, `outstanding`, `last_order_at` | 4 |
| Linking | `ManageFactoryCustomer::forPlatformCustomer` — linked record reused; walk-in record claimed **only with a verified phone**; otherwise a separate linked record | 4 |
| Permissions | `customers.view`, `customers.create`, `customers.update` (+ `orders.view`, `payments.view` for history) | 2, 4 |
| Audit | `customer.created`, `customer.updated` | 4 |

Missing before Phase 5: every `customer/*` (mobile app) endpoint, address
API, avatar, factory-side customer status (blocking), e-mail / address /
source on factory records, a statistics breakdown, search on e-mail,
indexed substring search, linking audit.

**Not duplicated:** employee and permission management, the Phase 4
customer endpoints (reused and extended), the address table, the
permission catalog (no new permissions were needed).

## 2. Conflicts and resolutions

Rule: the newest explicit requirement wins where applicable; nothing is
resolved silently.

| # | Phase 5 text | Existing state | Resolution |
|---|---|---|---|
| P1 | Factory customer has `customer_profile_id` | The link is `factory_customers.user_id` (Phase 3) and profiles are 1:1 with users | **Keep `user_id`.** A second link column could disagree with the first; the profile is reachable through the user |
| P2 | Profile fields: first/last/middle/display name, phone, email, avatar, date of birth, verification state, preferred communication method, status | Names, phone, email, status, verification live on `users` | Profile API **composes** `users` + `customer_profiles`. Middle name, date of birth and communication method are **not added** ("do not add unnecessary personal data"; no notification channel exists yet — D4) |
| P3 | Customer statuses ACTIVE / BLOCKED / DEACTIVATED | `users.status` active/suspended (platform, Super Admin) | Two layers, one meaning each: **platform** `users.status` unchanged (suspended = no login); **factory relationship** `factory_customers.status` = `active` \| `blocked` (new). DEACTIVATED is **not** introduced: self-service account deletion has no approved policy yet → *Decision required* §11 |
| P4 | Filter by status and by customer type | Phase 4 list already uses `status=registered\|walk_in\|with_balance` | **Non-breaking:** `status` now also accepts `active\|blocked`; new explicit params `type=registered\|walk_in` and `balance=outstanding`; the three Phase 4 values keep working as documented aliases |
| P5 | "notes" and "internal factory notes" | One `notes` column, documented as factory-internal | One field: `notes` **is** the internal note; never shown to the customer |
| P6 | Totals on the factory customer | Phase 4 computes them from orders | **Derived only** — no total columns exist; any total sent by a client is rejected (422) |
| P7 | Customer updates "allowed contact data" | Phone is the login identifier and the key for walk-in linking | **E-mail** changeable (requires `current_password`, resets `email_verified_at`). **Phone change deferred** until OTP exists (D4) — changing it without verification would let a user take over a number's identity |
| P8 | Delete/deactivate customers | factory_customers are soft-deletable; orders restrict | **No delete endpoint** for factory customers (history-bearing, like services F13). Use `block`. Addresses stay hard-deletable (orders keep snapshots, `pickup_address_id` → null) |
| P9 | Paths `/api/v1/customer/...` | README reserves the `/customer/*` surface for CUSTOMER | Used as specified |
| P10 | Customer address model | Exists (Phase 3) | **Reused**; only the API is new. "Address text" = `address_line`, "additional notes" = `delivery_notes` |
| P11 | Cross-customer address access | Phase 3 policy returns 403 | API lookups are **scoped to the caller's profile → 404** (existence never revealed); the policy stays as a second layer |
| P12 | Super Admin visibility | No admin customer endpoints | Unchanged in Phase 5: Super Admin gets 403 on `customer/*` and `organization/*`. Admin customer tooling → *Decision required* |
| P13 | Walk-in customer "address" | Customer address book is private to the customer | Factory records get their **own** optional `address_line` + coordinates (the factory's knowledge, e.g. for manual pickups) — never the customer's address book |
| P14 | Customer order history | Orders exist (Phase 3 domain), order flows are Phase 8 | Read-only `GET customer/orders` (summaries, no internal notes). Creation/calculation/status stay in Phase 8 |
| P15 | Blocked customer must not create new actions | No order endpoints yet | Enforced where orders are created: `CreateOrder` refuses a blocked factory customer (domain rule, tested) — Phase 8 endpoints inherit it |

## 3. Identity model

```
users (identity, login, platform status, verification)
  └─1:1─ customer_profiles (locale, avatar)  ──1:N── customer_addresses   [private to the customer]
  └─0..N─ factory_customers (one per factory the person deals with)       [private to that factory]
             └─1:N── orders ──1:N── payments
```

- A person can be a customer of Factory A **and** Factory B: two
  `factory_customers` rows, each visible only to its factory.
- **Type** (derived, not stored): `registered` = linked to an app account
  (`user_id` set); `walk_in` = factory-created, no account.
- **Source** (stored): `manual` (factory created the record) or `app`
  (created when the customer ordered through the app). A walk-in record
  later claimed by a verified app customer keeps `source = manual` and
  becomes `type = registered`.
- **Status** (stored, per factory): `active` | `blocked` (with
  `blocked_at`, `blocked_reason`). Blocked: no new orders with this
  factory; history, payments and balances stay visible.

## 4. Walk-in customers and linking security

- Owners / employees with `customers.create` create walk-in records: name,
  phone (unique among the factory's walk-in records), optional e-mail,
  address (+ coordinates), notes.
- A walk-in record **never** creates a platform user and never grants
  access to anything.
- Linking happens only by the customer's own action (ordering through the
  app, Phase 8) via `forPlatformCustomer`, and a walk-in record is claimed
  **only when the customer's phone is verified**. Until OTP exists (D4):
  separate records, no merged histories, nothing reveals that an account
  exists (manual creation behaves identically for registered and
  unregistered phones). Linking is audited (`customer.account_linked`).
- There is no unlink endpoint: links are only made on verified evidence.

## 5. Customer mobile API (`/api/v1/customer/*`, role CUSTOMER)

| Endpoint | Purpose |
|---|---|
| `GET/PATCH customer/profile` | profile (name, first/last name, e-mail, locale, verification state, avatar URL) |
| `POST/DELETE customer/profile/avatar` | private avatar image (`media`, collection `avatar`) |
| `GET/POST customer/addresses`, `GET/PATCH/DELETE customer/addresses/{id}`, `POST customer/addresses/{id}/default` | address book |
| `GET customer/orders` | own orders across factories (read-only summaries) |

Never modifiable by the customer: role, status, phone (until OTP),
verification timestamps, factory ids, permissions, financial values, order
ownership, payment state, factory notes (all → 422).

## 6. Address rules

- At most **20** addresses per customer (422 beyond).
- The **first** address automatically becomes the default.
- `is_default: true` on create, or `POST …/{id}/default`, makes that
  address the default and clears the previous one in the same transaction
  (the partial unique index guarantees at most one).
- Deleting the default address promotes the **oldest remaining** address
  (lowest id); with none left there is no default.
- `is_default` cannot be set to false directly (choose another default).
- Coordinates are required (`numeric(9,6)`, ±90 / ±180, ≤ 6 decimals); the
  address is never stored as text only.
- Factories never read the address book; an order stores a **snapshot** of
  the address used (Phase 3).

## 7. Factory customer management (Phase 4 endpoints + Phase 5 additions)

| Endpoint | Permission | Phase |
|---|---|---|
| `GET organization/customers` (search: name, phone digits, e-mail; filters: `type`, `status`, `balance`) | `customers.view` | 4, extended |
| `POST organization/customers` | `customers.create` | 4, extended |
| `GET/PATCH organization/customers/{id}` | `customers.view` / `customers.update` | 4, extended |
| `GET organization/customers/{id}/statistics` | `customers.view` | **5** |
| `POST organization/customers/{id}/block`, `…/unblock` | `customers.update` | **5** |
| `GET organization/customers/{id}/orders` / `…/payments` | + `orders.view` / `payments.view` | 4 |

Search is tenant-scoped, paginated, ordered by id descending, and served by
a trigram GIN index on name/phone/e-mail (`pg_trgm`) so substring search
does not scan the table.

## 8. Customer statistics (exact definitions)

All amounts whole UZS; computed from `orders` (and their `paid_amount`,
maintained by payments/refunds) — never stored on the customer.
"Counted orders" = not cancelled and not rejected.

| Metric | Definition |
|---|---|
| `orders.total` | all orders of the record, any status |
| `orders.open` | counted orders not yet completed |
| `orders.completed` / `cancelled` / `rejected` | orders in that status |
| `orders.by_status` | count per status (all 12 keys, zeros included) |
| `total_billed` | Σ `COALESCE(final_total, estimated_total)` of counted orders (same as the Phase 4 list) |
| `total_paid` | Σ `paid_amount` of counted orders (net of refunds) |
| `outstanding` | Σ positive `remaining_amount` of counted orders |
| `average_completed_order_value` | Σ `final_total` of completed orders ÷ completed count, rounded half up; `null` if none |
| `first_order_at` / `last_order_at` | min / max `created_at` of all orders; `null` if none |

With no orders every count is 0, every sum 0, averages and dates `null`
(never fabricated). Phase 8 order flows feed these without schema changes.

## 9. Tenant isolation and privacy (four layers, each tested)

1. **Middleware:** `customer/*` → `role:customer`; `organization/*` →
   `role:factory_owner,employee` + `tenant` + `can:`.
2. **Query scope:** `BelongsToFactory` on factory customers/orders;
   addresses and orders looked up through the caller's own profile/user.
3. **Policy:** `CustomerAddressPolicy`, `OrderPolicy` re-checked.
4. **Database:** composite tenant FKs (orders → factory_customers), one
   default address per profile, walk-in phone uniqueness, CHECKs.

Customers see only their own profile, addresses and orders (no factory
notes, no internal ids of other people). Factories see only their own
customer records. Super Admin: no customer data endpoints in Phase 5.
The public directory never touches customer data.

## 10. Audit

`customer.created`, `customer.updated`, `customer.blocked`,
`customer.unblocked`, `customer.account_linked` (factory side, tenant
timeline) and `customer.profile_updated`, `customer.avatar_updated`,
`customer.address_created`, `customer.address_updated`,
`customer.address_deleted`, `customer.default_address_changed`
(platform-level entries, `factory_id` null, never shown to factories).
Customer-side entries record **which fields** changed, not the values
(private data stays out of the log). Passwords, tokens, OTP and secrets are
stripped by the existing recursive redaction.

## 11. Decisions required (safe defaults in place)

| Topic | Default now | Change later in |
|---|---|---|
| Customer self-deactivation / account deletion (app stores require it) | not offered; users are never deleted (suspension only) | new `customer/account` endpoint + `UserStatus`, retention policy |
| Phone number change | refused until OTP verification exists (D4) | `CustomerProfileRequest`, OTP phase |
| Super Admin access to customer data | none | admin customer endpoints |
| Address limit | 20 per customer | `CustomerAddressBook::MAX_ADDRESSES` |
| Default fallback on delete | oldest remaining address | `CustomerAddressBook::delete()` |

## 12. Verification (Phase 5)

- 45 new tests (`tests/Feature/CustomerManagement`): profile 9, address
  book 11, customer order history 4, customer-surface sweeps 5, factory
  customer management 13, coordinate integrity 3. The Phase 4
  organization sweeps (zero-permission employee, suspended factory,
  foreign ids, no token) automatically cover the three new organization
  endpoints.
- Sweeps over every `customer/*` endpoint: no token → 401; owner /
  employee / Super Admin → 403 with no data change; suspended customer →
  403; another customer's address id → 404 on all four address routes with
  no data change.
- Mutation check: 22 deliberately broken controls (tenant scope, address
  scoping, address policy, default uniqueness, default fallback, address
  limit, verified-phone linking, customer role gate, block permission,
  financial-field prohibition, internal-note leak, suspended factory,
  profile audit values, audit redaction, blocked-customer orders, phone
  change, e-mail re-authentication, order-history ownership, coordinate
  pairing, statistics exclusion, tenant-scoped phone uniqueness, default
  flag on update) — 22/22 caught.
- Found and fixed while testing: the Phase 3 factory coordinates CHECK
  accepted half a location (NULL logic) — migration `…000003`; partial
  coordinate updates are now refused at the API for factories, factory
  customers and addresses.

