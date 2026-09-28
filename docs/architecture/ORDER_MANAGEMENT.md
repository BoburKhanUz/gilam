# Order Management (Phase 7) — Design

The operational order lifecycle for customers, owners and employees, built
around the existing domain: the Phase 3 status machine and order model, the
Phase 5 customer records and the Phase 6 `PricingEngine` (the only place
money is computed). No second authorization system, no new permissions.

## 1. Audit: what existed before Phase 7

| Piece | State |
|---|---|
| `OrderStatus` | 12 statuses, transition table (BUSINESS_RULES §10), terminal: completed / cancelled / rejected |
| `ChangeOrderStatus` | locks the order, validates transition + conditions (pickup, final pricing before washing, delivery), stamps `completed_at` / `cancelled_at` + `cancellation_reason`, appends `order_status_histories` |
| `order_status_histories` | order, from, to, actor (`changed_by`), note, time — **no factory id, no metadata, append-only only by convention** |
| Order actions | `CreateOrder` (blocked customers refused, minimum snapshot), `AddOrderItem` (snapshot), `RecordMeasurement`, `FinalizeOrderPricing`, `SetOrderDiscount`, `RecordPayment` — all through `PricingEngine` (Phase 6) |
| Customer linking | `ManageFactoryCustomer::forPlatformCustomer` (verified-phone rule, Phase 5) |
| Order number | `GW-YYYY-NNNNNN` from the PostgreSQL sequence `order_number_seq`, unique index — concurrency-safe by construction (sequence values are never handed out twice) |
| API | customer order list + calculation, organization calculation + preview (Phase 5/6); **no order creation, editing or workflow endpoints** |
| Permissions | `orders.view/create/update/measure/status_update`, `payments.view/create`, `pricing.manage` (Phase 2) — sufficient; none added |

## 2. Conflicts and resolutions

| # | Phase 7 text | Existing state | Resolution |
|---|---|---|---|
| O1 | "Customer confirmation workflow if required by the existing specification" | BUSINESS_RULES §10: "MEASURING → CANCELLED, e.g. the customer declines the final price"; nothing records acceptance | **Final-price confirmation** is required before `MEASURING → WASHING`: the customer confirms in the app, or staff record it on the customer's behalf (phone / walk-in), audited either way. Declining = cancelling while in MEASURING. Not a new status (the lifecycle already has the waiting state MEASURING); stored as `final_confirmed_at/by`. *Decision to confirm* |
| O2 | "Which actor may perform which transition" | Deferred to Phase 7 (BUSINESS_RULES §10) | Actor matrix §4 |
| O3 | Status history must carry factory and metadata and be immutable | No `factory_id` / metadata; not DB-protected | Forward migration: `factory_id` (backfilled, composite FK to the order), `metadata` jsonb, trigger refusing UPDATE/DELETE |
| O4 | Cancellation "what happens to payments / credit" | A cancelled order kept `remaining_amount = estimate − paid` (money "due" on a dead order) | Cancelled / rejected orders owe nothing: generated `remaining_amount = 0` and `credit_amount = paid_amount` (money to refund, Phase 10). No payment is deleted |
| O5 | Completion prerequisites | READY → COMPLETED (no delivery) / DELIVERING → COMPLETED; final pricing required since WASHING | Completion does **not** require full payment: an unpaid remainder stays a receivable (BUSINESS_RULES §15 counts receivables of completed orders). Prerequisites §6 |
| O6 | Payment recording | Domain action only; plan lists "payment recording" in Phase 7 | Staff endpoint on top of `RecordPayment` (no redesign); refunds stay Phase 10 |
| O7 | Photo upload (IMPLEMENTATION_PLAN Phase 7) | `media` supports order items | **Deferred** — not in the Phase 7 instructions; no speculative feature |
| O8 | "customer_id" must be rejected, but staff must choose a customer | Orders reference the factory's own record | Staff send `factory_customer_id` (tenant-checked); `customer_id`, `user_id`, `factory_id` → 422. Staff never link app accounts (Phase 5) |
| O9 | Filter by "employee / assigned actor" | No assignment in the domain | Not supported (no assignment concept); `created_by` shown on the detail |
| O10 | Delivery lines vs. fulfilment flags | Any delivery-kind service could be added to any order | A `delivery`-kind line needs `pickup_required` or `delivery_required`; flags cannot be switched off while such lines exist |
| O11 | Item's service must belong to the order's factory | Only the composite FK (a 500) | Domain check first → 422 |
| O12 | FACTORY_MANAGEMENT F11: "revisit opaque identifiers for orders in Phase 7" | Integer order ids; sequential `GW-YYYY-NNNNNN` numbers | Kept: every order lookup is scoped (tenant route binding for staff, `forCustomer` for customers), so another factory's / customer's id is a 404 indistinguishable from a missing one (tested on every endpoint that takes an order id). Sequential ids reveal only approximate platform order volume; switching to opaque ids is a breaking API change best done before the mobile apps ship if the business wants it. *Decision to confirm* |

## 3. Status history

Every transition — including creation — appends one row: order, factory,
from, to, actor, time, note (reason), metadata (`actor_role`, and for
pricing-relevant moves the totals). PostgreSQL refuses any UPDATE or DELETE
on the table. Customers see status, time and the reason of a cancellation
or rejection; staff also see actors and all notes.

**Phase 8 addition:** final pricing also appends a `final_priced` event
(measuring → measuring, with the estimated and final totals) — the moment
the customer must confirm or decline; it feeds the customer's activity
feed (`GET customer/notifications`, CUSTOMER_MOBILE_APP.md §15).

## 4. Transition matrix (who / when)

Domain rule: `OrderStatus::allowedTransitions()` + `ChangeOrderStatus`
conditions; anything else → 422. Actor rule: enforced by the endpoint.

| From | To | Allowed by | Conditions |
|---|---|---|---|
| — | PENDING | customer (app), staff `orders.create` (manual) | active factory accepting orders (customer); customer record not blocked; ≥ 1 cleaning (`main`) item; fulfilment offered |
| PENDING | ACCEPTED | staff `orders.status_update` | — |
| PENDING | REJECTED | staff `orders.status_update` | reason required |
| PENDING | CANCELLED | customer (own), staff `orders.status_update` | reason required |
| ACCEPTED | PICKUP | staff | `pickup_required` |
| ACCEPTED | RECEIVED | staff | not `pickup_required` |
| ACCEPTED | CANCELLED | customer (own), staff | reason required (nothing collected yet) |
| PICKUP | RECEIVED | staff | — |
| PICKUP / RECEIVED | CANCELLED | staff | reason required |
| RECEIVED | MEASURING | staff | — |
| MEASURING | WASHING | staff | finally priced **and** final price confirmed (O1) |
| MEASURING | CANCELLED | staff; customer only after final pricing and before confirming (= declining the price) | reason required |
| WASHING → DRYING → READY | | staff | — |
| READY | DELIVERING | staff | `delivery_required` |
| READY | COMPLETED | staff | not `delivery_required` |
| DELIVERING | COMPLETED | staff | — |
| COMPLETED / CANCELLED / REJECTED | — | nobody | terminal; never reopened |

Non-status workflow actions: record measurement and finalize pricing
(`orders.measure`, MEASURING only); confirm final price (customer, or staff
`orders.status_update`, MEASURING + finally priced, once).

## 5. Editability matrix

| What | Who | Allowed while |
|---|---|---|
| items: add / remove | staff `orders.update` | PENDING … MEASURING, not finally priced; the last cleaning item cannot be removed |
| item estimate (sides / quantity) | staff `orders.update` | PENDING, ACCEPTED (after that only measurements) |
| final measurement | staff `orders.measure` | MEASURING, not finally priced |
| discount | staff `orders.update` + `pricing.manage` | not finally priced |
| `pickup_required`, pickup address | staff `orders.update` | PENDING, ACCEPTED |
| `delivery_required` | staff `orders.update` | PENDING, ACCEPTED |
| delivery address | staff `orders.update` | not DELIVERING and not terminal |
| customer (manual orders only) | staff `orders.update` | PENDING, ACCEPTED |
| `internal_note` | staff `orders.update` | always (audited; non-financial) |
| `customer_note` | the creator, at creation | never edited afterwards |
| money, prices, status, number, payments, factory | nobody directly | computed / workflow-only; client fields → 422 |

Once finally priced, PostgreSQL (Phase 6 triggers) freezes the estimate,
final totals, discount and item snapshots/measurements.

## 6. Cancellation, rejection, completion

- **Reject** (staff, PENDING, reason) and **cancel** (§4, reason) set
  `cancelled_at` + `cancellation_reason`, append history, audit. Terminal:
  never reopened (a new order is created instead).
- **Payments on cancellation:** nothing is deleted; the order owes nothing
  (`remaining_amount = 0`) and everything paid becomes `credit_amount`,
  settled by a refund (Phase 10: `POST organization/orders/{order}/refunds`,
  `payments.create`, at most the credit; `staff_actions.refund.max_amount`
  shows it). No further payments can be recorded.
- **Completion prerequisites:** reached only through READY (or
  DELIVERING when delivered), hence always finally priced and confirmed;
  full payment is **not** required (receivable stays visible; O5).

## 7. Creation

- **Customer:** `POST customer/factories/{factory}/orders` — factory from
  the path (active, accepting orders; else 404 / 422), items as in the
  Phase 6 estimate (the factory's active, priced services), pickup /
  delivery flags with the customer's **own** address ids (snapshotted),
  optional `customer_note`. The factory record comes from
  `forPlatformCustomer` (verified-phone rule); a blocked record → 422.
- **Staff:** `POST organization/orders` — `factory_customer_id` of the
  tenant (walk-in or registered), items, flags + address objects
  (snapshotted), notes. Walk-ins are never merged with app accounts.
- Everything in one transaction; every amount from `PricingEngine`;
  `order.created` audited; first history row written.

## 8. Endpoints

Customer (`role:customer`, own orders only, others → 404):
`POST customer/factories/{factory}/orders`, `GET customer/orders/{order}`,
`POST customer/orders/{order}/cancel`, `POST customer/orders/{order}/confirm-final`
(+ Phase 5/6 list and calculation).

Organization (tenant; permission per row of §4/§5):
`GET|POST organization/orders`, `GET|PATCH organization/orders/{order}`,
`POST organization/orders/{order}/items`, `PATCH|DELETE organization/orders/{order}/items/{item}`,
`PUT organization/orders/{order}/discount`,
`POST organization/orders/{order}/items/{item}/measurement`,
`POST organization/orders/{order}/finalize`,
`POST organization/orders/{order}/confirm-final`,
`POST organization/orders/{order}/accept|reject|cancel`,
`POST organization/orders/{order}/status`,
`GET|POST organization/orders/{order}/payments`.

Super Admin: no order endpoints (same as customer data, Phase 5).

## 9. Lists, filters, search

`GET organization/orders`: paginated (1–100, default 20), newest first
with id tie-break. Filters: `status` (one or many), `factory_customer_id`,
`order_number`, `from` / `to` (business-timezone dates), `payment_state`
(`unpaid`, `partially_paid`, `paid`, `overpaid`), `balance=outstanding`,
`service_id`, `source`, `search` (order number, customer name, phone
digits). All in SQL: `(factory_id, status)`, `(factory_id, created_at)`,
the Phase 5 customer trigram index and a new trigram index on
`order_number`.

## 10. Audit

`order.created`, `order.updated` (fulfilment, addresses, customer, notes —
field names and old/new for non-private fields), `order.item_added`,
`order.item_updated`, `order.item_removed`, `order.measurement_recorded`,
`order.final_priced`, `order.final_confirmed`, `order.discount_changed`,
`order.status_changed` (incl. accepted / rejected / cancelled with reason),
`payment.recorded`.

## 11. Verification (Phase 7 gate)

- **Tests:** `backend/tests/Feature/Orders/*` (42 tests): customer placement
  (mass assignment, services, measurements, fulfilment, blocked / paused /
  suspended factory, minimum order, rate limit), customer view / cancel /
  confirm / decline, the full staff lifecycle with least-privilege
  employees, reasons and terminal states, items and locks, discounts,
  editability matrix, payments and credit, list filters / search /
  pagination with constant query counts (list and detail), cross-factory
  and cross-customer isolation (every order endpoint), suspended factory,
  database integrity (append-only history, consistency checks, cancel
  semantics, order numbers) and domain guards independent of the HTTP
  layer.
- **Mutation testing:** 37 / 37 caught (tenant and customer scoping,
  permission middleware, transition / reason / confirmation / cancel-window
  rules, editability locks, client-controlled fields, service ownership,
  history and audit writes, suspended factory, pagination, N+1, internal
  note and history note exposure, delivery lines, rate limit, append-only
  model guard and trigger, cancelled-orders generated columns).
  One **equivalent** mutant, documented rather than counted: removing
  `RecordPayment`'s explicit "no payments on cancelled / rejected orders"
  check changes nothing observable, because such an order's generated
  `remaining_amount` is 0 and the "not more than the remaining amount" rule
  already refuses every positive payment. The explicit check stays as
  defence in depth with a clearer message.
- **Live (nginx, development database):** customer order GW-2026-000003
  estimated 123,200 → measured 3.60 × 2.20 → final 130,040 (+6,840) →
  customer confirmation → washing … delivering → paid 100,000 + 30,040 →
  completed (10 history rows, actor roles recorded); pickup refused for a
  delivery-only order; washing refused before confirmation; overpayment,
  client money fields, invalid jumps, short reasons → 422; customer
  cancellation (payable 0); manual walk-in order rejected with reason and
  never reopened; other factory → 404; suspended factory → 403 / 404;
  audit entries for every mutation; history UPDATE / DELETE refused by
  PostgreSQL.
