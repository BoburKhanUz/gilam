# Customer app — API integration

Contracts: `docs/api/openapi.yaml`, `docs/api/v1/{auth,customer,orders,pricing,public}.md`.
The client assumes no undocumented field; unknown fields are ignored and
unknown enum values render generically.

## Layers

`Widget → provider (Riverpod) → Repository → ApiClient (dio) → /api/v1`

- **ApiClient** (`lib/core/network/api_client.dart`): the only place HTTP
  happens. Adds `Authorization: Bearer <token>` (except anonymous calls),
  `Accept: application/json`, `Accept-Language`; unwraps
  `{success, message, data}`; pages from `data.items` + `meta.pagination`;
  multipart upload with progress; timeouts 15 s connect / 30 s receive /
  60 s send. A 401 on an authenticated request ends the session.
- **ApiException** (`lib/core/errors/api_exception.dart`): `network`,
  `timeout`, `unauthorized` (401), `forbidden` (403), `notFound` (404),
  `conflict` (409), `validation` (422 with field errors), `rule` (422
  without; `code` when the server sends one), `rateLimited` (429,
  `Retry-After`), `server` (5xx), `unknown`. Keeps `X-Request-Id`.
- **ErrorMessage** maps kinds and codes to Uzbek / Russian text; rule
  refusals keep the server's message as detail.

## Endpoint map

| Repository | Endpoint | Notes |
|---|---|---|
| AuthRepository | `POST auth/sms/start`, `POST auth/sms/verify`, `POST auth/telegram/start`, `POST auth/telegram/verify`, `GET auth/me`, `POST auth/logout`, `POST auth/change-password` | phone sent as E.164; `device_name` "Customer app (android)" |
| ProfileRepository | `GET/PATCH customer/profile`, `POST/DELETE customer/profile/avatar` | e-mail change sends `current_password`; phone never sent |
| AddressRepository | `GET/POST customer/addresses`, `PATCH/DELETE customer/addresses/{id}`, `POST …/{id}/default` | coordinates rounded to 6 decimals; rules are the server's |
| AreaRepository | `GET regions`, `GET customer/district-waitlist`, `POST/DELETE customer/district-waitlist/{district}` | regions anonymous and cached |
| FactoryRepository | `GET factories` (G1; `sort=price` when an order starts without a location), `GET factories/nearby` (50 km), `GET factories/{id}` | anonymous; both lists send the chosen `district_id`; `rating` shown when not `null`, and part of the order of companies |
| EstimateRepository | `POST factories/{id}/estimate` | lines only (service id + sizes); 30/min |
| OrderRepository | `GET customer/orders?state=open\|closed` (G2), `GET customer/orders/{id}`, `POST customer/factories/{id}/orders`, `POST customer/orders/{id}/cancel`, `POST customer/orders/{id}/confirm-final`, `POST customer/orders/{id}/review` | detail always live; `customer_actions` (G3) decide the buttons |
| NotificationApi (core, Phase 13) | `GET notifications`, `GET notifications/unread-count`, `POST notifications/{id}/read`, `POST notifications/read-all`, `POST / DELETE devices` | stored notifications with server read state; push token bound to the session. `GET customer/notifications` (G4) is no longer used by the app (kept on the server) |

## Phase 8 backend additions (G1–G6)

See CUSTOMER_MOBILE_APP.md §19: factory browse/search, `payment_state` +
`awaiting_final_confirmation` + open/closed filter on my orders,
`customer_actions`, the notifications feed, error `code`s
(`customer_blocked`, `factory_not_accepting_orders`, `order_already_reviewed`), the factory phone on
an order, and a `final_priced` history event.

## Session and tokens

Token + `expires_at` in `flutter_secure_storage`; loaded once into memory
(`TokenHolder`). Start: no token → Welcome; expired → wiped, Welcome;
otherwise `auth/me` (401/403 → wiped; offline → signed in with the cached
user). Staff and Super Admin accounts are refused at sign-in with a message
saying where they belong (the organization app, the admin panel) and the
token the API just issued is revoked (Phase 16c).
Logout: `auth/logout` (best effort), wipe token and personal cache.
No refresh tokens exist (30-day expiry).

## Cache

`shared_preferences` JSON with a timestamp: profile (without the signed
avatar URL), addresses, first factory page, first page of open and closed
orders, the signed-in user. Used only when the network fails, shown with a
banner, never for mutations; wiped on logout / 401. Order detail and
notifications are always live.

## Retries and outages (Phase 15)

- **Idempotent writes.** Order placement (`POST customer/factories/{id}/orders`) carry an `Idempotency-Key`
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

## What the client never does

Compute prices, totals, areas for billing, discounts, minimum top-ups,
payment state or allowed actions; send `factory_id`, `customer_id`,
`status`, prices or totals; change a status locally; store passwords;
log tokens; put personal data into analytics.
