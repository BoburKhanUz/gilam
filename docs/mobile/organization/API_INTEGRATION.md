# API integration

## Layers

```
lib/
  core/          providers (config, storage, Dio, ApiClient), routing (guard),
                 permissions (backend keys), error wording, theme, locale
  features/<f>/  data (models + repository) → application (Riverpod) → presentation
  shared/        enums, widgets (state views, badges, money field, select buttons)
mobile-packages/carpet_mobile_core   ApiClient, ApiException, pages, storage, cache, formatting
```

- **ApiClient** (shared): the only HTTP path; bearer token, `Accept`,
  `Accept-Language`; unwraps `{success, message, data}`; every failure is a
  typed `ApiException` (network, timeout, 401, 403, 404, 409, 422 validation
  / rule with optional `code`, 429, 5xx). A 401 on an authenticated request
  signs out.
- **Pagination:** `data.items` + `meta.pagination`; lists load 20 per page
  with a "load more" footer (`PagedLoading`). `ApiPage.extra` keeps other
  `data` keys (the journal's and expenses' `totals` and `period`). Nothing loads "everything"; the
  service catalogue (a handful of rows) is read as one page of 100.
- **State:** Riverpod 3 (`ProviderScope(retry: null)`: errors show with a
  retry button, never silent retries). Order details are an
  `AsyncNotifier` family; `run()` executes one mutation and replaces the
  state with the server's answer, then refreshes lists and counts.

## Endpoints used

| Area | Endpoints |
|---|---|
| Session | `POST auth/login`, `GET auth/me`, `POST auth/logout`, `POST auth/change-password`, `GET organization/context` (+ `factory`, Phase 9 G1) |
| Work queue | `GET organization/orders/summary` (G2), `GET organization/orders?attention=` (G3) |
| Orders | `GET/POST organization/orders`, `GET/PATCH organization/orders/{id}` (+ `staff_actions`, G4), `accept`, `reject`, `cancel`, `status`, `confirm-final`, `finalize`, `items`, `items/{item}/measurement`, `discount`, `payments` |
| Quote | `POST organization/pricing/preview` |
| Customers | `organization/customers`, `/{id}`, `/statistics`, `/orders`, `/payments`, `/block`, `/unblock` |
| Payments | `GET organization/payments?period=&date=` (journal + totals + resolved period, G6 / Phase 10), `POST organization/orders/{id}/refunds` (Phase 10) |
| Expenses | `GET/POST organization/expenses` (JSON or multipart with `receipt`), `GET/PUT/DELETE organization/expenses/{id}`, `POST/DELETE …/{id}/receipt` (Phase 10) |
| Analytics | `GET organization/analytics/trend`, `/services`, `/customers` (Phase 10) |
| Activity | `GET organization/activity?actor=customer` (G5) |
| Notifications (Phase 13) | `GET notifications`, `GET notifications/unread-count`, `POST notifications/{id}/read`, `POST notifications/read-all`, `POST / DELETE devices` (push token; `docs/mobile/PUSH_NOTIFICATIONS.md`) |
| Catalogue | `organization/services`, `/{id}`, `/activate`, `/deactivate`, `/{id}/prices` |
| Staff | `organization/employees`, `/{id}`, `/permissions`, access actions, `organization/permissions` |
| Factory | `organization/profile`, `organization/settings`, `organization/settings/working-hours`, `organization/settings/districts`, `regions`, `organization/dashboard?period=&date=&from=&to=` |
| Subscription (Phase 11) | `organization/context` → `subscription` (state, read-only, features, limits), `GET organization/subscription` (`subscription.view`) |
| Excel export (Phase 11) | `GET organization/exports/payments | expenses | report` with the screen's filters (downloaded as bytes, `ApiClient.download`) |

Reference: `docs/api/v1/*.md`, `docs/api/openapi.yaml`.

## Rules the client follows

- Never sends `factory_id`, `owner_id`, `role`, prices or totals; the
  factory is the server's (context). Phones go out as E.164, amounts as
  whole soʻm integers, sizes as decimal strings (`"3.6"`).
- Never computes money, workflow conditions or permissions beyond hiding
  UI; `staff_actions` decides order buttons.
- **Report periods (Phase 10):** the app sends `period` (+ `date` for
  presets, `from` / `to` for a picked custom range) and shows the period the
  server resolved; ‹ › re-ask with the server's `previous` / `next`. No
  report date arithmetic on the device (the old rolling 7 / 30-day windows
  are gone). Shares arrive as basis points and are only formatted; bar
  lengths in the trend are a visual scale of the server's numbers.
- Business-rule refusals (422 without field errors) show the server's
  message as detail; field errors are shown on their fields.
- **Subscription (Phase 11):** the app never decides entitlement. It reads
  `context.subscription` to adapt the UI (banner, locks, hidden export
  action, employee limit hint) and maps the server's refusals:
  403 `subscription_read_only` → "subscription ended, changes are not
  possible"; 403 `feature_not_in_plan` (+ `feature`) → "not in your plan"
  with the feature's explanation, a lock and no retry; 422
  `plan_limit_reached` (+ `allowed`) → the employee limit. A context
  without `subscription` (older server) hides nothing.

## Retries and outages (Phase 15)

- **Idempotent writes.** Manual orders and order payments carry an `Idempotency-Key`
  (`IdempotentSubmission`, `carpet_mobile_core/network/idempotency.dart`): one
  UUID per write, reused unchanged while the same payload is retried and
  replaced after success or when the payload changes. After a timeout the
  app says that resubmitting is safe (`errorTimeoutSafeRetry`); the server
  replays the first result, so nothing is created twice. Nothing is retried
  automatically.
- **503** (`ApiErrorKind.unavailable`): `storage_unavailable` → "nothing was
  saved" (`errorStorageUnavailable`), `service_unavailable` →
  `errorServiceUnavailable`; 409 `idempotency_request_in_progress` →
  `errorStillProcessing`.
- Tests: `test/journey/retry_test.dart` (a timed-out write is resent with the
  same key and recorded once), core `test/idempotency_test.dart`.

## Offline cache (read-only)

`readThrough`: network first; on a network failure the last cached copy is
shown with a banner. Cached: the unfiltered first page of orders and of
customers, the work-queue summary, the session (user + context). Never
cached: order details (actions need live state). Sign-out clears the cache
(the language choice stays). No mutation queue: actions need a connection.
