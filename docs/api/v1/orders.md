# Orders (v1)

Order creation, workflow, measurements, final-price confirmation and
payments. Design, actor and editability matrices:
`docs/architecture/ORDER_MANAGEMENT.md`. Schemas: `OrderDetail`,
`OrderListItem`, `OrderItem`, `OrderHistoryEntry` in
[../openapi.yaml](../openapi.yaml). Money is whole UZS (integers); every
amount is computed by the server's pricing engine
([pricing.md](pricing.md)).

**Server-controlled fields.** `status`, `order_number`, `source`, prices,
amounts, totals, `paid_amount`, `remaining_amount`, `credit_amount`,
`final_*`, `created_by`, `factory_id`, `customer_id`, `user_id` … are
never accepted from a client: sending one is **422**, never silently
ignored.

**Lifecycle.**

```
pending ─accept→ accepted ─(pickup)→ pickup → received → measuring
   │                │                                     │  record measurements, finalize,
   └reject          └cancel                               │  confirm final price (customer / staff)
                                                          └→ washing → drying → ready ─(delivery)→ delivering → completed
                                                                                   └(no delivery)──────────────→ completed
cancel: pending, accepted, pickup, received, measuring (reason required; terminal)
```

- Washing needs the final price **and** its confirmation (by the customer
  in the app, or by staff on the customer's behalf; recorded in the
  history).
- Reject / cancel always need a reason (3–500 chars). Cancelled and
  rejected orders owe nothing (`payable_total = remaining_amount = 0`);
  anything paid becomes `credit_amount` (refund: Phase 10).
- Completion does not require full payment (the remainder stays a
  receivable).
- Every transition appends an immutable history row (the database refuses
  UPDATE / DELETE) and is audited.

**Customer vs staff view.** Customers never see `internal_note`, the
customer record, actors (`changed_by`, `measured_by`, `created_by`), item
notes, or operational history notes — only the reason of a cancellation
or rejection.

## POST /api/v1/customer/factories/{factory}/orders

**Idempotent** (Phase 15): send an `Idempotency-Key` header and reuse it on
retries — see [README › Idempotent writes](../README.md#idempotent-writes-phase-15).

CUSTOMER only; rate limit `customer-orders` (10/min per customer).

```json
{ "items": [ { "service_id": 7, "length": "3.50", "width": "2.10" }, { "service_id": 9 } ],
  "pickup_required": true, "pickup_address_id": 3,
  "delivery_required": true, "delivery_address_id": 3,
  "customer_note": "Please call first" }
```

The factory must be active (else 404) and accepting orders (else 422).
The customer's record at the factory is found or created (verified-phone
rule, Phase 5); a blocked record → 422 with `"code": "customer_blocked"`; a
factory that paused new orders → 422 with `"code":
"factory_not_accepting_orders"`. Items: the factory's active,
priced services; ≥ 1 cleaning (`main`) item; a delivery-kind line needs
pickup or delivery; the factory's minimum order applies. Addresses are
the customer's **own** saved address ids, snapshotted onto the order.
`factory_customer_id`, `internal_note`, address objects, discounts → 422.
**201** `data.order` (customer view), status `pending`, source `app`.

## GET /api/v1/customer/orders/{order}

CUSTOMER only. One of my orders (customer view): items with estimate and
final measurements, totals, `difference`, `payment`, history,
`awaiting_final_confirmation`, the factory's public `phone`, and
`customer_actions` (Phase 8) — what the customer may do now, decided by
the server's workflow rules:

```json
"customer_actions": { "can_cancel": true, "cancel_declines_final_price": true, "can_confirm_final": true, "can_review": false }
```

`review` is the customer's stars (`{ "rating": 5, "created_at": … }`) or
`null`; staff see it on the order as well.

Clients show the cancel / confirm / review buttons from these flags instead of
re-implementing the rules. Another customer's order or a walk-in order →
**404**.

## POST /api/v1/customer/orders/{order}/cancel

CUSTOMER only. Body `{ "reason": "Changed my mind" }` (required, 3–500).
Allowed while `pending` or `accepted`, or while `measuring` once finally
priced and not yet confirmed — that is **declining the final price**
(history event `final_price_declined`). Otherwise 422 ("contact the
factory"). **200** `data.order`.

## POST /api/v1/customer/orders/{order}/confirm-final

CUSTOMER only. Confirms the final price: order `measuring`, finally
priced, not yet confirmed (else 422). History event
`final_price_confirmed`; audited. Unlocks washing. **200** `data.order`.

## POST /api/v1/customer/orders/{order}/review

CUSTOMER only. Body `{ "rating": 5 }` (required, whole number 1–5): the
stars for one of my **completed** orders (else 422). One review per order,
never changed afterwards: a second one → 422 with
`"code": "order_already_reviewed"`. The factory's public `rating` counts it
at once. **201** `data.order` with `review`.

## GET /api/v1/organization/orders

`orders.view`. Paginated (`per_page` 1–100, default 20), newest first.
Filters (combined with AND): `status` (one or comma-separated),
`factory_customer_id`, `order_number` (exact, case-insensitive), `from` /
`to` (business-timezone dates, inclusive), `payment_state` (`unpaid`,
`partially_paid`, `paid`, `overpaid`), `balance=outstanding`,
`service_id`, `source` (`app` | `manual`), `attention` (a work-queue
category, below), `search` (order number, customer name, phone digits).
Invalid filter values → 422.
**200** `data.items[]` (`OrderListItem`: number, status, customer, totals,
paid / remaining / credit, `payment_state` — `null` for a cancelled or
rejected order nothing was paid on, which the `paid` filter leaves out
(FINAL_SYSTEM_CHECK.md C7) —, `finally_priced`,
`awaiting_final_confirmation`, `items_count`) + `meta.pagination`. Query
count is independent of the page size.

## GET /api/v1/organization/orders/summary

`orders.view` (Phase 9). Operational counts of the caller's factory — no
money, so staff without `reports.view` get a work queue. A constant number
of queries.

```json
{ "summary": {
  "by_status": { "pending": 2, "accepted": 1, "rejected": 0, "pickup": 0, "received": 1, "measuring": 3,
                 "washing": 1, "drying": 0, "ready": 2, "delivering": 0, "completed": 9, "cancelled": 1 },
  "attention": { "needs_acceptance": 2, "needs_measurement": 2, "awaiting_customer_confirmation": 1,
                 "ready_to_wash": 0, "ready_for_delivery": 1, "ready_for_collection": 1, "outstanding_balance": 3 } } }
```

Attention categories — one definition, shared with the list's
`?attention=` filter (`App\Domain\Orders\OrderAttention`):

| Category | Orders |
|---|---|
| `needs_acceptance` | pending |
| `needs_measurement` | received, or measuring and not finally priced |
| `awaiting_customer_confirmation` | measuring, finally priced, not confirmed |
| `ready_to_wash` | measuring, finally priced and confirmed |
| `ready_for_delivery` | ready, delivery required |
| `ready_for_collection` | ready, no delivery |
| `outstanding_balance` | ready, delivering or completed with `remaining_amount` > 0 |

## POST /api/v1/organization/orders

**Idempotent** (Phase 15): send an `Idempotency-Key` header and reuse it on
retries — see [README › Idempotent writes](../README.md#idempotent-writes-phase-15).

`orders.create`. A manual order (walk-in or registered customer record
of this factory).

```json
{ "factory_customer_id": 41,
  "items": [ { "service_id": 7, "length": "3.50", "width": "2.10" }, { "service_id": 9 }, { "service_id": 10 } ],
  "delivery_required": true,
  "delivery_address": { "address_line": "Chilonzor 9, 14", "latitude": 41.28, "longitude": 69.2, "contact_phone": "+998 90 111 22 33" },
  "internal_note": "Called at 10:00" }
```

`factory_customer_id` must be a non-deleted record of the caller's
factory (another factory's → 422); blocked → 422. Addresses are objects
(snapshotted; phone normalized to E.164) and required for requested legs.
**201** `data.order` (staff view), source `manual`.

## GET /api/v1/organization/orders/{order}

`orders.view`. Staff view: everything in the customer view plus
`customer`, `internal_note`, `created_by`, actors and all history notes,
`allowed_transitions` (the raw state machine) and `staff_actions`
(Phase 9). Another factory's order → 404.

`staff_actions` — what **the signed-in member** may do now: each action's
own workflow conditions combined with their permissions
(`App\Domain\Orders\StaffActions`). A UI hint; the endpoints still
enforce everything. Tested equal to what each endpoint accepts, in every
state and for partial permission sets.

```json
"staff_actions": { "accept": false, "reject": false, "cancel": true, "advance_to": ["washing"],
  "confirm_final": false, "measure": false, "finalize": false, "edit_items": false, "edit_estimates": false,
  "update_details": true, "discount": false, "record_payment": true }
```

| Key | True when |
|---|---|
| `accept` / `reject` | pending + `orders.status_update` |
| `cancel` | the state machine allows cancelling + `orders.status_update` |
| `advance_to` | progress statuses allowed now, conditions included (pickup first, final price + confirmation before washing, delivery first) + `orders.status_update` |
| `confirm_final` | awaiting the customer's confirmation + `orders.status_update` |
| `measure` | measuring, not finally priced + `orders.measure` |
| `finalize` | as `measure`, and every non-fixed item measured |
| `edit_items` | open, not finally priced + `orders.update` |
| `edit_estimates` | pending or accepted + `orders.update` |
| `update_details` | `orders.update` (internal note always; fulfilment fields have their own status rules) |
| `discount` | not finally priced + `orders.update` + `pricing.manage` |
| `record_payment` | not cancelled / rejected, money owed + `payments.create` |

## PATCH /api/v1/organization/orders/{order}

`orders.update`. Any of `pickup_required`, `delivery_required`,
`pickup_address`, `delivery_address`, `factory_customer_id`,
`internal_note`.

| Field | Allowed while |
|---|---|
| `pickup_required`, `delivery_required`, pickup address | pending, accepted (the factory must offer the leg; cannot switch both off while a delivery charge line exists) |
| delivery address | until `delivering` |
| `factory_customer_id` | manual orders only, pending / accepted, non-blocked record of this factory |
| `internal_note` | always |

`customer_note`, items, money, status → 422. Audited as `order.updated`.

## PUT /api/v1/organization/orders/{order}/discount

`orders.update` **and** `pricing.manage`. `{ "discount_type": "percent",
"discount_value": 1000 }` (basis points) or `fixed` (whole UZS ≤ cleaning
+ extras, else 422); `{ "discount_type": null }` clears. Only before final
pricing. Audited.

## POST /api/v1/organization/orders/{order}/items

`orders.update`. `{ "service_id": 12, "quantity": "2" }` (+ `length` /
`width`, optional `parent_item_id` of a cleaning item of this order).
Before final pricing, open orders only; this factory's active, priced
service; a delivery-kind line needs pickup or delivery. Price snapshotted;
totals recalculated. **201** `data.order`.

## PATCH /api/v1/organization/orders/{order}/items/{item}

`orders.update`. New estimated measurement (`length` + `width`, or
`quantity`) while the order is `pending` or `accepted`; the price
snapshot is kept. An item of another order → 404.

## DELETE /api/v1/organization/orders/{order}/items/{item}

`orders.update`. Removes the item and its extras; before final pricing,
open orders only. The last cleaning item cannot be removed (cancel the
order instead) → 422.

## POST /api/v1/organization/orders/{order}/items/{item}/measurement

`orders.measure`. The final measurement while `measuring` and before
final pricing: `{ "length": "3.60", "width": "2.20" }` (or `quantity`).

## POST /api/v1/organization/orders/{order}/finalize

`orders.measure`. Fixes the final price from the measurements (every
measurable item measured, else 422). The database then freezes the
figures. A `final_priced` history event (measuring → measuring, with the
totals) is written — the customer's "final price ready" moment (Phase 8). **200** `data.order` with `final`, `difference`,
`awaiting_final_confirmation: true`.

## POST /api/v1/organization/orders/{order}/confirm-final

`orders.status_update`. Records the customer's confirmation on their
behalf (phone / walk-in); history metadata `on_behalf_of_customer: true`.
Same conditions as the customer endpoint.

## POST /api/v1/organization/orders/{order}/accept

`orders.status_update`. `pending → accepted`; otherwise 422.

## POST /api/v1/organization/orders/{order}/reject

`orders.status_update`. `{ "reason": "Fully booked" }` (required).
`pending → rejected` only.

## POST /api/v1/organization/orders/{order}/cancel

`orders.status_update`. `{ "reason": "Customer unreachable" }`
(required). From `pending`, `accepted`, `pickup`, `received` or
`measuring`.

## POST /api/v1/organization/orders/{order}/status

`orders.status_update`. `{ "status": "received", "note": "internal" }` —
progress statuses only (`pickup`, `received`, `measuring`, `washing`,
`drying`, `ready`, `delivering`, `completed`); accept / reject / cancel
have their own endpoints (422 here). Conditions: `pickup` only with
pickup; `received` from accepted only without pickup; `washing` needs
final price + confirmation; `delivering` only with delivery; `ready →
completed` only without delivery. Invalid jumps → 422.

## GET /api/v1/organization/orders/{order}/payments

`payments.view`. **200** `data.payments[]`.

## POST /api/v1/organization/orders/{order}/payments

**Idempotent** (Phase 15): send an `Idempotency-Key` header and reuse it on
retries — see [README › Idempotent writes](../README.md#idempotent-writes-phase-15).

`payments.create`. `{ "amount": 50000, "method": "card", "reference":
"POS-1", "notes": null }` — whole UZS, 1 … remaining amount; methods
`cash`, `card`, `bank_transfer`, `online`. Not on cancelled / rejected
orders. `status`, `type` → 422. **201** `data.payment` + `data.order`.
Audited as `payment.recorded`. Refunds: below.

## POST /api/v1/organization/orders/{order}/refunds

`payments.create` (Phase 10). Pays back the order's **credit** — money paid
beyond what the order is worth (cancelled / rejected orders are worth 0).
`{ "amount": 100000, "method": "cash", "reference": null, "notes": null }` —
whole soʻm, 1 … `credit_amount`; methods `cash`, `card`, `bank_transfer`,
`online`. The order row is locked and the credit re-read in the same
transaction, so concurrent refunds can never exceed it. **201**
`data.payment` (a completed `type: refund` row, `paid_at` now) +
`data.order` (paid / credit / payment state recomputed). Refusals: **422**
`code: no_credit` (nothing to refund), `code: refund_exceeds_credit`;
`order_id`, `type`, `status`, `paid_at`, `factory_id` → 422. Audited as
`payment.refunded` with `order_id`, `amount`, `method`, `credit_before`,
`credit_after`. Payment rows are never changed or deleted; a mistaken
payment is not voided (deferred). The staff order detail shows
`staff_actions.refund: { "max_amount": 37020 }` only while a refund is
possible for the caller — the maximum comes from the server.
