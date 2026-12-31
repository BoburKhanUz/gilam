# Organization Mobile App (Phase 9) — Design

The factory's operational app (`mobile-app-organization/`) for owners and
permitted employees: today's workload, orders from acceptance to
completion, measurements, final prices, payments, customers, services and
prices, employees and factory settings. A pure client of the Laravel API
(`/api/v1/organization/*`): the backend decides prices, totals, payment
state, valid transitions, permissions and tenancy.

Guides: `docs/mobile/organization/` (README, UX_FLOW, API_INTEGRATION,
PERMISSIONS, LOCALIZATION, TESTING, SCREEN_MAP). Shared client code with
the customer app: `mobile-packages/carpet_mobile_core/` (§6).

## 1. Audit (what existed before Phase 9)

| Area | State |
|---|---|
| Client | `mobile-app-organization/` empty (`.gitkeep`); `mobile-app-customer/` (Phase 8) with Riverpod, go_router, dio, ARB l10n, fixtures-based tests |
| Session | `POST auth/login` (phone or e-mail), `GET auth/me`, `POST auth/logout`, `POST auth/change-password`; Sanctum tokens, 30 days, no refresh; no OTP / reset (D4) |
| Tenant | `GET organization/context` → `factory_id`, `is_owner`, effective `permissions`. Owner → own factory; employee → one employment. **One factory per account**: no factory switcher exists or is needed |
| Roles | `factory_owner` (every permission in the own factory) and `employee` (exactly the grants, none by default). **No "manager" role** — a manager is an employee with more grants |
| Permissions | 33 keys (`App\Enums\Permission`): factory, settings, employees (create/update/delete owner-only), customers, orders (view/create/update/measure/status_update), payments, expenses, pricing, services, reports, analytics, promotions, subscription, audit_log |
| Orders | list (filters: status, customer, number, dates, payment state, balance, service, source, search), create (manual), detail (staff view incl. internal note, customer, `allowed_transitions`), update, discount, items add/update/remove, measurement, finalize, accept / reject / cancel / status / confirm-final, payments list + record |
| Customers | list (search, type, status, balance), create, detail, update, statistics, orders, payments, block / unblock |
| Catalogue | services list / detail / create / update / activate / deactivate / reorder; price history + new price |
| Staff | employees list / detail / create / update / delete / activate / deactivate / suspend / revoke / reset password; permissions read / replace; grantable catalogue |
| Factory | profile + logo, settings (accepts orders / pickup / delivery, minimum order), working hours |
| Reporting | `GET organization/dashboard` (`reports.view`): pipeline groups, period orders, billed value, cash, refunds, expenses, receivables; audit log (`audit_log.view`) |
| Estimates | public `POST factories/{factory}/estimate`; staff `POST organization/pricing/preview` (`pricing.view`) |

## 2. Contradictions and reconciliation

| # | Prompt | Repository | Resolution |
|---|---|---|---|
| R1 | Read `ORGANIZATION_MANAGEMENT` | Not a file; the content is `FACTORY_MANAGEMENT.md` | FACTORY_MANAGEMENT.md is the reference |
| R2 | Roles "owner, manager, employee" | owner + employee with grants | Permission-driven UI only; no role names beyond owner / employee |
| R3 | Example permissions `orders.manage`, `customers.manage`, `employees.manage`, `settings.manage` | Real keys differ (`orders.status_update`, `customers.update`, `employees.update` …) | The real catalogue is used verbatim (PERMISSIONS.md) |
| R4 | Factory switcher | One factory per account | No switcher; the context names the factory (G1) |
| R5 | Dashboard counts for everyone | Dashboard needs `reports.view` (it carries cash, expenses, receivables) | Operational counts in a new orders summary (`orders.view`, G2); financial tiles only with `reports.view` |
| R6 | "Actions determined by … backend `customer_actions` equivalent" | Staff detail exposes the raw state machine (`allowed_transitions`) without conditions (pickup, final price, confirmation, delivery) or permissions | Server-computed `staff_actions` (G4); the app never evaluates workflow conditions |
| R7 | To‘lovlar tab | Payments only per order / per customer | Factory payments journal (`payments.view`, G6) + outstanding orders (existing `balance=outstanding`) |
| R8 | Notifications | No organization feed; push is Phase 13 | In-app activity feed derived from the factory's order history (G5); no push |
| R9 | Customer addresses | Factories never see a customer's address book (Phase 5) | Detail shows the record's own address and the snapshots on orders |
| R10 | "Link customer where backend permits" | Linking only by the customer's own app order (verified phone) | No link action |
| R11 | Payment methods | `cash`, `card`, `bank_transfer`, `online` (recorded manually, D3) | All four offered, labelled; no gateway |
| R12 | Measurement "area / amount" | Money is the server's | The app shows the area and amount returned after saving (and the server preview) |

## 3. Backend gaps (Phase 9 additions — additive, tested)

```text
GAP G1: factory identity in the session context
Why mobile needs it: every screen header names the factory; employees without factory.view cannot load the profile.
Existing alternative: GET organization/profile (factory.view only).
Security: the caller's own factory (already resolved); display name and status are not privileged for its members.
Proposed: GET organization/context adds "factory": {id, display_name, status}.
Tests: context contains the own factory only; a client factory_id is ignored.
```

```text
GAP G2: operational order counts
Why mobile needs it: the home screen's work queue for staff who may not see finances.
Existing alternative: dashboard (reports.view, financial) or one list call per status (N requests).
Security: counts of the caller's factory only (tenant scope); orders.view.
Proposed: GET organization/orders/summary → {"summary": {"by_status": {pending: n, …}, "attention": {needs_acceptance, needs_measurement, awaiting_customer_confirmation, ready_to_wash, ready_for_delivery, ready_for_collection, outstanding_balance}}}
Tests: counts per factory only, definitions, permission, constant queries.
```

```text
GAP G3: the same attention categories as a list filter (+ list flags)
Why mobile needs it: tapping a work-queue tile opens exactly those orders, paginated server-side.
Existing alternative: none (conditions on final price / confirmation are not filterable).
Security: same scope as the list.
Proposed: GET organization/orders?attention=<category>; list rows add finally_priced and awaiting_final_confirmation.
Tests: each category = the summary's definition; invalid value 422.
```

```text
GAP G4: staff_actions on the staff order detail
Why mobile needs it: show only actions that are valid now for this user.
Existing alternative: allowed_transitions (state machine only).
Security: computed from the caller's permissions (TenantContext) and OrderWorkflow / ChangeOrderStatus conditions; UI hint only — endpoints still enforce.
Proposed: "staff_actions": {accept, reject, cancel, advance_to: [statuses], measure, finalize, confirm_final, edit_items, edit_estimates, update_details, discount, record_payment}
Tests: every status × permission combination that matters; hint equals what the endpoint accepts.
```

```text
GAP G5: organization activity feed
Why mobile needs it: "new app order", "customer confirmed / declined / cancelled", status changes — without push (Phase 13).
Existing alternative: audit log (audit_log.view, owner-level, technical).
Security: the caller's factory's order history only; orders.view; notes as the staff view shows them.
Proposed: GET organization/activity?actor=customer — paginated history events with order number and customer name.
Tests: tenant isolation, filter, permission, constant queries.
```

```text
GAP G6: factory payments journal
Why mobile needs it: the cashier's To‘lovlar tab (today's receipts).
Existing alternative: per order / per customer lists.
Security: payments.view; tenant scope.
Proposed: GET organization/payments?from=&to=&method= — newest first, with order number and customer name.
Tests: tenant isolation, filters, permission, constant queries.
```

No migration is needed: every addition reads existing tables.

## 4. Navigation

Bottom navigation (permission-driven, CUSTOMER_MOBILE_APP style kept):

| Tab | Shown when | Content |
|---|---|---|
| Bosh sahifa | always | factory name; work queue (G2) and status counts (`orders.view`); today's money (`reports.view`); quick actions |
| Buyurtmalar | `orders.view` | search, filters, list → detail |
| Mijozlar | `customers.view` | search, filters, list → detail |
| To‘lovlar | `payments.view` | outstanding orders (`orders.view`) + payments journal |
| Ko‘proq | always | Xizmatlar va narxlar, Xodimlar, Korxona, Sozlamalar, Hisobot, Faoliyat, Profil, Til, Parol, Chiqish — each only with its permission |

An employee with no permissions sees the home screen with "Sizga hali ruxsat berilmagan — egasiga murojaat qiling" and Ko‘proq (profile, language, logout).

## 5. Screens

Splash, login; home; orders list, order detail (header, workflow
indicator, actions bar, customer, money, items, measurements, timeline,
payments), reason sheet, measurement sheet, payment sheet, discount sheet,
add-item sheet, new manual order (customer pick / create → items with the
server estimate → fulfilment → review); customers list, detail
(statistics, orders, payments), create / edit, block / unblock; payments
(outstanding, journal); services list / detail (price history, new price,
activate / deactivate), create / edit; employees list / detail
(permissions, status actions), create; factory profile / edit, settings,
working hours; report (period); activity feed; profile, language,
password. Full map: SCREEN_MAP.md.

## 6. Architecture

- Same layering as Phase 8: `lib/core`, `lib/features/<feature>/{data,
  application,presentation}`, `lib/shared`; Riverpod 3, go_router, dio,
  flutter_secure_storage, shared_preferences, intl, gen_l10n.
- **Shared package** `mobile-packages/carpet_mobile_core` (new): money,
  phone, measurement input, Tashkent time, API client + envelope + pages,
  typed `ApiException`, token and local storage, read-through cache, JSON
  helpers, build configuration. Both apps depend on it by path; the
  customer app keeps its import paths through thin re-export files. No
  user-facing strings live in the package (each app localizes).
- Permissions: `Session` = user + context (factory, `is_owner`,
  permissions). `can(Permission)` hides navigation and buttons; the
  server's `staff_actions` decide order actions; every 403 is shown as
  "Bu amal uchun ruxsatingiz yoʻq" and nothing is changed locally.

## 7. Operational rules in the UI

- **Workflow indicator:** pending → accepted → (pickup) → received →
  measuring → washing → drying → ready → (delivering) → completed, from the
  real history; current step prominent, done steps marked, future muted,
  pickup / delivery only when the order has them.
- **Actions:** only those in `staff_actions`; reject / cancel ask for a
  reason (the backend's 3-character rule is shown as the server's
  validation message when violated; the sheet only requires non-empty).
- **Measurement:** m² → length × width, piece → quantity; saved one item
  at a time; the area and amount shown are the server's answer; "Finalize"
  only when `staff_actions.finalize`.
- **Final price:** final vs estimate vs difference; "Mijoz tasdig‘i
  kutilmoqda" while awaiting; "confirm on the customer's behalf" only with
  `staff_actions.confirm_final`; washing appears only when the server
  offers it.
- **Payments:** payable, paid, remaining, credit, state; amount (whole
  soʻm, ≤ remaining is the server's rule), method; credit is never applied
  elsewhere.

## 8. Uzbekistan specifics

As Phase 8 (money `189 980 soʻm`, `+998 XX XXX XX XX`, Asia/Tashkent, Uzbek
Latin with ʻ/ʼ, Russian second) plus factory vocabulary: Qabul qilish,
Oʻlchash, Yuvishda, Quritishda, Tayyor, Yetkazib berish, Yakuniy narx,
Hisob-kitob, Balans, Naqd / Karta / Bank oʻtkazmasi / Onlayn.

## 9. Offline

Read cache for the first page of orders and customers, the context and
the factory; shown with the offline banner. No mutation runs from cache;
action buttons need a live order detail.

## 10. Security

Same as Phase 8 (secure storage, 401 → sign-out, no secrets, https-only
release, no production URL). Customer accounts and the Super Admin are
refused at sign-in (they have their own clients). Every organization
endpoint stays tenant-isolated; tests cover foreign ids (404) and missing
permissions (403, no mutation).

## 11. Deferred (with reasons)

| Item | Why not now |
|---|---|
| Push notifications | Delivered in Phase 13: bell + `/notifications` (stored, server read state) and FCM push (`docs/mobile/PUSH_NOTIFICATIONS.md`); the activity feed (G5) stays for past events |
| Expenses, analytics, promotions, subscription screens | Their backends belong to Phases 10–11 — expenses / analytics delivered in Phase 10, subscription screen, gating and export share in Phase 11 (`SUBSCRIPTION_SAAS.md` §13, §17.2); promotions still open |
| Audit-log viewer | Owner-level technical log; not an operational need of the app yet |
| Logo upload, map pin for the factory address | The web / Super Admin surfaces are better suited; profile text fields are editable here |
| Reordering services | Available in the API (`PUT services/order`); drag-and-drop UI deferred |
| Employee profile edits (name, phone, position) | API exists (`PATCH employees/{id}`); the app covers create, permissions and access |
| Offline mutation queue | Never: every action needs the live server state (`staff_actions`) |
| Refunds | Phase 10 (finance) |
| Delivery, pickup and their addresses on an existing order | The API allows it while the order is pending or accepted (`PATCH organization/orders/{order}`). Not in this version, by the owner's decision of 2026-10-18 (FINAL_SYSTEM_CHECK.md C4): the staff choose delivery or pickup when they create an order, the customer when they place one |

## 12. Decisions required

- **"Manager" role:** the platform has owner + employee-with-grants. If a
  named preset ("Manager" = a permission bundle) is wanted, it can be a UI
  preset over the same keys — no new role.
- **Staff confirmation of the final price** (on the customer's behalf) is
  offered to members with `orders.status_update`, as the backend allows.
  Confirm this is desired, or restrict it to owners in the backend.
- **Work-queue definitions** (`OrderAttention`): e.g. "Toʻlov kutilmoqda"
  counts ready / delivering / completed orders with money due. Confirm the
  seven categories.
- **Payments journal totals** count completed rows only (same as the
  dashboard's cash). Confirm.

## 13. Verification (Phase 9 gate)

- **Backend:** 480 tests / 11,546 assertions (baseline 468 / 10,088);
  12 new in `tests/Feature/OrganizationApp` — every G1–G6 addition,
  tenant isolation, permissions (403 / 401), constant query counts, and
  `staff_actions` **equal to what each endpoint accepts** in 19 order states
  and for partial permission sets. Two pre-existing tests were corrected:
  RoleAccessTest now uses a real factory (the context names it), and the
  price concurrency test truncates SQL `now()` like the application's own
  writes (a sub-second rounding flake, test-only).
- **Mutation:** 49 / 51 caught. The two survivors are logically
  equivalent: Q32 (removing the cancelled / rejected check from
  `record_payment` — `remaining_amount` is a generated column that is 0 for
  those orders, so `remaining > 0` already excludes them) and Q35 (removing
  `forStaff` from the `staff_actions` condition — customer requests never
  have a tenant membership, so `hasFactory()` already hides it; the
  customer-view test pins the behaviour).
- **API:** 102 routes (+3), OpenAPI valid (102 unique operationIds, 2
  pre-existing warnings), markdown references synced; no migrations.
- **Flutter:** organization app 39 tests (17 unit, 14 widget including a
  116-render screen tour — 29 screens × uz / ru × phone / 320 dp (Phase 10: 35 screens, 140 renders) —, 6
  journeys A–F, 2 live contract tests passed against the Docker API);
  customer app 68 (unchanged after the core moved into the shared
  package); shared package 5. `flutter analyze` and `dart format` clean.
- **Builds:** release APK (`flutter build apk --release`, staging config):
  `uz.carpetplatform.organization` 0.9.0, "Gilam korxona" / "Ковры:
  предприятие", INTERNET only, `usesCleartextTraffic=false`; web build
  for the visual check.
- **Visual check:** the web build against the development API, driven
  through its accessibility tree: 104 screenshots (owner uz / ru at 360 dp,
  owner uz at 320 dp, an orders-only employee), 21 kept in
  `docs/mobile/organization/screenshots/`, including a 60-character
  customer name and 9-digit amounts. Findings fixed before the gate: the
  loading skeleton inside lists (unbounded viewport), the activity filter
  row overflowing during page transitions, amount rows overflowing at
  320 dp (large amounts now scale down), a SnackBar covering the next
  sheet's buttons, the sheet keyboard inset read from the wrong context,
  filter buttons announced without "selected" (merged semantics), the home
  quick actions truncating, bottom-tab labels breaking mid-word at 320 dp,
  a duplicated order number in the app bar, raw server decimals
  (`7.9200` → `7,92`), and a null first / last name on older accounts.
- **Security:** no secrets, tokens, signing keys, `.env` files or
  production URLs in the change; no debug output in app code; build
  output git-ignored.
