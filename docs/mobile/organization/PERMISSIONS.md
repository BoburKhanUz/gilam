# Permissions in the app

The backend is authoritative: `GET organization/context` returns the
member's effective permissions (owners: all, employees: exactly what the
owner granted, none by default). The app uses them only to hide what the
member cannot do; every endpoint enforces its permission itself and a 403
is shown as "Bu amal uchun ruxsatingiz yoʻq" without changing anything.
Order actions come from the server's `staff_actions` (workflow conditions ×
permissions), not from this table.

There is no "manager" role and no invented key: a manager is an employee
with more grants. Keys are the backend's (`App\Enums\Permission`).

| Key | What it shows / allows in the app |
|---|---|
| `orders.view` | Buyurtmalar tab, order detail, work queue and status counts, activity feed, customer order history, "due now" |
| `orders.create` | New order (with `customers.view` to pick the customer) |
| `orders.update` | Add items, internal note, discount (with `pricing.manage`) — via `staff_actions` |
| `orders.measure` | Measurement and final price calculation — via `staff_actions` |
| `orders.status_update` | Accept, reject, cancel, the next statuses, confirm on the customer's behalf — via `staff_actions` |
| `payments.view` | Toʻlovlar tab (journal), payments on orders and customers |
| `payments.create` | Record a payment — via `staff_actions` |
| `customers.view` | Mijozlar tab, customer detail and statistics |
| `customers.create` | New customer |
| `customers.update` | Edit customer, block / unblock |
| `services.view` | Services and prices list and detail |
| `services.manage` | New / edit service, activate / deactivate |
| `pricing.view` | Price history, the server quote on a new order |
| `pricing.manage` | New price; a starting price on a new service; discounts (with `orders.update`) |
| `employees.view` | Employees list and detail (read-only) |
| `employees.create` / `employees.update` / `employees.delete` | **Owner only** (never effective for an employee): add employee, permissions, access actions, remove |
| `factory.view` / `factory.manage` | Factory profile / editing it |
| `settings.view` / `settings.manage` | Settings and working hours / changing them |
| `reports.view` | Today's money on home, the report |

Not used by this app yet: `expenses.*`, `analytics.view`, `promotions.*`,
`subscription.*`, `audit_log.view` (their screens belong to later phases).

**Checked by:** `test/unit/logic_test.dart` (route guard),
`test/widget/components_test.dart` (tabs and actions by permission),
`test/journey/journeys_test.dart` E (403), the live test E (a real
employee refused, nothing changed), and the backend's
`OrganizationAppSupportTest` (hints equal what each endpoint accepts, for
partial permission sets).
