# Testing

```bash
cd mobile-app-organization
flutter analyze
dart format --output=none --set-exit-if-changed lib test tool
flutter test                      # everything except live (skipped without env)
```

| Suite | What it proves |
|---|---|
| `test/unit/contract_parsing_test.dart` | Every model reads the **captured real responses** (`test/fixtures`, from the dev stack) — a renamed or retyped field fails here |
| `test/unit/logic_test.dart` | Route guard (signed out → login; every location needs its permission, deep links included), server-side filter queries, report periods sent exactly as the server resolved them (no device date arithmetic; ‹ › from `previous` / `next`), basis points shown as `68,89`, whole-soʻm input, error wording (403, rule detail, backend validation minimum) |
| `test/unit/android_manifest_test.dart` (Phase 14) | App data excluded from Android cloud backup and device transfer (`allowBackup=false`, data extraction rules) |
| `test/unit/localization_test.dart` | uz / ru key and placeholder parity, ʻ / ʼ, currency words |
| `test/widget/screen_tour_test.dart` | All 35 locations (Phase 10 added analytics, expenses list / detail / new / edit and an order with credit; the report was already there) render from real responses without an exception or overflow — uz and ru, a phone and a 320 dp screen (140 renders) |
| `test/widget/finance_test.dart` (Phase 10) | Report: chips and ‹ send `period` / `date`, six sections with the server figures, four methods in order, credits drill-down to `payment_state=overpaid`, zero period, 999 999 999 999 soʻm at 320 dp (uz, ru), loading → error → retry. Expenses: server totals, category / all-time filters, empty state, no add button without `expenses.create`, form body carries only the editable fields, delete confirmation, viewer without edit / delete / receipt. Refund: only with `staff_actions.refund`, starts at the server maximum, confirmation, `no_credit` in Russian. Analytics: server trend / services / customers, top customers only when sent, long names at 320 dp; finance menu entries by permission |
| `test/widget/components_test.dart` | Tabs by permission (owner, orders-only employee, no permissions), actions exactly `staff_actions`, work-queue tile → server filter, debounced server search (one request, paged), filter buttons announced as selected (not checkboxes), long names / order numbers / 10-digit amounts at 320 dp, offline cache banner and no actions from cache |
| `test/journey/journeys_test.dart` | **A** login → dashboard → orders → detail → accept → progress; **B** measuring → measurement → final price → confirmation; **C** payment (overpayment refused with the server's message) → remaining 0 → complete; **D** customer search → detail → history → order; **E** 403 → nothing changes, permissions re-read; **F** another factory's order → not found; **G** record an expense → the report shows it; **H** refund an overpaid order → journal and report show it |
| `test/journey/notifications_test.dart` (Phase 13) | Bell with the server unread count → list rendered from type + parameters; a new-order notice marks read and opens the order; a subscription notice opens Obuna; mark all read; push registered after start in the app language, foreground refresh, tap and launch routing, removal before sign-out; nothing registered without permission or Firebase |
| `test/live/live_api_test.dart`, `test/live/live_finance_test.dart` | The real repositories against a running API (below) |

`FakeBackend` answers like the API from the captured fixtures;
`FakeOrderServer` plays one order's workflow for the journeys (its rules
mirror `StaffActions`, which the backend tests pin); the live test runs the
same journeys against the real server.

## Contract fixtures

```bash
LIVE_API_BASE_URL=http://localhost:8080/api/v1 LIVE_LOGIN=<owner login> LIVE_PASSWORD=… \
  python3 tool/capture_fixtures.py
```

Read-only (GETs, one price preview and one refused refund — nothing is
stored). Tokens are never written. Phase 10 adds `dashboard_month`,
`journal_month`, `expenses_page`, `expense`, `analytics_*`, `order_credit`
and `error_no_credit`; the Phase 9 fixtures are kept as captured then (the
dev data has grown since), only `dashboard.json` was refreshed for its new
shape. Phase 11 adds `subscription`, and with `LIVE_LIMITED_LOGIN` /
`LIVE_LIMITED_PASSWORD` (an owner whose plan lacks features and is at its
employee limit) `context_limited`, `subscription_limited`,
`error_feature_not_in_plan`, `error_plan_limit`, and with
`LIVE_READONLY_LOGIN` / `LIVE_READONLY_PASSWORD` (a factory without a
subscription) `context_read_only`, `error_read_only`; `context.json` was
refreshed for its new `subscription` field. `CAPTURE_ONLY=a,b` refreshes
just those files.

## Live contract test

```bash
LIVE_API_BASE_URL=http://localhost:8080/api/v1 \
LIVE_LOGIN=… LIVE_PASSWORD=…                         # a factory owner
LIVE_EMPLOYEE_LOGIN=… LIVE_EMPLOYEE_PASSWORD=…       # optional: an employee without orders.status_update
LIVE_OTHER_LOGIN=… LIVE_OTHER_PASSWORD=…             # optional: the owner of another factory
flutter test test/live
```

Credentials come from the environment only. It creates one manual order and
takes it to completion (A–C: accept, statuses, measurement, final price,
refused washing before confirmation, confirmation, refused overpayment,
payment, completion, journal), checks D (search, statistics, history), E
(the employee's hint says no, the endpoint answers 403, the order and its
history are unchanged) and F (the other factory's owner gets 404 reading
or paying the order). `live_finance_test.dart` (Phase 10): G an expense
today moves the dashboard, list and trend by exactly its amount (deleted
again at the end); the journal and dashboard agree for the same server
period; H ‹ uses the server's previous month; I a cancelled order's payment
becomes credit, 10,001 is refused (`refund_exceeds_credit`), 10,000 is
refunded, then `no_credit`, dashboard / journal show it; J analytics for the
same period; the other factory's owner gets 404 on the expense and the
refund; K the employee is refused expenses / analytics / report it does not
hold. `live_subscription_test.dart` (Phase 11, read-only): the context
summary equals the subscription screen, the CSV exports arrive with a BOM
and their header; with `LIVE_LIMITED_LOGIN` the typed `feature_not_in_plan`
refusals for analytics and export. Run it on a development stack.

## Screenshots

`flutter build web --release --no-web-resources-cdn` against the local API,
served locally and driven with Playwright through the accessibility tree
(`docs/mobile/organization/screenshots/`): uz and ru, 360 × 780 and a
320 dp width, permission-denied and empty states. Phase 10 (`p10-*`):
report (month, methods / categories, receivables / credits, a 9 999 999 999
soʻm month, an empty quarter), journal by month, expenses (list, detail with
receipt, form), analytics (trend, services, customers), refund sheet and an
employee without finance permissions (deep links redirected). Phase 11
(`p11-*`, four accounts: the demo owner, a restricted employee, an owner on
a plan without analytics / exports / advanced reports at its employee
limit, and an owner without a subscription): Obuna (paid, trial, no
payments), the feature-unavailable analytics, locked quarter / year and the
refused quarter, the employee limit, the export action (and its absence),
the read-only banner and a refused change, loading and error states.
Findings fixed in Phase 11: locks were invisible on unselected chips, the
journal's export action sat off-screen at the end of the chip row, a
refused period kept the previous period's label, a limit in use read as
"not included", and a factory without a subscription read "subscription
ended". Findings are fixed before
the gate (see ORGANIZATION_MOBILE_APP.md "Verification").
