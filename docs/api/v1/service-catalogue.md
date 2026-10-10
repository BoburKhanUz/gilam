# Service catalogue (v1)

The customer app's **"Xizmatlar"** tab: a list of services (carpet washing,
blanket washing, …); choosing one lists the factories that offer it.
Base URL `/api/v1`. Envelope and errors: [../README.md](../README.md).
Schemas: `ServiceCategory`, `CategoryOffer`, `AdminServiceCategory` in
[../openapi.yaml](../openapi.yaml).

## Model

- **Category** (`service_categories`): platform-wide, managed by the Super
  Admin — `code` (stable, lower-case latin, never changes), `name_uz`,
  `name_ru`, `icon_key`, `sort_order`, `is_active`. Never deleted, only
  deactivated.
- **Mapping**: each factory service has an optional `category_id`
  (`services.category_id`, nullable). Factories set it themselves through
  `POST` / `PATCH /organization/services/{service}`
  ([organization.md](organization.md)). Existing services start unmapped.
- **Offering**: a factory *offers* a category when it is publicly visible
  (active, not deleted, has coordinates) and has at least one service that
  is **active, not deleted, mapped to the category and has a current
  price**. This single rule (`App\Domain\Directory\FactoryDirectory::offering`)
  drives `factories_count`, the `category_id` filter and `from_price`.

## Contract for the customer app

1. Open the tab → `GET /service-categories` (send `Accept-Language: uz` or
   `ru`). Render `categories` in the given order: `name`, an icon for
   `icon_key` (fall back to a generic icon for a key the app does not
   bundle) and `factories_count` (the app may hide or grey out 0).
2. Choose a category → either
   - `GET /factories?category_id={id}` (paginated, by name; `search`, `city`
     still apply), or
   - `GET /factories/nearby?latitude=…&longitude=…&category_id={id}`
     (nearest first) when the user shares a location.

   Each item is the usual `PublicFactory` plus
   `category_offer: { category_id, from_price, pricing_unit }` — the
   factory's cheapest current offer in that category. Show it as
   "from 12 000 soʻm / m²"; never compare `from_price` across different
   `pricing_unit`s.
3. Open a factory → `GET /factories/{id}`; its `services[].category_id`
   lets the app highlight the services of the chosen category.
4. A category deactivated after the list was loaded answers the filter with
   **422** (`errors.category_id`) — reload the catalogue.

Nothing changes for requests without `category_id`: the existing directory
responses keep their exact shape. Ratings and popularity are not part of
this contract (`rating` stays `null`).

## GET /api/v1/service-categories

No login. Active categories by `sort_order`, then id.

| Header | |
|---|---|
| `Accept-Language` | optional — `ru` gives Russian names; anything else (or none) gives Uzbek |

```json
{ "success": true, "message": "OK", "data": {
  "categories": [
    { "id": 1, "code": "carpet", "name": "Gilam yuvish", "icon_key": "carpet", "factories_count": 12 },
    { "id": 2, "code": "blanket", "name": "Adyol yuvish", "icon_key": "blanket", "factories_count": 7 }
  ],
  "locale": "uz" } }
```

The response carries `Content-Language` and `Vary: Accept-Language`.
Cached per language for up to **60 s**: category changes (Super Admin) and
service mapping / activation / price changes clear the cache at once;
a factory being suspended or activated shows within the TTL.

- **Errors:** 429.

## Super Admin

`SUPER_ADMIN` only (like every `/admin` route). Audited with `factory_id`
null: `service_category.created / updated / activated / deactivated`.

## GET /api/v1/admin/service-categories

Every category, active and inactive, by `sort_order`, each with
`services_count` (non-deleted services mapped to it, any factory).

## POST /api/v1/admin/service-categories

| Field | Rules |
|---|---|
| `code` | required, `^[a-z][a-z0-9_]{1,39}$`, unique; fixed afterwards |
| `name_uz`, `name_ru` | required, 2–120 |
| `icon_key` | optional, `^[a-z][a-z0-9_-]{0,59}$` or null |
| `sort_order` | optional, 0–10000 (default 0) |

`is_active` / `id` → 422. **201** `data.category` (active).

## GET /api/v1/admin/service-categories/{category}

`data.category`. Unknown id → 404.

## PATCH /api/v1/admin/service-categories/{category}

Any of `name_uz`, `name_ru`, `icon_key`, `sort_order`. `code` and
`is_active` → 422. Audited only when something changed.

## POST /api/v1/admin/service-categories/{category}/activate

Lists the category again. Idempotent.

## POST /api/v1/admin/service-categories/{category}/deactivate

Hides it from `GET /service-categories`; `?category_id=` then answers 422
and factories can no longer map *new* services to it. Existing mappings
are kept (and shown to the factory with `is_active: false`), so
reactivating restores the listing. Idempotent.

## Seed data

`Database\Seeders\ServiceCategorySeeder` (called by `DatabaseSeeder` and
`DemoDataSeeder`) creates a starter catalogue — `carpet`, `blanket`,
`mattress`, `sofa`, `curtain`, `disinfection` — with Uzbek and Russian
names. It is idempotent and never overwrites a category the Super Admin
has edited. The demo factory's services are mapped to it.
