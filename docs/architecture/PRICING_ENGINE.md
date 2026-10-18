# Pricing & Calculation Engine (Phase 6) — Design

The financial calculation core. Everything here is integer UZS, deterministic,
factory-scoped and reproducible from stored snapshots.

## 1. Audit: what existed before Phase 6

| Piece | State before Phase 6 |
|---|---|
| `App\Support\Decimal` | exact decimal ↔ scaled integer; half-up integer division; overflow-checked multiply (Phase 3) |
| `App\Domain\Orders\OrderCalculator` | area, line amount, discount, totals (Phase 3) — the only arithmetic |
| `service_prices` | append-only history, one open row per service (partial unique index), `effective_to >= effective_from` (same-second changes allowed, ordered by id) |
| `order_items` | snapshot of service name, kind, pricing unit, `unit_price`, `service_price_id`; estimated and final measurement/amount side by side; CHECKs for area and `amount = round(quantity × unit_price)` |
| `orders` | `estimated_*` and `final_*` totals, discount type/value, `paid_amount`, generated `remaining_amount` (could be negative) |
| Actions | `AddOrderItem`, `RecordMeasurement`, `FinalizeOrderPricing`, `SetOrderDiscount`, `RecalculateOrderTotals`, `ChangeServicePrice`, `RecordPayment` |
| Factory setting | `factories.minimum_order_amount` (Phase 4) — stored, **never applied** |
| API | price history endpoints (Phase 4); no estimate/calculation endpoints |

## 2. Conflicts and resolutions

| # | Phase 6 text | Existing state | Resolution |
|---|---|---|---|
| E1 | Minimum order must be applied; representation to document | Setting exists, deferred to Phase 6 (DATABASE_DESIGN §14) | **Top-up rule** (§6), per-factory amount (0 = off), **snapshotted on the order** so later setting changes never alter existing orders; stored as `*_minimum_adjustment` |
| E2 | Overpayment: remaining must not be negative; explicit credit | `remaining_amount` generated, negative = owed back (BUSINESS_RULES §13, Phase 3 decision) | Newer explicit requirement wins: `remaining_amount = max(payable − paid, 0)` and new generated `credit_amount = max(paid − payable, 0)`. Finalization is still never blocked by a prepayment (Phase 3 decision kept) |
| E3 | "Discount one UZS above eligible amount must fail" | Fixed discount silently capped at the eligible base | Setting or previewing a fixed discount above the current eligible base → **422**. The calculator cap stays as a safety net for one case only: a valid discount whose base later shrinks at final measurement — the applied discount is then capped (total ≥ 0) and flagged `discount_capped` |
| E4 | Delivery via `"delivery": true`; pickup charges | Delivery (and any pickup fee) is a priced service of kind `delivery` | Delivery/pickup fees are **service lines of kind `delivery`** chosen by id (a factory may have several). Never discounted, never counted toward the minimum order |
| E5 | `factory_id` in the estimate request body | Public data is addressed by path (`factories/{factory}`) | Estimate is `POST factories/{factory}/estimate`; the factory comes from the path and only its **active, priced** services are accepted; any `factory_id`, price or total in the body → 422 |
| E6 | `discount_code` in the estimate | Promotions are a later phase | Not supported yet: `discount_code` → 422 "promotions are not available". Customer estimates carry no discount |
| E7 | "Snapshot immutable" / "historical calculations immutable" | Enforced in PHP only | Also enforced by **PostgreSQL triggers** (§9) |
| E8 | Concurrent price changes | Unique open-row index prevents overlap but a race surfaced as a 500 | `ChangeServicePrice` now **locks the service row** first: concurrent changes are serialized and both succeed in order |
| E9 | Historical price lookup `effective_from <= t AND (effective_to IS NULL OR effective_to > t)` | Only "current" lookup | `PriceResolver::at()` with that rule (latest id wins; zero-length same-second rows never match) — exposed as `GET …/prices?at=` |
| E10 | Zero / huge measurements | `length = 0` reached the DB check (500); no upper bounds | Domain refuses zero and bounds sizes (§5); malformed numbers become 422, never 500 |

## 3. Architecture — one canonical engine

```
OrderCalculator            arithmetic primitives + THE totals formula (unchanged API, now with minimum order)
PricingEngine              lines → CalculationResult (per-line amounts, totals, breakdown)
PriceResolver              effective prices, resolved once per calculation (current or as-of)
QuoteCalculator            request items → PricingLines (factory-scoped, active, priced services) → PricingEngine
OrderCalculation           an order's stored snapshots → estimate result, final result (or preview), difference, payments
```

`RecalculateOrderTotals` (estimate) and `FinalizeOrderPricing` (final) now
compute through `PricingEngine`; the public estimate, the staff preview and
the order calculation views use the same engine. No controller, request,
model or client computes money.

## 4. Formulas

```
quantity  sqm:   length × width   (2-decimal sides → exact 4-decimal area)   or a given area (≤ 4 decimals)
          piece: whole number ≥ 1
          fixed: 1
amount    = round_half_up(quantity × unit_price)                  whole UZS
subtotal            = Σ amount of `main` lines
additional_total    = Σ amount of `additional` lines
delivery_total      = Σ amount of `delivery` lines
discount            = fixed: min(value, subtotal + additional_total)        (value > base is refused when set)
                      percent (basis points): round_half_up((subtotal + additional_total) × bp / 10 000)
service_charge      = subtotal + additional_total − discount
minimum_adjustment  = max(0, minimum_order_amount − service_charge)   if the order has ≥ 1 main/additional line, else 0
total               = subtotal + additional_total + delivery_total − discount + minimum_adjustment      ≥ 0
```

Rounding: half up on the exact scaled integer (`0.0002 m² × 12,500 = 2.5 → 3`),
identical to PostgreSQL `round(numeric)` used by the CHECK constraints.

Worked examples (all automated tests):

| Case | Result |
|---|---|
| 3.50 × 2.10 = 7.35 m² × 12,000 + disinfection 20,000 + delivery 15,000 | 88,200 + 20,000 + 15,000 = **123,200** |
| final 3.60 × 2.20 = 7.92 m² × 12,000 + 20,000 + 15,000 | **130,040**, difference **+6,840** |
| 3.15 × 4.10 = 12.915 m² × 12,000 + 20,000 + 15,000 | 154,980 → **189,980** |
| cleaning 100,000 + extras 20,000 + delivery 15,000, 10 % | discount 12,000 → **123,000** (not 121,500) |
| minimum 100,000, services 75,000, delivery 15,000 | adjustment 25,000 → **115,000** |

## 5. Measurement rules (domain, shared by every entry point)

| Unit | Input | Bounds |
|---|---|---|
| sqm | `length` + `width` (≤ 2 decimals each) **or** `quantity` = area (≤ 4 decimals) | each side 0.01 – 100.00 m; area 0.0001 – 10,000 m² |
| piece | `quantity` whole | 1 – 10,000 |
| fixed | nothing (quantity is 1) | — |

Zero, negative, malformed or over-precise values are refused (422), never
rounded silently. Clients should send decimals as strings (`"3.50"`); JSON
numbers are accepted and converted without binary-float drift.

## 6. Minimum order (E1)

- **Base compared:** the service charge = cleaning (`main`) + extras
  (`additional`) − discount. **Delivery does not count** (it is a separate
  fee) and is added after the top-up.
- **Representation:** a separate figure `minimum_order_adjustment` in every
  breakdown and on the order (`estimated_minimum_adjustment`,
  `final_minimum_adjustment`), plus the order's snapshot
  `minimum_order_amount` — the customer sees "minimum order 100,000:
  +25,000". Nothing is hidden inside line amounts.
- **Configuration:** `factories.minimum_order_amount` per factory, 0 = no
  minimum (Phase 4 setting, audited). The value is copied to the order at
  creation; later changes affect only new orders and new quotes.
- An order with only delivery lines (or no lines) gets no adjustment.
- The database enforces: adjustment ≥ 0, and when > 0 the service charge
  plus adjustment equals the snapshotted minimum.

## 7. Estimate vs final

- **Estimate** — from the customer's measurements (quote endpoint, or the
  order's `estimated_*` columns). Advisory; never an invoice.
- **Final** — from the factory's measurements on the same order items and the
  same price snapshots (`final_*`). Written once by `FinalizeOrderPricing`.
- Both are kept; after final pricing **neither can change** (trigger).
- The order calculation view returns `estimate`, `final` (or `null`) and
  `difference` (final − estimate per total and per line, signed integers).
- Staff can **preview** the final calculation with measurements they are
  about to record (nothing is stored); each line says where its measurement
  came from: `given`, `recorded`, `estimate` or `fixed`.

## 8. Payments, remaining and credit (E2)

```
payable   = final_total ?? estimated_total
paid      = paid_amount (Σ completed payments − Σ completed refunds, ≥ 0)
remaining = max(payable − paid, 0)          generated column
credit    = max(paid − payable, 0)          generated column (owed to the customer)
state     = unpaid (paid = 0, payable > 0) | partially_paid | paid (remaining = 0, credit = 0) | overpaid (credit > 0)
            | none (null): a cancelled or rejected order nothing was paid on (FINAL_SYSTEM_CHECK.md C7)
```

Examples: payable 80,000 / paid 100,000 → remaining 0, credit 20,000,
`overpaid`; 189,980 / 189,980 → 0 / 0 `paid`; 189,980 / 100,000 → 89,980 /
0 `partially_paid`. A credit is settled with a refund (Phase 10); payments
above the remaining amount are still refused.

## 9. Snapshots and immutability (E7)

- An order item's snapshot columns (`service_id`, `service_price_id`,
  `service_name`, `kind`, `pricing_unit`, `unit_price`) can never be updated
  — PostgreSQL trigger `order_items_snapshot_immutable` and a model guard.
- Once an order is finally priced (`final_priced_at` set), its estimate,
  final totals, discount and minimum snapshot can never be updated —
  trigger `orders_calculation_immutable`. The order's `minimum_order_amount`
  snapshot can never change at all.
- Price history rows are never updated except closing the open period, and
  never deleted (Phase 3).
- Deactivating a service or changing its price never touches existing
  orders; new quotes refuse inactive or unpriced services.

## 10. Price history and concurrency (E8, E9)

- `ChangeServicePrice`: in one transaction, `SELECT … FOR UPDATE` on the
  service row, close the open price row (`effective_to = now`), open the new
  one. Two admins changing the same price are serialized; the second change
  closes the first's row. Several changes in the same second produce
  zero-length periods ordered by id (no timestamp uniqueness).
- As-of lookup: `effective_from <= t AND (effective_to IS NULL OR
  effective_to > t)`, latest id first.
- A calculation resolves every price it needs **once, at its start**, in one
  query — a concurrent price change cannot mix two price states into one
  result.

## 11. API

| Endpoint | Who | Stores |
|---|---|---|
| `POST factories/{factory}/estimate` | public (throttled 30/min) | nothing |
| `POST organization/pricing/preview` | `pricing.view` | nothing |
| `GET organization/orders/{order}/calculation` | `orders.view` | nothing |
| `POST organization/orders/{order}/calculation/preview` | `orders.view` | nothing |
| `GET customer/orders/{order}/calculation` | the order's customer | nothing |
| `GET organization/services/{service}/prices?at=` | `pricing.view` | nothing (adds `effective_price`) |

Request bodies carry **only** service ids, measurements and (staff only) a
discount; any `unit_price`, `amount`, `total`, `price`, `factory_id` … is
refused with 422. Suspended factories: public estimate 404, organization
403 (Phase 4 rule). Another factory's service in a body → 422; another
factory's order in a path → 404.

Breakdown format (`CalculationResult::toArray()`, same everywhere):

```json
{ "lines": [ { "service_id": 7, "service_name": "Gilam yuvish", "kind": "main", "pricing_unit": "sqm",
               "length": "3.50", "width": "2.10", "quantity": "7.3500", "unit_price": 12000, "amount": 88200 } ],
  "subtotal": 88200, "additional_total": 20000, "delivery_total": 15000,
  "discount": 0, "discount_capped": false,
  "minimum_order_amount": 0, "minimum_order_adjustment": 0, "total": 123200 }
```

Amounts are integers (UZS); quantities and sides are decimal strings.
Clients format for display.

## 12. Audit

Price changes (`service.price_changed`, Phase 4), minimum order
(`factory.settings_updated`, Phase 4), and new: `order.discount_changed`,
`order.final_priced` (with estimated and final totals).

## 13. Verification (Phase 6)

- 70 new tests: `tests/Unit/Pricing` 31 (measurement rules incl. 18
  invalid cases, engine arithmetic, rounding, discounts, minimum order,
  payment state, determinism), `tests/Feature/Pricing` 38 (estimate vs
  final, stored = engine, minimum snapshot, capped discount, audit,
  overpayment / credit, price history + as-of + same-second changes, a
  two-connection concurrency test, DB immutability and formula checks,
  public estimate, staff preview, order calculation for staff and
  customer), plus a customer order-IDOR sweep. The Phase 4 organization
  sweeps (zero-permission employee, suspended factory, foreign ids, no
  token) and the Phase 5 customer sweeps cover the new routes automatically.
- Mutation check: 27/27 caught — area formula, rounding, subtotal,
  delivery, discount base, discount eligibility, minimum order (ignored,
  counting delivery, not snapshotted), price snapshot, current-price
  lookup, as-of boundary, tenant scope of quotes, inactive services,
  overpayment columns, payment state, final overwriting the estimate,
  estimate view from final data, price-change serialization, snapshot
  trigger, client-sent prices, zero measurement, suspended-factory estimate,
  customer order scoping, delivery acceptance, minimum snapshot at
  creation, JSON float handling. One further mutant (dropping the
  `effective_to` bound of the as-of lookup) is **equivalent**: periods are
  contiguous by construction, so the latest period starting at or before
  `t` is always the one in effect.
- Found while building: `migrate:fresh` does not drop PL/pgSQL functions,
  so trigger functions use `CREATE OR REPLACE`.

