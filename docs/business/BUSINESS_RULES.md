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
- **Final decision (Phase 3, Decision 1):** only the FACTORY_OWNER creates,
  updates, deactivates and deletes employees. Employees can never manage
  employees, whatever permissions they hold: `employees.create/update/delete`
  are owner-only and never take effect for an employee
  (`Permission::isOwnerOnly()`). Hierarchy: SUPER_ADMIN creates the Factory
  Owner; the Factory Owner creates Employees; customers self-register.
- A Factory Owner implicitly has every permission, but only inside their own
  factory — implemented as "owner is allowed every permission in their own
  tenant context," not as duplicated grants or duplicated account records.
- **Final decision (Phase 3, Decision 2):** a new employee has **zero**
  permissions; the owner grants each one explicitly (e.g. employee A:
  orders.view/update/measure; employee B: payments.view/create). Nothing is
  granted automatically.
- Accounts can be suspended; a suspended account cannot log in and its
  existing tokens stop working immediately. Data is never deleted by
  suspension.
- **Factory status (Phase 4):** `active` | `suspended`, changed only by the
  Super Admin with a reason (audited). A suspended factory's owner and
  employees get 403 on every organization endpoint and it is hidden from
  the public directory; nothing is deleted. Separately, an owner can pause
  new orders with `accepts_orders: false` without being suspended.
- **Employee lifecycle (Phase 4):** deactivate (no factory access, login
  still possible), activate, suspend (login blocked, sessions ended),
  revoke access (sessions ended), reset password (sessions ended), delete
  (employment soft-deleted, login blocked) — owner only.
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

- An order item stores the customer's **estimate** (`estimated_length`,
  `estimated_width`, `estimated_quantity`) and the factory's **final**
  measurement (`final_length`, `final_width`, `final_quantity`, plus who
  measured and when). The estimate is never overwritten.
- Lengths are metres with centimetre precision (`numeric(8,2)`); quantity
  (area) is `numeric(12,4)` = length × width **exactly**, never rounded.
  For per-piece items quantity is the count; for fixed-price items it is 1.
- Example: `3.15 × 4.10 = 12.915` m² is stored exactly (`12.9150`), not
  rounded to `12.9` or `13`. A final m² measurement must include both
  dimensions (database check).
- Only the final money amount (area × price) is rounded, and only once, at the
  point money is computed — never the intermediate area.

## 5. Price Snapshot Rule (mandatory)

- Prices are an append-only history (`service_prices`); the current price is
  the single open row. Changing a price closes it and opens a new one.
- When an item is added to an order it stores a snapshot: unit price, the
  price row id, service name, kind and pricing unit.
- **The snapshot is taken when the item is added and is used for both the
  estimate and the final calculation** — the customer is charged the price
  they were quoted, even if the factory changes prices before measuring.
  Items the factory adds later snapshot the price current at that moment.
- Example: an order priced on Sept 1 at 12,000 UZS/m² keeps 12,000 UZS/m²
  after the factory changes to 15,000 UZS/m² on Sept 10 (tested).
- **Phase 6:** the snapshot is also protected by PostgreSQL (trigger), and a
  finally priced order's estimate, final totals, discount and minimum can no
  longer change at all. Price changes of one service are serialized
  (row lock); an as-of lookup gives the price in effect at any moment.
- Reports for past periods use stored amounts, never current prices.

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

**Implemented (Phase 6):** `POST /api/v1/factories/{factory}/estimate`
(public) and `POST /organization/pricing/preview` (staff) return the
canonical breakdown (`docs/api/v1/pricing.md`); clients send services and
measurements only, never prices or totals. Reference: 3.50 × 2.10 = 7.35 m² ×
12,000 = 88,200 + disinfection 20,000 + delivery 15,000 = **123,200**.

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

Phase 6 reference: estimate 123,200 (3.50 × 2.10); factory measures 3.60 ×
2.20 = 7.92 m² × 12,000 = 95,040 → final **130,040**, difference **+6,840**.
Staff can preview the final before recording; the order calculation view
shows estimate, final and difference to staff and to the customer.

## 8. Discounts

- Supported now: a **fixed** amount (UZS) or a **percentage** (stored in
  basis points, 1000 = 10.00 %), applied to subtotal + additional services.
  **Delivery is not discounted.** Promotions arrive in their own phase.
- **Phase 6:** a fixed discount larger than subtotal + additional services
  is **refused** (422) when it is set or previewed — exactly the eligible
  amount is allowed, one UZS more is not. Only if the base later shrinks
  (final measurement smaller than the estimate) is an already-valid fixed
  discount capped at the base, and the breakdown says so
  (`discount_capped`). The total can never go negative (database check).
- The discount actually applied is snapshotted on the order — a later change
  to a promotion's rules must not alter a completed order's stored discount.

## 8a. Minimum Order (Phase 6)

- Per factory: `minimum_order_amount` (0 = none), copied to each order when
  it is created; later setting changes never alter existing orders.
- Compared with the **service charge** = cleaning + extras − discount.
  Delivery/pickup fees do not count and are added after.
- Below the minimum, a separate **minimum-order adjustment** tops the service
  charge up to the minimum; it is shown as its own figure (never hidden in a
  line). Orders with only delivery lines get no adjustment.
- Example: minimum 100,000; cleaning 75,000; delivery 15,000 → adjustment
  25,000, total 115,000.
- Formula and representation: `docs/architecture/PRICING_ENGINE.md` §6.

## 9. Order Model

- An order has one or more `order_items` (a "single order = single carpet"
  assumption is explicitly disallowed). Items may mix carpet types and include
  a "palas"/runner as a distinct item.
- Each item independently carries: type, image(s), estimated measurement,
  actual measurement, its own price snapshot, its own additional services, and
  its own subtotal.
- Order-level totals are the sum of item-level subtotals plus order-level
  delivery fee, minus order-level discount.

## 10. Order Status Workflow (final, Phase 3)

`App\Enums\OrderStatus`. Allowed transitions — anything else is rejected:

| From | To | Condition |
|---|---|---|
| — | `PENDING` | order created (app or manual) |
| `PENDING` | `ACCEPTED`, `REJECTED`, `CANCELLED` | factory accepts/rejects; customer or factory cancels |
| `ACCEPTED` | `PICKUP` | only if `pickup_required` |
| `ACCEPTED` | `RECEIVED` | only if **not** `pickup_required` (customer drops off) |
| `ACCEPTED` | `CANCELLED` | |
| `PICKUP` | `RECEIVED`, `CANCELLED` | |
| `RECEIVED` | `MEASURING`, `CANCELLED` | |
| `MEASURING` | `WASHING` | only once the order is finally priced (`final_total` set) **and** the final price is confirmed (Phase 7) |
| `MEASURING` | `CANCELLED` | e.g. the customer declines the final price; items are returned |
| `WASHING` | `DRYING` | |
| `DRYING` | `READY` | |
| `READY` | `DELIVERING` | only if `delivery_required` |
| `READY` | `COMPLETED` | only if **not** `delivery_required` (customer collects) |
| `DELIVERING` | `COMPLETED` | |
| `COMPLETED`, `CANCELLED`, `REJECTED` | — | terminal |

Every transition (including creation) appends a row to
`order_status_histories`: previous status, new status, actor
(`changed_by`, null = system), timestamp, optional note. The history is
append-only and powers customer-app tracking. `completed_at` /
`cancelled_at` are stamped on those transitions.

**Phase 7 (ORDER_MANAGEMENT.md §4–§6):**

- **Actors.** Customers place app orders, cancel their own order while
  `PENDING` / `ACCEPTED`, and in `MEASURING` confirm or decline (= cancel)
  the final price. Everything else is staff: `orders.create` (manual
  orders), `orders.status_update` (accept, reject, cancel, progress,
  confirm on the customer's behalf), `orders.measure` (measurements,
  finalization), `orders.update` (items, fulfilment, notes; discounts also
  need `pricing.manage`), `payments.create`. Customers never edit items.
- **Final-price confirmation.** After final pricing the order waits in
  `MEASURING` until the customer confirms (app) or staff record the
  customer's confirmation (phone / walk-in). Washing is impossible before
  that (application and database). Declining = cancelling.
- **Reasons.** Reject and cancel always need a reason (≥ 3 characters);
  customers see it. Other history notes are internal.
- **History** rows carry the factory, the actor's role and event metadata
  and are immutable (the database refuses UPDATE / DELETE). Phase 8: final
  pricing is recorded as a `final_priced` event (the customer's "final price
  ready" moment); customers read their order events as an activity feed.
- **Cancellation.** Cancelled and rejected orders owe nothing
  (`remaining_amount = 0`); anything paid becomes `credit_amount`, to be
  refunded (Phase 10). No payment is deleted; no new payment can be
  recorded. Terminal orders are never reopened.
- **Completion** is reached only through `READY` (or `DELIVERING`), i.e.
  always finally priced and confirmed; full payment is **not** required —
  an unpaid remainder stays a receivable.
- **Editability.** Items can be added / removed until final pricing;
  estimates change only while `PENDING` / `ACCEPTED`; fulfilment flags and
  the customer (manual orders only) only while `PENDING` / `ACCEPTED`; the
  internal note always.

## 11. Manual (Offline) Orders

- Factory employees can create an order on behalf of a customer who called in
  or walked in, without that customer ever using the Customer App.
- A manual order uses the factory's own customer record
  (`factory_customers`, found or created by phone); it needs no app account.
  App orders use the same table, linked to the customer's user.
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
- **Implemented (Phase 4):** `organization/customers` — walk-in records
  created by the factory (never linked to, and never revealing, an app
  account), app customers linked only by their own order (walk-in record
  claimed by phone only when the customer's phone is verified). Aggregates
  exclude cancelled/rejected orders (FACTORY_MANAGEMENT.md §10). Addresses
  shown to a factory are the snapshots on its own orders, never the
  customer's address book. A review is shown on its order (§18).
- **Phase 5:** customer **type** is derived (`registered` = linked to an
  app account, `walk_in`); **source** records who created the record
  (`manual` factory / `app` order). A factory may **block** a customer
  (reason required, audited): no new orders with that factory, all history,
  payments and balances remain. Customer figures (orders by status, billed,
  paid, outstanding, average completed order) are derived from orders only
  and are never editable (CUSTOMER_MANAGEMENT.md §8). There is no delete
  for factory customers.
- **Customer self-service (Phase 5):** a customer manages only their own
  profile (name, e-mail with current password, language, avatar) and
  address book (≤ 20 addresses; exactly one default while any exist; first
  address is the default; deleting the default promotes the oldest
  remaining one; coordinates required). The phone number cannot be changed
  until OTP verification exists. A customer sees their own order history
  across factories, never a factory's internal notes.

## 13. Payments

Order payment state is derived, not stored: `unpaid` (paid 0),
`partially_paid`, `paid` (paid = payable), `overpaid` (credit > 0, Phase 6).

```
paid_amount      = Σ completed payments − Σ completed refunds
remaining_amount = max(payable − paid_amount, 0)   (generated; payable = final_total ?? estimated_total, 0 when cancelled / rejected)
credit_amount    = max(paid_amount − payable, 0)   (generated; money to refund)
```

- Multiple payments per order (e.g. 100,000 now, 89,980 on delivery).
- Each payment row records amount, method (cash, card, bank transfer,
  online), status, reference, `paid_at`, who recorded it, and notes.
  Payment rows are never deleted or edited in amount; corrections are new
  rows (refunds) or status changes.
- **Phase 6:** `remaining_amount = max(payable − paid, 0)` is never
  negative. Money owed back to the customer (e.g. the final measurement came
  out below a prepayment) is its own figure, `credit_amount = max(paid −
  payable, 0)`, and the payment state is `overpaid`; it is settled with a
  refund (Phase 10). Finalization is never blocked by a prepayment.
  Example: final 80,000, paid 100,000 → remaining 0, credit 20,000.
- **Phase 10 — refunds** (`payments.create`, `RecordRefund`): a refund pays
  back the order's credit and nothing else — at most the current
  `credit_amount`, re-read with the order row locked so concurrent refunds
  can never exceed it; refused with `no_credit` / `refund_exceeds_credit`.
  It is a completed `refund` row (`paid_at` = now, methods cash / card /
  bank transfer / online) and lowers `paid_amount`; allowed in any status,
  including cancelled, rejected and completed. Audited as
  `payment.refunded` (amount, method, credit before / after).
- **Phase 10 — no voiding:** a completed payment is never changed to
  cancelled (that would rewrite past cash-basis reports). Mistaken payments
  are corrected only through a refund where credit exists; anything else is
  deferred to a later, explicitly approved rule.
- Overpayment is rejected unless a specific business rule explicitly allows it
  (none defined yet — default is reject).
- **Phase 7:** staff record payments per order (`payments.create`), at most
  the remaining amount, never on cancelled / rejected orders. A cancelled
  order's payable amount is 0, so everything paid on it is credit.

Worked examples (tested per prompt §79.12):

- `final_total = 189980`, `paid = 100000` → `remaining = 89980`.
- `final_total = 189980`, `paid = 189980` → `remaining = 0`.

## 14. Expenses

- Categories (fixed list, `App\Enums\ExpenseCategory`): electricity, water,
  gas, rent, salary, detergent, transport, equipment repair, advertising,
  other.
- Expenses are never customer payments and are stored separately.
- Each expense: category, amount, date, description, optional attachment,
  creator (audited).
- **Phase 10 rules:** amount a whole number of soʻm, 1 … 10,000,000,000;
  `spent_on` a business date (Asia/Tashkent), not in the future and not
  before 2020-01-01; description ≤ 500. The server sets factory, creator,
  editor and timestamps. The receipt is one private file (jpg / png / webp /
  pdf ≤ 5 MB) shown through a 30-minute signed URL. Deleting is a soft
  delete: the expense leaves every list and report but stays traceable.
  Permissions `expenses.view / create / update / delete`; audit actions
  `expense.created / updated / deleted / receipt_updated / receipt_removed`.

## 15. Financial Reporting & Terminology (final, Phase 3)

The data model supports a **cash-basis operating view**, not formal
(accrual) accounting. The platform therefore never labels a figure
"profit" without qualification. Definitions, for a period:

| Metric | Definition |
|---|---|
| **Order value (billed)** | Σ `final_total` of orders completed in the period (operational, not cash) |
| **Gross revenue** | Σ completed payments of type `payment` with `paid_at` in the period |
| **Refunds** | Σ completed payments of type `refund` with `paid_at` in the period |
| **Net revenue** | Gross revenue − Refunds |
| **Expenses** | Σ non-deleted expenses with `spent_on` in the period |
| **Operating result** | Net revenue − Expenses — shown as an *operating result / profit indicator*, not accounting profit |
| **Outstanding receivables** | Σ positive `remaining_amount` of non-cancelled orders (point in time) |

Revenue (customer payments) and expenses are separate tables and are never
mixed. Online and manual orders count identically. All figures are computed
by the backend from stored records.

**Phase 10 — periods.** A period is a set of whole business days in
Asia/Tashkent: today, the calendar week (Monday … Sunday), month, quarter or
year containing a date, or a custom range of at most 366 days. The server
resolves the dates and the previous / next period; clients never do report
date arithmetic. Receivables and credits (money to refund) are point-in-time
figures, never bound to a period. Every report metric (formula, source,
statuses, timezone, rounding, permission) is listed in
`docs/architecture/FINANCE_ANALYTICS.md` §9.

## 16. Subscriptions (Platform Revenue Model)

- Factories subscribe to plans (e.g. STARTER/BUSINESS/PRO — names/prices
  configurable by Super Admin, never hard-coded).
- Plans gate features (employee limits, branch limits, advanced reports,
  exports, analytics, promotions, CRM, API access, storage) — as built in
  Phase 11, see below.
- On expiration: state becomes `EXPIRED`; data is never deleted. Access
  degrades per a configured grace/read-only policy — factory financial and
  order history is permanently preserved regardless of subscription state.
- Customer usage of the platform is free; factories pay the subscription.

Phase 11 rules (decisions D1–D11, `docs/architecture/SUBSCRIPTION_SAAS.md`):

- **Features** are a fixed catalogue in code, valued per plan in
  `subscription_plans.limits`: `analytics`, `exports`, `advanced_reports`
  (flags) and `max_employees` (limit). Branches, promotions, CRM, API access
  and storage get their gate with their module (none exists yet). Code
  checks features, never plan codes.
- **New factories** start on the plan the Super Admin picks — its trial, or
  for a plan without a trial the first paid term (payment recorded with
  the assignment). Factories that never had a plan are `none` and
  read-only until one is assigned; nothing is backfilled (D1).
- **Lifecycle**, decided from the dates on every request: trial / paid term
  → at its end a grace period of `SUBSCRIPTION_GRACE_DAYS` (default 7,
  `past_due`, everything still works) → `expired` (read-only). Cancelling at
  the period end skips the grace; an immediate cancel is read-only at once.
  A recorded payment renews by one billing interval: from the end of a
  running trial / term, otherwise from now (D2).
- **Read-only** (expired, cancelled, none): every read keeps working —
  history, reports, and analytics / exports if the plan lists them; every
  change is refused (403 `subscription_read_only`). Customers cannot place
  new app orders at a read-only factory (422 `factory_not_accepting_orders`)
  but keep viewing and cancelling their orders (D3, D10).
- **Advanced reports**: quarter, year and custom periods longer than 31 days
  on the dashboard and the report export (D5).
- **Employee limit**: non-deleted employees of any status count, the owner
  never; hard limit at creation (422 `plan_limit_reached`); a downgrade
  removes nobody; 0 = none, absent = unlimited (D4).
- **Exports**: Excel (`.xlsx`) of the payments journal, expenses
  and the report summary, from the same queries as the screens; needs the
  view permission and the `exports` feature (D6, D7).
- **Subscription payments** are manual (money that arrived outside the
  platform), recorded by the Super Admin, never collected in-app;
  `subscription.manage` stays unused on the organization side (D8).
- A refusal because of the plan or the subscription is 403 with a code; a
  limit is 422; never 402 (D9).

## 16a. Notifications (Phase 13)

Approved in `PHASE_13_NOTIFICATIONS_INTEGRATIONS.md` (D4–D9, D17–D19);
nothing outside this matrix is ever sent.

| Event | Recipients |
|---|---|
| New order placed in the customer app | the owner + active employees with `orders.view` |
| Customer confirmed / declined the final price, cancelled the order | the owner + active employees with `orders.view` |
| Order accepted, rejected, pickup, received, final price ready (measurement completed), washing, drying, ready, delivering, completed, cancelled by the factory | the order's customer (their app account) |
| Payment received (not refunds) | the order's customer |
| A district opened | the customers who asked to be told, once |
| Subscription ends in 7 days, in 1 day (trial or paid term; not when cancelled at the period end), expired, subscription payment recorded | the factory owner only |

- Recipients are always derived server-side from the order / factory.
  Walk-in customers (no app account) receive nothing. A blocked factory
  customer still hears about their existing orders.
- Suspended users, inactive or deleted employees, employees without
  `orders.view`, and all staff of a suspended or deleted factory receive
  nothing.
- Staff notifications carry only the order's identity (number, id, status):
  never the customer's name, phone or address. Customer notifications
  carry their own order's number, factory name, status, and — for the
  final price and payments only — the amount; the reason only for a
  rejection / cancellation. Internal notes never.
- Each event notifies each recipient once (idempotent), only after the
  change is committed; a rolled-back change notifies nobody.
- Reminders run hourly; each threshold is sent once per term end, a
  renewed term is reminded again; an expiry is announced once, within 48
  hours of being persisted.
- Texts are rendered from the type and parameters in the recipient's
  language: the customer's profile language, otherwise the language the
  device registered (uz default).
- Read state is per user on the server. Notifications are kept 12 months;
  device tokens are removed at logout / session end, when FCM reports them
  invalid, and after 60 days unused.

## 16b. Service Areas

`docs/architecture/SERVICE_AREAS.md`; decided by the owner.

- The Super Admin opens a region first, then each of its districts
  separately. Customers are served only where both are open.
- Each district has its own number of companies it should have before it
  opens (3; 5 for a region's centre). It is advice, not a lock.
- A company chooses the districts it drives to, in any region.
- A customer sees only companies serving their district. In a closed
  district they see none — never another place's companies — and can ask to
  be told when it opens.
- The server checks the district again when an app order is placed.
- Closing a district or region changes no order already placed.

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
- **Implemented:** one to five whole stars, no text, never changed or
  deleted afterwards. Only the order's own app customer may give them, also
  when the factory has blocked them since. The factory's `rating` (average
  and count) is public, `null` before the first review, never invented.

## 19. Audit Log

Logged (actor, action, entity, entity_id, before, after, IP where applicable,
timestamp) for at minimum: factory created, owner created, employee created,
price changed, order price changed, payment created, expense created,
subscription changed, user suspended, permission changed. Secrets/passwords
are never logged.

**Implemented (Phase 4):** `audit_logs` + `AuditLogger` for factory created /
profile / settings / working hours / logo / suspended / activated; owner
created / updated / suspended / activated / password reset; employee
created / updated / activated / deactivated / suspended / deleted /
password reset / access revoked / permissions changed; service created /
updated / (de)activated / reordered / price changed; factory customer
created / updated. Order, payment, expense and subscription entries are
added with their endpoints (Phases 6–11). Append-only; readable by the
owner and employees with `audit_log.view` for their own factory.

## 20. Security Invariants (repeated here because they are business rules, not
just technical ones)

- Never trust `role`, `factory_id`, `owner_id`, or `customer_id` from
  untrusted client input for authorization decisions — always re-derive from
  the authenticated session server-side.
- Never allow public registration to set `role=super_admin` or
  `role=factory_owner`.
- A discount, refund, or price edit must never produce a negative
  `final_total` or negative `remaining_amount`.
