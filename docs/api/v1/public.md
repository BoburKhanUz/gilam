# Public factory directory (v1)

No login needed (a token, if sent, changes nothing). Base URL `/api/v1`.
Envelope and errors: [../README.md](../README.md). Schemas: `PublicFactory`
in [../openapi.yaml](../openapi.yaml). Design: `docs/architecture/FACTORY_MANAGEMENT.md` §7.

Only **active, non-deleted** factories are visible. Exposed fields are an
explicit allow-list (`App\Http\Resources\PublicFactoryResource`): display
name, description, logo URL (signed, 30 min), phones, email, address, city,
district, coordinates, working hours, `open_now`, order/pickup/delivery
flags, minimum order, active services with current prices (each with its
catalogue `category_id`), `rating: null`.
Never: legal name, owner, employees, finances, permissions, audit log,
subscription (tested).

## GET /api/v1/factories

Browse and search without coordinates (Phase 8, for customers who do not
share their location). Active factories with coordinates, ordered by name,
paginated (`data.items` + `meta.pagination`).

| Query | Rules |
|---|---|
| `search` | optional, ≤ 100 — display name, city or district, case-insensitive; `%` / `_` are literal |
| `city` | optional, ≤ 100 — city, case-insensitive exact match |
| `category_id` | optional — an active service catalogue category ([service-catalogue.md](service-catalogue.md)); unknown / inactive → 422 |
| `per_page`, `page` | 1–100 (default 20), ≥ 1 |

Items: the same public fields as below (without `services` and
`distance_km`). With `category_id`, only factories offering that category,
each with `category_offer: { category_id, from_price, pricing_unit }`.
**Errors:** 422 (invalid paging / too long filters / unknown category), 429.

## GET /api/v1/factories/nearby

Factories within `radius_km` of a point, nearest first.

| Query | Rules |
|---|---|
| `latitude` | required, −90…90 |
| `longitude` | required, −180…180 |
| `radius_km` | optional, 0.1…50, default 10 |
| `limit` | optional, 1…50, default 50 |
| `category_id` | optional — as on `GET /factories`; items get `category_offer`, `search.category_id` echoes it |

Distance = great-circle (Haversine, Earth radius 6371.0088 km) computed in
PostgreSQL after an indexed latitude/longitude bounding-box prefilter.
Factories without coordinates are never listed. `open_now` is evaluated in
the business timezone (`BUSINESS_TIMEZONE`, default `Asia/Tashkent`); `null`
when the factory has not set working hours.

```json
{ "success": true, "message": "OK", "data": {
  "factories": [ { "id": 3, "display_name": "Toza Gilam", "distance_km": 1.0,
    "latitude": 41.32, "longitude": 69.28, "accepts_orders": true, "accepts_pickup": true,
    "accepts_delivery": true, "minimum_order_amount": 50000, "open_now": true,
    "working_hours": [ { "day_of_week": 1, "opens_at": "09:00", "closes_at": "19:00", "is_closed": false } ],
    "rating": null, "…": "…" } ],
  "search": { "latitude": 41.311081, "longitude": 69.279737, "radius_km": 10 } } }
```

- **Errors:** 422 (missing/invalid coordinates, radius out of range, unknown
  or inactive category), 429.

## GET /api/v1/factories/{factory}

Public profile, including `services` (active only, display order, each with
its current `price` in whole UZS, `null` if not priced yet, and its
catalogue `category_id`, `null` when not listed).

- **Errors:** 404 for unknown, suspended or deleted factories and non-numeric
  ids; 429.
