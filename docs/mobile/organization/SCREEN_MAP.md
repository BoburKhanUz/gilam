# Screen map

Routes are deep-linkable; a location the member may not open redirects to
Bosh sahifa (the API enforces the same permission again). "—" = always.

| Screen | Route | Permission | Endpoints |
|---|---|---|---|
| Splash | `/splash` | — | `auth/me`, `organization/context` |
| Sign in | `/login` | — | `auth/login`, `organization/context` |
| **Bosh sahifa** (tab) | `/home` | — | `orders/summary` (`orders.view`), `dashboard` (`reports.view`) |
| **Buyurtmalar** (tab) | `/orders` | `orders.view` | `organization/orders` (search, status, attention, payment_state) |
| Order | `/orders/:id` | `orders.view` | `orders/{id}`, `orders/{id}/payments` (`payments.view`) + the actions below |
| · accept / reject / cancel / status / confirm-final | sheet / dialog | from `staff_actions` | `orders/{id}/accept`, `reject`, `cancel`, `status`, `confirm-final` |
| · measurement / finalize | sheet / dialog | from `staff_actions` | `orders/{id}/items/{item}/measurement`, `finalize` |
| · payment | sheet | from `staff_actions` | `POST orders/{id}/payments` |
| · refund (Qaytarish / Возврат, Phase 10) | sheet + confirm | `staff_actions.refund` (credit > 0, `payments.create`) | `POST orders/{id}/refunds` |
| · discount / add item / internal note | sheets | from `staff_actions` | `PUT orders/{id}/discount`, `POST orders/{id}/items`, `PATCH orders/{id}` |
| New order | `/new-order[?customer=id]` | `orders.create` + `customers.view` | `customers`, `services?status=active`, `pricing/preview` (`pricing.view`), `POST orders` |
| **Mijozlar** (tab) | `/customers` | `customers.view` | `organization/customers` (search, type, status, balance) |
| Customer | `/customers/:id` | `customers.view` | `customers/{id}`, `statistics`, `orders` (`orders.view`), `payments` (`payments.view`), `block` / `unblock` (`customers.update`) |
| New / edit customer | `/customer-new`, `/customer-edit/:id` | `customers.create` / `customers.update` | `POST` / `PATCH customers` |
| **Toʻlovlar** (tab) | `/payments` | `payments.view` | `organization/payments?period=` (journal + totals + resolved period); "due now" = `orders?attention=outstanding_balance` (`orders.view`) |
| **Koʻproq** (tab) | `/more` | — | — |
| Activity | `/more/activity` | `orders.view` | `organization/activity?actor=customer` |
| Services and prices | `/more/services`, `/more/services/:id` | `services.view` | `services`, `services/{id}`, `prices` (`pricing.view`), `POST prices` (`pricing.manage`), `activate` / `deactivate` (`services.manage`) |
| New / edit service | `/service-new`, `/service-edit/:id` | `services.manage` | `POST` / `PATCH services` (`price` also needs `pricing.manage`) |
| Employees | `/more/employees`, `/more/employees/:id` | `employees.view` | `employees`, `employees/{id}`, `permissions`; owner only: `PUT permissions`, `activate` / `deactivate` / `suspend` / `revoke-access` / `reset-password`, `DELETE` |
| New employee | `/employee-new` | `employees.create` (owner) | `POST employees` |
| Factory profile | `/more/factory` | `factory.view` (edit: `factory.manage`) | `profile` |
| Settings | `/more/settings` | `settings.view` (edit: `settings.manage`) | `settings` |
| Working hours | `/more/hours` | `settings.view` (edit: `settings.manage`) | `settings/working-hours` |
| Districts served | `/more/districts` | `settings.view` (edit: `settings.manage`) | `regions`, `settings/districts` |
| Report | `/more/report` | `reports.view` | `dashboard?period=&date=` (or custom `from` / `to`); drill-downs to `orders?payment_state=unpaid|partially_paid|overpaid` (`orders.view`) |
| Analytics (Tahlil, Phase 10) | `/more/analytics` | `analytics.view` | `analytics/trend`, `analytics/services`, `analytics/customers` (top customers only with `customers.view`) |
| Expenses (Phase 10) | `/more/expenses`, `/more/expenses/:id` | `expenses.view` (edit / receipt: `expenses.update`; delete: `expenses.delete`) | `expenses?period=&category=`, `expenses/{id}`, `PUT`, `DELETE`, `POST/DELETE expenses/{id}/receipt` |
| New / edit expense | `/expense-new`, `/expense-edit/:id` | `expenses.create` / `expenses.update` | `POST expenses` (JSON or multipart with `receipt`), `PUT expenses/{id}` |
| Subscription (Obuna, Phase 11) | `/more/subscription` | `subscription.view` | `organization/subscription` |
| · Share Excel file (Phase 11) | report / expenses / journal | the list's permission; shown only when the plan includes `exports` | `organization/exports/report | expenses | payments` |
| Language | `/more/language` | — | local |
| Change password | `/more/password` | — | `auth/change-password` |
| Sign out | Koʻproq | — | `auth/logout` |
