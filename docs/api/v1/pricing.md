# Pricing & calculations (v1)

The server computes every amount; clients send only service ids and
measurements (and, for staff previews, a discount). Any `unit_price`,
`price`, `amount`, `total`, `subtotal`, `discount`, `factory_id` … in a
request is refused with **422**. Design, formulas and rules:
`docs/architecture/PRICING_ENGINE.md`. Schemas: `CalculationBreakdown`,
`OrderCalculation` in [../openapi.yaml](../openapi.yaml).

**Measurements** (strings recommended; JSON numbers are read exactly):

| Pricing unit | Send | Rules |
|---|---|---|
| `sqm` | `length` + `width`, or `quantity` (area) | sides 0.01–100.00 m, ≤ 2 decimals; area 0.0001–10,000 m², ≤ 4 decimals |
| `piece` | `quantity` | whole 1–10,000 (default 1) |
| `fixed` | nothing | quantity is always 1 |

**Breakdown** (identical everywhere):

```json
{ "lines": [
    { "service_id": 7, "service_name": "Gilam yuvish", "kind": "main", "pricing_unit": "sqm",
      "length": "3.50", "width": "2.10", "quantity": "7.3500", "unit_price": 12000, "amount": 88200 },
    { "service_id": 9, "service_name": "Dezinfeksiya", "kind": "additional", "pricing_unit": "fixed",
      "length": null, "width": null, "quantity": "1", "unit_price": 20000, "amount": 20000 },
    { "service_id": 10, "service_name": "Yetkazib berish", "kind": "delivery", "pricing_unit": "fixed",
      "length": null, "width": null, "quantity": "1", "unit_price": 15000, "amount": 15000 } ],
  "subtotal": 88200, "additional_total": 20000, "delivery_total": 15000,
  "discount": 0, "discount_capped": false,
  "minimum_order_amount": 0, "minimum_order_adjustment": 0, "total": 123200 }
```

`total = subtotal + additional_total + delivery_total − discount + minimum_order_adjustment`.
Amounts are whole UZS integers; `amount = round_half_up(quantity × unit_price)`.
Discounts apply to cleaning + extras only; delivery/pickup lines (kind
`delivery`) are never discounted and never count toward the minimum order.

## POST /api/v1/factories/{factory}/estimate

Public (no login). Estimate at the factory's current prices — advisory,
never an invoice. Rate limit: 30/minute per user or IP. Stores nothing.

```json
{ "items": [ { "service_id": 7, "length": "3.50", "width": "2.10" }, { "service_id": 9 }, { "service_id": 10 } ] }
```

**200** `data.factory` (`id`, `display_name`, `accepts_orders`),
`data.estimate` (breakdown), `data.is_final: false`, `data.calculated_at`.
The factory's minimum order is applied. No discounts: `discount_code` →
422 "Promotion codes are not available yet".
**Errors:** 404 suspended/deleted/unknown factory; 422 another factory's,
inactive or unpriced service, invalid measurement, delivery from a factory
without pickup/delivery, client-sent money fields; 429.

## POST /api/v1/organization/pricing/preview

`pricing.view`. A quote for the caller's own factory (e.g. a customer on
the phone): same body plus optional `discount_type` (`fixed` | `percent`)
and `discount_value` (fixed: whole UZS ≤ cleaning + extras, one UZS more →
422; percent: basis points 0–10000). **200** `data.calculation`
(breakdown). Stores nothing.

## GET /api/v1/organization/orders/{order}/calculation

`orders.view`. The order's estimate and final calculation rebuilt from its
own price snapshots, their difference, and the payment position:

```json
{ "calculation": {
  "order_number": "GW-2026-000031",
  "estimate": { "…": "breakdown", "total": 123200 },
  "final": { "…": "breakdown", "total": 130040 },
  "final_is_preview": false, "finally_priced_at": "2026-10-01T09:00:00+00:00",
  "difference": { "total": 6840, "lines": [ { "order_item_id": 55, "amount": 6840 } ] },
  "payment": { "payable_total": 130040, "payable_basis": "final", "paid_amount": 100000,
               "remaining_amount": 30040, "credit_amount": 0, "state": "partially_paid" } } }
```

Before final pricing `final` and `difference` are `null` and the payable
basis is the estimate. `credit_amount` > 0 (state `overpaid`) means money is
owed back to the customer. Another factory's order → 404.

## POST /api/v1/organization/orders/{order}/calculation/preview

`orders.view`. What the final calculation would be with measurements the
staff are about to record — nothing is stored:

```json
{ "items": [ { "order_item_id": 55, "length": "3.60", "width": "2.20" } ] }
```

Items not listed use their recorded measurement, else their estimate; each
line's `measurement_source` says which (`given`, `recorded`, `estimate`,
`fixed`). Uses the items' price snapshots, the order's discount and its
minimum-order snapshot. 422 if the order is already finally priced, an item
belongs to another order, or a measurement is invalid.

## GET /api/v1/customer/orders/{order}/calculation

CUSTOMER only. The same calculation view for one of the customer's own
orders ("Taxminiy / Yakuniy / Farq"): estimate, final (once priced),
difference and paid / remaining / credit. Another customer's order or a
walk-in order → 404.
