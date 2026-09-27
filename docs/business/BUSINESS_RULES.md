# Carpet Platform — Business Rules

Authoritative business logic reference. The Laravel backend is the only place
these rules are implemented; clients (Flutter, Next.js) only display results.

## 1. Roles & Provisioning

| Role | Can be created by | Scope |
|---|---|---|
| SUPER_ADMIN | Secure seed/console only | Platform-wide |
| FACTORY_OWNER | SUPER_ADMIN only | Own factory only |
| EMPLOYEE | Owner of the same factory only | Own factory only, permission-gated |
| CUSTOMER | Public self-registration | Own profile/orders only |

Invariants:

- No endpoint accepts `role`, `factory_id`, or `owner_id` from client input to
  determine identity/relationship. These are always derived server-side from
  the authenticated principal.
- An Employee can never create, update or delete Employees, regardless of
  any permission flag: `employees.create/update/delete` are owner-only and
  never take effect for an employee (implemented in Phase 2 —
  `Permission::isOwnerOnly()`). This follows master spec §33; the looser
  wording of §79.14 was not adopted (least privilege). Changing it requires
  an explicit owner decision.
- A Factory Owner implicitly has every permission, but only inside their own
  factory — implemented as "owner is allowed every permission in their own
  tenant context," not as duplicated grants or duplicated account records.
- Employees have exactly the permissions granted to them; proposed default
  for Phase 5: a new employee starts with none.
- Accounts can be suspended; a suspended account cannot log in and its
  existing tokens stop working immediately. Data is never deleted by
  suspension.
- The full permission list and resolution rules:
  `docs/architecture/AUTHENTICATION.md` §3.

## 2. Multi-Tenancy Rules

- A factory is a tenant. Factory A must never be able to read or write Factory
  B's employees, customers, orders, payments, expenses, reports, prices, or
  files.
- Tenant context always comes from the authenticated user's relationship to a
  factory (owner of / employee of), resolved server-side, never from client
  input.
- Super Admin may cross tenant boundaries; every other role may not.

## 3. Money Handling

- All monetary values are stored and calculated as integers (whole UZS, no
  floating point at any layer — database, backend, or client display
  formatting only happens at render time).
- All arithmetic (multiplication for area × price, additions for services and
  delivery, subtraction for discounts and remaining balances) is performed in
  integer/fixed-precision arithmetic in the backend. Clients never compute
  a financial total themselves; they render the total the API returns.

## 4. Carpet Measurement

- A carpet item stores four measurement pairs: `estimated_length`,
  `estimated_width`, `estimated_area`, and (once measured by the factory)
  `actual_length`, `actual_width`, `actual_area`.
- Area = length × width, computed at fixed precision (`numeric(10,3)`,
  i.e. three decimal places for m²) and **not** rounded prematurely.
- Example: `3.15 × 4.10 = 12.915` m² is stored exactly as `12.915`, not rounded
  to `12.9` or `13`.
- Only the final money amount (area × price) is rounded, and only once, at the
  point money is computed — never the intermediate area.

## 5. Price Snapshot Rule (mandatory)

- When an order item is priced — at order creation (estimate) and again when
  the factory finalizes the actual measurement — the price per unit in effect
  **at that moment** is copied onto the order item as a snapshot
  (`price_snapshot` / `price_history_id` reference).
- Later changes to a factory's price list must never retroactively change the
  computed total of an existing order.
- Example: an order priced on Sept 1 at 12,000 UZS/m² keeps using 12,000 UZS/m²
  even if the factory raises the price to 15,000 UZS/m² on Sept 10.
- Financial reports for past periods are always computed from the
  snapshots stored on historical orders, never by re-applying the current
  price list.

## 6. Estimation Engine (pre-order, customer-facing)

Input: estimated length, estimated width, selected carpet type/service,
factory's current price per m².

```
area              = estimated_length * estimated_width
subtotal          = area * price_per_m2
estimated_total   = subtotal + additional_services_total + delivery_fee - discount
```

Response shape (explicit, not folded into the order object):

```json
{
  "area": 12,
  "price_per_m2": 12000,
  "subtotal": 144000,
  "additional_services_total": 0,
  "delivery_fee": 0,
  "discount": 0,
  "estimated_total": 144000
}
```

This is **never** treated as the invoice. It is advisory only.

## 7. Final Calculation Engine (factory-facing, authoritative)

Performed after the factory measures the real carpet:

```
actual_area  = actual_length * actual_width
base_amount  = actual_area * price_snapshot
final_total  = base_amount + additional_services_total + delivery_fee - discount
```

Worked example (must be exactly reproduced by automated tests, per prompt §17
and §79.12):

```
actual_area   = 3.15 * 4.10        = 12.915
price         = 12000 UZS/m2
base_amount   = 12.915 * 12000     = 154980
+ disinfection service             =  20000
+ delivery                         =  15000
- discount                         =      0
--------------------------------------------
final_total                        = 189980
```

Both `estimated_total` and `final_total` are stored — the estimate is never
overwritten by the final calculation.

## 8. Discounts

- Supported types: fixed amount, percentage, promotional (via a Promotion
  record).
- A discount can never cause `final_total` to go negative; the backend clamps
  or rejects a discount that would exceed `base_amount + services + delivery`.
- The discount actually applied is snapshotted on the order — a later change
  to a promotion's rules must not alter a completed order's stored discount.

## 9. Order Model

- An order has one or more `order_items` (a "single order = single carpet"
  assumption is explicitly disallowed). Items may mix carpet types and include
  a "palas"/runner as a distinct item.
- Each item independently carries: type, image(s), estimated measurement,
  actual measurement, its own price snapshot, its own additional services, and
  its own subtotal.
- Order-level totals are the sum of item-level subtotals plus order-level
  delivery fee, minus order-level discount.

## 10. Order Status Workflow

Canonical states:

```
NEW → ACCEPTED → PICKUP_SCHEDULED → PICKED_UP → RECEIVED → MEASURING →
PRICE_CONFIRMED → WASHING → DRYING → READY → DELIVERY → COMPLETED
```

Terminal side-states reachable from most non-completed states: `CANCELLED`,
`REJECTED`.

Rules:

- Status transitions are validated against an explicit allow-list per current
  state (implemented as an enum + transition map, e.g.
  `app/Enums/OrderStatus.php` + a `OrderStatusTransition` service) —
  arbitrary jumps (e.g. `NEW` → `COMPLETED`) are rejected.
- Every transition is recorded in `order_status_histories`: actor, previous
  status, new status, timestamp, optional note. This history is
  append-only.

## 11. Manual (Offline) Orders

- Factory employees can create an order on behalf of a customer who called in
  or walked in, without that customer ever using the Customer App.
- A manual order creates/attaches a `customer_profiles` record (by phone) if
  one doesn't already exist for that factory.
- Manual orders use the exact same order/order_item/payment/status pipeline as
  app-originated orders — they are not a parallel/simplified data model, and
  they count fully in the factory's financial and operational reporting.

## 12. Customer Management

- A factory can see/manage only customers who have interacted with that
  factory (via an order or manual order); customer data from another factory
  is never visible.
- Customer profile aggregates: addresses, order history, total spending,
  outstanding balance, notes, last order, and reviews — all computed from that
  factory's own orders.

## 13. Payments

States: `UNPAID`, `PARTIALLY_PAID`, `PAID`, `REFUNDED`.

```
remaining_amount = final_total - total_paid
```

- Every payment creates an immutable `payment_transactions` record; historical
  payment records are never edited in place (corrections are new records —
  e.g. a refund — not mutations of history).
- Overpayment is rejected unless a specific business rule explicitly allows it
  (none defined yet — default is reject).

Worked examples (tested per prompt §79.12):

- `final_total = 189980`, `paid = 100000` → `remaining = 89980`.
- `final_total = 189980`, `paid = 189980` → `remaining = 0`.

## 14. Expenses

- Categories: electricity, water, gas, chemicals, salaries, transport, rent,
  repair, advertising, equipment, other.
- Each expense: category, amount, date, description, optional attachment,
  creator (audited).

## 15. Financial Reporting & Profit Definition

To avoid conflating distinct metrics, the platform reports these as separate,
clearly labeled figures — never merged into one ambiguous number:

- **Order value** — sum of `final_total` (or `estimated_total` if not yet
  finalized) across orders in the period.
- **Collected payments** — sum of `payment_transactions` in the period.
- **Outstanding receivables** — sum of `remaining_amount` across unpaid/
  partially-paid orders.
- **Expenses** — sum of expense records in the period.
- **Profit** — strictly `Revenue − Expenses`, where "Revenue" for this
  computation is defined as collected payments in the period (cash-basis),
  not order value, to avoid counting unpaid receivables as profit. This
  definition is a proposed default (§73 ambiguity) — confirm before Phase 10,
  or supply an accrual-basis alternative if preferred.
- Reporting periods: today, yesterday, this week, this month, previous month,
  quarter, year, custom range — all computed server-side, never derived from
  values already rendered in the UI.
- Online orders and manual orders are combined in every report; there is no
  separate "manual order" financial universe.

## 16. Subscriptions (Platform Revenue Model)

- Factories subscribe to plans (e.g. STARTER/BUSINESS/PRO — names/prices
  configurable by Super Admin, never hard-coded).
- Plans gate features via a feature table (employee limits, branch limits,
  advanced reports, exports, analytics, promotions, CRM, API access, storage).
- On expiration: state becomes `EXPIRED`; data is never deleted. Access
  degrades per a configured grace/read-only policy — factory financial and
  order history is permanently preserved regardless of subscription state.
- Customer usage of the platform is free; factories pay the subscription.

## 17. Promotions

- Rule types: percentage discount, fixed discount, minimum order amount,
  valid date range, restricted to specific carpet types/services, first-order
  only, or restricted to selected customers.
- Every use of a promotion is recorded in `promotion_usages` (which customer,
  which order, which promotion, when) to support usage limits and reporting.

## 18. Reviews

- Allowed only after an order reaches `COMPLETED`.
- One review per completed order (validated server-side) — a customer cannot
  post multiple reviews against the same order.

## 19. Audit Log

Logged (actor, action, entity, entity_id, before, after, IP where applicable,
timestamp) for at minimum: factory created, owner created, employee created,
price changed, order price changed, payment created, expense created,
subscription changed, user suspended, permission changed. Secrets/passwords
are never logged.

## 20. Security Invariants (repeated here because they are business rules, not
just technical ones)

- Never trust `role`, `factory_id`, `owner_id`, or `customer_id` from
  untrusted client input for authorization decisions — always re-derive from
  the authenticated session server-side.
- Never allow public registration to set `role=super_admin` or
  `role=factory_owner`.
- A discount, refund, or price edit must never produce a negative
  `final_total` or negative `remaining_amount`.
