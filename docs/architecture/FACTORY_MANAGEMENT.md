# Factory Management (Phase 4) — Design

Builds on the Phase 3 domain (`docs/database/DATABASE_DESIGN.md`) and the
Phase 2 authorization pipeline (`AUTHENTICATION.md`). No new authorization
system: every organization endpoint is
`auth:sanctum → active → role:factory_owner,employee → tenant → can:<permission>`,
and the factory always comes from the resolved tenant context.

## 0. Contradictions found and how they were resolved

Rule: the newest explicit requirement wins; nothing is resolved silently.

| # | Phase 4 text | Existing state | Resolution |
|---|---|---|---|
| F1 | Example permissions `orders.status`, `orders.payment`, `services.create/update/price`, `finance.view`, `delivery.view/manage` | Phase 2 catalog: `orders.status_update`, `payments.*`, `services.view/manage`, `pricing.view/manage`, `reports.view`, `analytics.view`, `settings.*` … | Phase 4 also says "use the existing catalog; do not invent duplicates" → **catalog unchanged**; mapping in §3 |
| F2 | Audit logging now required | Phase 3 deferred `audit_logs` to an audit phase | **Implemented now**: `audit_logs` table + `AuditLogger` (§8) |
| F3 | Factory should "see customer addresses" | Phase 3: factories never read a customer's address book | Factories see the **addresses used on their own orders** (order snapshots), never the address book |
| F4 | "Registered customer association" | Linking by phone would let any factory attach orders to a stranger's app account and reveal who is registered | A factory record is linked to a platform user **only by the customer's own action** (placing an app order — Phase 7 uses `ManageFactoryCustomer::forPlatformCustomer`), and a walk-in record is claimed by phone **only when the customer's phone is verified** (otherwise a separate linked record is created; migration `…000004` narrows phone uniqueness to walk-in records). Manual creation never links and never reveals whether a phone is registered |
| F5 | Revenue = "money of completed/recognized orders"; Profit = "recognized revenue − expenses" | Approved Phase 3 terminology (BUSINESS_RULES §15) is cash-basis | Both views are reported under **explicit names**: `billed_order_value` (completed orders) and `cash_collected` / `net_cash` (payments); `operating_result = net_cash − expenses` is the approved "profit indicator" (§6) |
| F6 | Employee: activate / suspend / deactivate / revoke access | `employees.status` active/inactive and `users.status` active/suspended | Mapping in §4 — both layers are used, each with one meaning |
| F7 | Employee first name / last name | `users.name` only | Forward migration adds nullable `users.first_name`, `users.last_name`; `name` stays the display name, maintained from them for staff/owners |
| F8 | Pricing models PER_SQUARE_METER, FIXED, PER_UNIT, PER_ITEM, DELIVERY, ADDITIONAL_SERVICE | `pricing_unit` sqm/piece/fixed × `kind` main/additional/delivery | Same capabilities: PER_SQUARE_METER = `sqm`, PER_UNIT/PER_ITEM = `piece`, FIXED = `fixed`; DELIVERY and ADDITIONAL_SERVICE are service **kinds** |
| F9 | Order acceptance setting; city/district; several phone numbers | not in schema | Forward migration: `factories.accepts_orders`, `city`, `district`, `secondary_phone` |
| F10 | Distance-based delivery fee, free-delivery threshold | only fixed-price delivery services | Deferred (Phase 6 pricing engine). Foundation now: delivery is a priced `delivery` service; distance is computable (§7) |
| F11 | Opaque identifiers "if the contract requires" | integer ids | Factories are public businesses; enumerating them reveals nothing private → integer ids kept. Revisit for orders in Phase 7 |
| F12 | "Attach owner to factory" | `factories.owner_id`, one factory per owner | Owner is created **together with** the factory (one transaction). Transferring ownership later is deferred (needs its own audit/approval rules) |
| F13 | Service delete not requested | services are soft-deletable | Deactivate only; no delete endpoint (history-bearing) |

## 1. Status model

**Factory** (`factories.status`): `active` | `suspended` (Super Admin only,
reason required, audited). Suspended: owner and employees get 403 on every
organization endpoint (Phase 3 rule), the public directory hides it, nothing
is deleted, Super Admin still reads everything.
**Order acceptance** (`factories.accepts_orders`, owner setting): an active
factory can pause new orders without being suspended; it stays listed with
`accepts_orders: false`.

## 2. Endpoint groups (all under `/api/v1`)

| Group | Who |
|---|---|
| `admin/factories`, `admin/factory-owners` | SUPER_ADMIN |
| `organization/profile`, `organization/settings`, `organization/settings/working-hours` | owner / permitted employee |
| `organization/employees`, `organization/permissions` | owner (employee management is owner-only) |
| `organization/services`, `organization/services/{id}/prices` | owner / permitted employee |
| `organization/customers` | owner / permitted employee |
| `organization/dashboard`, `organization/audit-logs` | owner / permitted employee |
| `factories/nearby`, `factories/{id}` | public (customer app, no login needed) |

Full list with permissions: `docs/api/v1/organization.md`,
`docs/api/v1/admin-factories.md`, `docs/api/v1/public.md`, `openapi.yaml`.

## 3. Permission mapping (catalog unchanged)

| Capability | Permission |
|---|---|
| view / edit factory profile, logo | `factory.view` / `factory.manage` |
| view / edit settings, working hours, order acceptance, pickup/delivery | `settings.view` / `settings.manage` |
| list / view employees | `employees.view` |
| create employee | `employees.create` (owner-only) |
| edit, (de)activate, suspend, reset password, revoke access, change permissions | `employees.update` (owner-only) |
| delete employee | `employees.delete` (owner-only) |
| view / manage services | `services.view` / `services.manage` |
| view price history / change prices | `pricing.view` / `pricing.manage` |
| view / create / edit customers | `customers.view` / `customers.create` / `customers.update` |
| customer's orders / payments | `customers.view` + `orders.view` / `payments.view` |
| dashboard | `reports.view` |
| audit log | `audit_log.view` |

Owner-only permissions can never take effect for an employee (Decision 1),
so an employee can never grant permissions, change their own, or create
employees — even if a stored grant says otherwise.

## 4. Employee lifecycle

| Action | Effect |
|---|---|
| create | new `employee` user (role fixed server-side) + `employees` row in the **owner's** factory; zero permissions unless the owner lists some |
| deactivate | `employees.status = inactive`: no factory access (403), login still possible |
| activate | `employees.status = active` **and** `users.status = active` |
| suspend | `users.status = suspended` + all tokens revoked: cannot log in at all |
| revoke access | all tokens revoked (signs out every device) |
| reset password | owner sets a new password; all tokens revoked |
| delete | employee soft-deleted (history kept), user suspended, tokens revoked |
| permissions (PUT) | replaces the grant set; takes effect on the next request (resolved per request) |

No invitation/SMS flow yet (D4): the owner sets the initial password.

## 5. Services and prices

Services use the Phase 3 model (kind × pricing unit). Create may include the
initial price (then `pricing.manage` is also required). Prices change only
through `ChangeServicePrice` (history row closed, new row opened); order items
keep their snapshot. Display order: `PUT organization/services/order`.

## 6. Dashboard metrics (exact definitions)

Period `from`–`to` are **dates in the business timezone**
(`platform.business_timezone`, default `Asia/Tashkent`), inclusive; default
today. All amounts whole soʻm. Since Phase 10 the period can also be a
server-resolved preset (`period=today|week|month|quarter|year|custom`,
`date`), echoed with its previous / next period — FINANCE_ANALYTICS.md §6.3.

| Metric | Definition |
|---|---|
| `pipeline.*` | current count of orders per status group (not period-bound): new = pending; accepted = accepted + pickup; awaiting_measurement = received + measuring; in_process = washing + drying; ready = ready; delivering = delivering |
| `orders_created` | orders with `created_at` in period |
| `orders_completed` / `orders_cancelled` / `orders_rejected` | orders with that status whose `completed_at` / `cancelled_at` is in period |
| `billed_order_value` | Σ `final_total` of orders completed in period ("revenue" on an order basis) |
| `average_order_value` | `billed_order_value / orders_completed`, rounded half up; null if none |
| `area_washed_sqm` | Σ `final_quantity` of m² items of orders completed in period |
| `cash_collected` | Σ completed payments of type `payment` with `paid_at` in period |
| `refunds` | Σ completed payments of type `refund` with `paid_at` in period |
| `net_cash` | `cash_collected − refunds` (= net revenue, BUSINESS_RULES §15) |
| `expenses` | Σ non-deleted expenses with `spent_on` in period |
| `operating_result` | `net_cash − expenses` — the approved profit indicator, not accounting profit |
| `receivables.outstanding` | now: Σ positive `remaining_amount` of non-cancelled, non-rejected orders |
| `credits.outstanding` (Phase 10) | now: Σ positive `credit_amount` of all orders (money to refund); `orders_with_credit` their count |
| `by_method[]` (Phase 10) | per method, always cash, card, bank_transfer, online: `collected` / `refunds` = completed rows of that type with `paid_at` in period, `net` = collected − refunds; Σ net = `net_cash` |
| `expenses_by_category[]` (Phase 10) | per category: Σ and count of non-deleted expenses with `spent_on` in period; non-zero only, amount descending; Σ = `expenses` |

## 7. Public directory and nearby search

- `GET factories/nearby?latitude&longitude&radius_km` (radius 0.1–50, default
  10): active, non-deleted, located factories within the radius, nearest
  first, with `distance_km`. Implemented with a latitude/longitude bounding
  box (uses the partial index from Phase 3) plus the Haversine great-circle
  distance in SQL (Earth radius 6371.0088 km). **PostGIS was evaluated and
  not added**: the stock `postgres:16-alpine` image lacks it, and for
  thousands of factories an indexed box + Haversine is exact enough (<0.5 %)
  and fast; switching later changes one query class.
- `GET factories/{id}`: public profile.
- Exposed fields only: display name, description, logo URL (short-lived
  signed URL), phones, email, address/city/district, coordinates, working
  hours, `open_now`, pickup/delivery/accepting-orders flags, minimum order,
  active services with current prices, `rating` (average and count of the reviews,
  `null` without one; BUSINESS_RULES §18).
  Never: owner, employees, finances, permissions, audit, subscription.

## 8. Audit log

`audit_logs` (append-only): actor, factory, action, subject type/id, metadata
(e.g. `{"changes": {"field": [old, new]}}`, reason, granted/revoked
permissions), IP, request id, time. Written by `App\Domain\Audit\AuditLogger`
from the actions (explicit, not model magic). Keys containing
`password`, `token` or `secret` are stripped recursively. Owners (and
employees with `audit_log.view`) read their own factory's log.

## 9. Working hours

`PUT organization/settings/working-hours` replaces the whole week: seven
entries (ISO day 1–7, each once), either `is_closed: true` or
`opens_at < closes_at` (HH:MM). Overnight hours are not supported and are
rejected (API validation and database check).

## 10. Customer aggregates

Per factory customer, over that customer's orders **excluding cancelled and
rejected**: `orders_count`; `total_billed` = Σ `COALESCE(final_total,
estimated_total)`; `total_paid` = Σ `paid_amount` (net of refunds);
`outstanding` = Σ positive `remaining_amount`; `last_order_at`. Filters:
`registered` (linked by the customer's own order), `walk_in`,
`with_balance`.

## 11. Verification (Phase 4)

- 100 new tests (Feature/FactoryManagement 91, Unit 6, routing conventions 3),
  including sweeps over **every** organization endpoint: zero-permission
  employee → 403 with no data change; no token → 401; customer and Super
  Admin → 403; suspended factory → 403 for owner and fully-permitted
  employee; another factory's record ids → 404 with no data change.
- Mutation check: 20 deliberately broken controls (route permission,
  owner-only grants, factory_id prohibition, suspended-factory resolution,
  tenant scope, working-hours checks, dashboard tenant filter and timezone,
  public field leak, directory status filter, audit redaction, token
  revocation, pricing permission, owner privileged fields, verified-phone
  linking, owner binding, customer aggregates, price history, grantable
  catalog) — all 20 caught.

