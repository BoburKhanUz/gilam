# Service areas: regions and districts

The platform opens place by place. A customer must never be shown companies
that will not come to them. Business rules: `docs/business/BUSINESS_RULES.md`
§16b. Endpoints: [`docs/api/v1`](../api/v1) (public, customer, organization,
admin-platform).

## 1. The list

14 regions, 175 districts and 31 cities as of December 2026, in
`backend/database/data/service_areas.php`, inserted closed by the migration.
Changing a name or adding a district later is a new migration; codes never
change. Namangan city's inner districts are one entry, "Namangan shahri".

## 2. Opening

| Switch | Effect |
|---|---|
| region on | its districts that are on start serving |
| district on | serves, if the region is on |
| either off | nobody is listed and no app order is accepted there; placed orders go on |

`required_factories` is how many companies a district should have: 3, or 5
for a region's centre and each district of Tashkent city. The admin sees the
number of *ready* companies beside it — active, with a location, taking
orders, and serving the district — and decides. The API does not refuse
opening with fewer; the audit entry records how many there were.

## 3. What a customer sees

The app takes the district from `GET /regions` and passes `district_id` to
`GET /factories` or `/factories/nearby`. Only companies that chose the
district are returned; none while it is closed. Without `district_id` both
endpoints work as before. The customer app always sends it and asks for the
district first ([UX_FLOW.md](../mobile/UX_FLOW.md)); the company chooses its
districts in the organization app, *Sozlamalar → Xizmat koʻrsatadigan
tumanlar*; the admin panel's page is `/regions`.

## 4. The order

`OrderArea`, called by `PlaceOrder` for app orders, checks the address of
each leg (pickup, delivery) on the server:

| Code (422) | When |
|---|---|
| `district_not_open` | the region or the district is off |
| `district_not_served` | the company did not choose the district |
| `district_required` | the address names no district and `SERVICE_AREAS_DISTRICT_REQUIRED=true` |

The last one is off by default: apps released before this do not send a
district, and their addresses are not checked. **Until it is on, an address
without a district can still be ordered to anywhere.** Turn it on when the
customer app that asks for the district is out. An order with neither pickup
nor delivery is brought by the customer and needs no district. Staff's own
(manual) orders are never checked.

## 5. "Tell me when it opens"

A customer of a closed district joins `district_waitlist`. When both
switches are on, the queued `NotifyDistrictWaitlist` job sends each one
`district.opened` and removes them, in one transaction per customer: a
retried job continues and nobody is told twice. Suspended accounts are
removed without a message. If the district was closed again before the job
ran, everyone stays on the list.
