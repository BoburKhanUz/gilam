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
| `test/unit/logic_test.dart` | Route guard (signed out → login; every location needs its permission, deep links included), server-side filter queries, Tashkent-day periods, whole-soʻm input, error wording (403, rule detail, backend validation minimum) |
| `test/unit/localization_test.dart` | uz / ru key and placeholder parity, ʻ / ʼ, currency words |
| `test/widget/screen_tour_test.dart` | All 29 screens render from real responses without an exception or overflow — uz and ru, a phone and a 320 dp screen (116 renders) |
| `test/widget/components_test.dart` | Tabs by permission (owner, orders-only employee, no permissions), actions exactly `staff_actions`, work-queue tile → server filter, debounced server search (one request, paged), filter buttons announced as selected (not checkboxes), long names / order numbers / 10-digit amounts at 320 dp, offline cache banner and no actions from cache |
| `test/journey/journeys_test.dart` | **A** login → dashboard → orders → detail → accept → progress; **B** measuring → measurement → final price → confirmation; **C** payment (overpayment refused with the server's message) → remaining 0 → complete; **D** customer search → detail → history → order; **E** 403 → nothing changes, permissions re-read; **F** another factory's order → not found |
| `test/live/live_api_test.dart` | The real repositories against a running API (below) |

`FakeBackend` answers like the API from the captured fixtures;
`FakeOrderServer` plays one order's workflow for the journeys (its rules
mirror `StaffActions`, which the backend tests pin); the live test runs the
same journeys against the real server.

## Contract fixtures

```bash
LIVE_API_BASE_URL=http://localhost:8080/api/v1 LIVE_LOGIN=<owner login> LIVE_PASSWORD=… \
  python3 tool/capture_fixtures.py
```

Read-only (GETs and one price preview). Tokens are never written.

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
or paying the order). Run it on a development stack.

## Screenshots

`flutter build web --release --no-web-resources-cdn` against the local API,
served locally and driven with Playwright through the accessibility tree
(`docs/mobile/organization/screenshots/`): uz and ru, 360 × 780 and a
320 dp width, permission-denied and empty states. Findings are fixed before
the gate (see ORGANIZATION_MOBILE_APP.md "Verification").
