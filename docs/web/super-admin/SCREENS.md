# Super Admin web — screens (Phase 12)

Every screen reads from the admin API on the server and shows its loading
(skeleton), empty, and error (localized reason + server reply + retry)
states. Tables use `<caption>`, `<th scope>`, keyboard-focusable scroll
regions and server pagination. Subscription states are always text + icon
(`trialing`, `active`, `past_due`, `expired`, `cancelled`, `none`, as the API
resolves them). Destructive or money actions open a modal confirmation that
states the consequence; the Server Action runs once, the page refreshes.

| Screen | Route | API | Actions |
|---|---|---|---|
| Login | `/login` | `auth/login`, `auth/me` (route handler) | sign in, language |
| Login — code step (Phase 16b) | `/login` (while the sealed challenge cookie lives, 5 minutes) | `auth/two-factor/challenge`, `auth/me` (route handler `/auth/two-factor`) | the 6-digit code, or a recovery code (disclosure); start over with another account |
| Dashboard | `/` | `GET admin/dashboard` | period: today / week / month (default) / quarter / year / custom, previous / next |
| Factories | `/factories` | `GET admin/factories` (+ plans for the filter) | search, status, plan (latest term), pagination, new |
| New factory | `/factories/new` | `GET admin/subscription-plans`, `POST admin/factories` | factory + owner + starting plan; first payment when the plan has no trial |
| Factory | `/factories/[id]` | `GET admin/factories/{id}` | edit, suspend / activate (reason), owner suspend / activate, owner password reset, links to payments and audit |
| Edit factory | `/factories/[id]/edit` | `PATCH admin/factories/{id}` | profile + order settings |
| Edit owner | `/factories/[id]/owner` | `PATCH admin/factory-owners/{id}` | name, phone, email |
| Subscription | `/factories/[id]/subscription` | `GET …/subscription`, plans | assign / change plan (+ optional or required first payment), record payment, cancel at period end, cancel now; payments and term history |
| Regions | `/regions` | `GET admin/regions` | every region: state, districts switched on, ready factories, waiting customers |
| Region | `/regions/[id]` | `GET` / `PATCH admin/regions/{id}`, `PATCH admin/districts/{id}` | the region's switch, then each district's switch and norm (confirmed; a warning below the norm) |
| Plans | `/plans` | `GET admin/subscription-plans` | activate / deactivate (confirmed), edit, new |
| Plan | `/plans/new`, `/plans/[id]` | `POST` / `PATCH admin/subscription-plans` | form built from `features_catalogue` (flag → checkbox, limit → number, blank = unlimited); code fixed after creation |
| Subscription payments | `/payments` | `GET admin/subscription-payments` | period (or all time), plan (incl. "plan not recorded"), method, factory (from a factory page); totals by plan and method |
| Audit log | `/audit` | `GET admin/audit-logs` | scope, action, period, factory; platform entries with details, factory-internal entries withheld (D2) |
| Customers (Phase 16b, Q13) | `/customers` | `GET admin/customers/lookup`, `POST admin/customers/{id}/reset-password` | find one customer by the exact phone or e-mail (no list); reset a forgotten password (confirmed; every session of the customer ends) |
| Security (Phase 16b, Q10) | `/security` | `GET`/`POST auth/two-factor`, `…/confirm`, `…/recovery-codes`, `…/disable` | two-factor status; turn on (password → QR code + key → first code → ten recovery codes shown once: copy, download, "saved"); new recovery codes (password + code); turn off (password + code or recovery code). Where the server requires it, every other page leads here until it is on |

Responsive: 1440 / 1280 (sidebar), 1024 (narrow sidebar), 768 (top
navigation); no horizontal page scroll at any of them (checked
automatically for every screen and state, see TESTING.md).

## Screenshots

Captured from the Docker stack (`--profile web`) with the development data
and the E2E / live-check records. The full matrix (4 viewports × 12 states
+ Russian) was reviewed during verification; a representative set is kept
here.

| | |
|---|---|
| Dashboard (1280) | ![](screenshots/1280-dashboard.png) |
| Factories (1280) | ![](screenshots/1280-factories.png) |
| Factory detail (1280) | ![](screenshots/1280-factory-detail.png) |
| Factory detail (768) | ![](screenshots/768-factory-detail.png) |
| Subscription management (1280) | ![](screenshots/1280-subscription.png) |
| Payment form (1024) | ![](screenshots/1024-payment-form.png) |
| Confirmation dialog (1440) | ![](screenshots/1440-confirmation-dialog.png) |
| Plans (1280) | ![](screenshots/1280-plans.png) |
| Plan form with validation errors (1440) | ![](screenshots/1440-validation-error.png) |
| Subscription payments (1280) | ![](screenshots/1280-payments.png) |
| Audit log (1280) | ![](screenshots/1280-audit.png) |
| Loading (1280) | ![](screenshots/1280-loading.png) |
| Empty result (1024) | ![](screenshots/1024-empty.png) |
| API refused the period — 422 (768) | ![](screenshots/768-api-validation-error.png) |
| API unreachable (1280) | ![](screenshots/1280-network-error.png) |
| Dashboard, Russian (1280) | ![](screenshots/ru-1280-dashboard.png) |
| Login (1280) | ![](screenshots/1280-login.png) |
