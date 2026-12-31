# Carpet Platform API — Conventions

- Machine-readable contract: [`openapi.yaml`](openapi.yaml) (OpenAPI 3.1).
- Endpoint reference: [`v1/auth.md`](v1/auth.md), [`v1/authorization.md`](v1/authorization.md),
  [`v1/admin-factories.md`](v1/admin-factories.md), [`v1/organization.md`](v1/organization.md),
  [`v1/public.md`](v1/public.md), [`v1/customer.md`](v1/customer.md), [`v1/pricing.md`](v1/pricing.md),
  [`v1/orders.md`](v1/orders.md), [`v1/subscriptions.md`](v1/subscriptions.md), [`v1/admin-platform.md`](v1/admin-platform.md), [`v1/notifications.md`](v1/notifications.md).
- Every `/api/v1` route must appear in `openapi.yaml`;
  `backend/tests/Feature/Docs/ApiDocumentationTest.php` fails otherwise.

## Versioning

All endpoints live under `/api/v1/...` (`backend/routes/api.php` →
`routes/api/v1.php`). There are no unversioned API endpoints (tested).
A breaking change goes into `/api/v2` in its own route file, and v1 keeps
working. Additive changes (new optional fields, new endpoints) stay in v1.

## Surfaces

| Prefix | Who | Enforcement |
|---|---|---|
| `/auth/*` | public (`register`, `login`), then any signed-in user | `auth:sanctum`, `active` |
| `/factories/*` | public factory directory and estimates (no login; estimates compute and store nothing) | throttle only |
| `/admin/*` | SUPER_ADMIN | `role:super_admin` |
| `/organization/*` | FACTORY_OWNER, EMPLOYEE | `role:factory_owner,employee`, `tenant`, then per-endpoint `can:<permission>` |
| `/customer/*` | CUSTOMER — own profile, addresses and orders only (place, view, cancel, confirm the final price) | `role:customer` (no ids of other customers are reachable) |

## Authentication

Laravel Sanctum personal access tokens. `register` and `login` return a token;
send it as `Authorization: Bearer <token>`.

- One token per device/session (`device_name` labels it). `logout` revokes
  only the current token. `change-password` revokes every *other* token.
- Tokens expire after `AUTH_TOKEN_TTL_MINUTES` (default 43200 = 30 days);
  Super Admin tokens after `AUTH_ADMIN_TOKEN_TTL_MINUTES` (default 480 =
  8 hours, Phase 12, D3); `expires_at` is returned with the token. Expired rows are pruned daily.
- Tokens carry a `cp_` prefix so leaked tokens are recognisable to secret
  scanners.
- A suspended account's existing tokens stop working immediately (403).

## Response envelope

Exactly two shapes (`App\Http\Responses\ApiResponse`):

```json
{ "success": true,  "message": "Login successful.", "data": { } }
{ "success": false, "message": "The given data was invalid.", "errors": { "phone": ["..."] } }
```

- `data` and `errors` are always JSON objects (never `null` or `[]`).
- Resources are nested under a named key (`data.user`, `data.permissions`) so
  more keys can be added without breaking clients.
- Paginated lists put the page in `data.items` and add
  `meta.pagination` (`current_page`, `per_page`, `total`, `last_page`) next
  to `data`. Query: `page`, `per_page` (1–100, default 20).
- Timestamps are ISO 8601 with offset (UTC). Money is always an integer
  number of UZS (no decimals, no floats).
- Some responses carry **server-decided UI hints** so clients never
  re-implement business rules: `customer_actions` on the customer order view
  (Phase 8) and `staff_actions` on the staff order view (Phase 9 — the
  signed-in member's permissions combined with each action's workflow
  conditions). Hints never replace enforcement: every endpoint still checks
  its own rules, and tests keep the hints equal to what the endpoints
  accept.

## Errors

Rendered centrally by `App\Exceptions\ApiExceptionRenderer` for every
`api/*` request, whatever the `Accept` header:

| Status | When | `message` | `errors` |
|---|---|---|---|
| 401 | missing/invalid/expired token; wrong credentials on login; an unknown or expired two-factor challenge (`code: two_factor_challenge_invalid`, Phase 16b) | `Unauthenticated.` / `Invalid credentials.` / `The sign-in has expired; sign in again.` | `{}` |
| 403 | authenticated but not allowed (role, permission, suspended, no factory membership — also on `notifications` / `devices` for staff since Phase 14; Phase 11: read-only subscription, feature not in plan — with a `code`; Phase 16b: `/admin` for a Super Admin without required two-factor authentication — `code: two_factor_setup_required`; the owner and staff of a suspended factory — `code: factory_suspended`, only the platform can lift it) | reason | `{}` |
| 404 | unknown route or record | `Resource not found.` (never names models or routes) | `{}` |
| 405 | wrong HTTP method | `Method not allowed.` | `{}` |
| 422 | validation failed | `The given data was invalid.` | field → messages |
| 422 | a business rule refused the change (e.g. factory already suspended, owner-only permission, invalid week) | the rule, in plain words | `{}` |
| 409 | an `Idempotency-Key` request is still in progress (`code: idempotency_request_in_progress`, `Retry-After`); a two-factor step out of order (Phase 16b: `code: two_factor_already_enabled` / `two_factor_not_enabled` / `two_factor_not_pending`) | `A request with this Idempotency-Key is still being processed. …` / the reason | `{}` |
| 429 | rate limit hit, including the per-account login lock and the two-factor lock (`Retry-After` header set) | `Too many requests. Please try again later.` | `{}` |
| 500 | anything unexpected | `Server error.` | `{}` |
| 503 | a required dependency is unreachable (Phase 15): `code: storage_unavailable` on uploads (nothing saved); `code: service_unavailable` on any endpoint while Redis is down; `Retry-After` set | `File storage is temporarily unavailable. …` / `The service is temporarily unavailable. …` | `{}` |

Authentication problems (401), authorization problems (403) and invalid
input (422) are always distinguishable by status code.

A business-rule 422 that a client must explain specifically also carries
a stable `code` (Phase 8): `customer_blocked`,
`factory_not_accepting_orders`, `order_already_reviewed`,
`district_required`, `district_not_open`, `district_not_served`,
`district_already_open`
([SERVICE_AREAS.md](../architecture/SERVICE_AREAS.md)); Phase 10 `no_credit`,
`refund_exceeds_credit`; Phase 11 `plan_limit_reached` (+ `limit`,
`allowed`, `used`) and, on the Super Admin subscription API,
`subscription_payment_required`, `subscription_plan_inactive`,
`no_subscription`, `no_live_subscription`. Subscription refusals are 403
with `code: subscription_read_only` or `code: feature_not_in_plan`
(+ `feature`) — never 402 (decision D9, [v1/subscriptions.md](v1/subscriptions.md)).
Clients must treat any other or missing code as a generic refusal and show
`message`.

With `APP_DEBUG=true` (local development only), 500 responses add a `debug`
object (exception class, message, file, line). With `APP_DEBUG=false`
(production) no exception detail, SQL, path, credential or stack trace is
ever returned (tested). The application refuses to start with
`APP_ENV=production` and `APP_DEBUG=true` (Phase 14, D9).

## Validation

Server-side only, in Form Requests (`app/Http/Requests/Api/V1/...`).
Phone numbers are normalized to E.164 and emails lower-cased before
validation and storage. Fields a client must never control (`role`,
`status`, `permissions`, `factory_id`, `owner_id`, `employee_id`,
`is_admin`) are rejected with 422 rather than silently ignored.

## Rate limits

| Limiter | Applies to | Limit |
|---|---|---|
| `api` | every API route | 120/min per user — any request with a valid token, the public directory and estimates included (Phase 16c); 60/min per IP without one. `API_RATE_LIMIT_PER_USER` sets another per-user allowance for a test environment only (the end-to-end run: 1000) |
| `auth-login` | `POST /auth/login` | 5/min per account (normalized identifier) + IP; 30/min per IP |
| `auth-register` | `POST /auth/register` | 5/min and 30/hour per IP |
| `auth-password` | `POST /auth/change-password`; `POST /auth/two-factor`, `…/confirm`, `…/recovery-codes`, `…/disable` (Phase 16b) | 5/min per user, shared |
| `auth-two-factor` | `POST /auth/two-factor/challenge` (Phase 16b) | 10/min per IP |
| `auth-telegram` | `POST /auth/telegram/start`, `…/verify` | 30/min per IP, shared; 5 attempts per sign-in; 5 codes per phone in 15 minutes. `…/webhook` is not limited for Telegram itself ([v1/auth.md](v1/auth.md#sign-in-with-telegram-customers)) |
| `auth-sms-start` | `POST /auth/sms/start` | 10/min and 60/hour per IP; one message a minute and 5 an hour per phone ([v1/auth.md](v1/auth.md#sign-in-with-an-sms-code-customers)) |
| `auth-sms-verify` | `POST /auth/sms/verify` | 30/min per IP; 5 attempts per sign-in |
| `customer-uploads` | `POST /customer/profile/avatar` | 10/min per customer |
| `estimates` | `POST /factories/{factory}/estimate` | 30/min per user (valid token) or IP |
| `customer-orders` | `POST /customer/factories/{factory}/orders` | 10/min per customer |
| `exports` | `GET /organization/exports/*` (Excel, Phase 11) | 10/min per user |
| `devices` | `POST` / `DELETE /devices` (Phase 13) | 20/min per user |
| `organization-uploads` | `POST /organization/profile/logo`, `POST /organization/expenses/{expense}/receipt`, `POST /organization/expenses` **with a receipt file** (Phase 14, D11) | 10/min per user, shared by the three; requests without a file are not counted |

**Failed logins per account (Phase 14, D4).** Independently of the route
limiters, 10 wrong passwords for one login identifier (phone normalized to
E.164, e-mail lower-cased) within 15 minutes — from any number of IPs —
lock that identifier: every further login answers 429 with `Retry-After`
(seconds until the window ends) without checking the password, including
the correct one. A successful login clears the count; attempts while locked
do not extend the lock. Unknown identifiers are counted and locked the same
way (no account enumeration through the lock). Logged as
`auth.login.failed` with reason `too_many_failures`.

**Wrong two-factor codes per account (Phase 16b).** 5 wrong second factors
(TOTP or recovery codes) for one Super Admin within 15 minutes — any
challenge, any IP, the management endpoints included — lock the second
factor for the rest of the window: 429 with `Retry-After` at
`POST /auth/two-factor/challenge`, on the management endpoints and at
`POST /auth/login` even with the right password. A correct code clears the
count. The operators get one Telegram warning per lock; logged as
`auth.two_factor.failed` with reason `too_many_failures`
([v1/auth.md](v1/auth.md#two-factor-authentication-super-admin)).

The per-IP caps are deliberately looser than the per-account ones: many
mobile users share one carrier IP (CGNAT), so throttling one attacked account
must not lock out everyone behind the same IP (tested).

## Idempotent writes (Phase 15)

Four writes accept an `Idempotency-Key` header: customer order placement
(`POST customer/factories/{factory}/orders`), staff manual orders
(`POST organization/orders`), order payments
(`POST organization/orders/{order}/payments`) and subscription payments
(`POST admin/factories/{factory}/subscription/payments`).

- The client generates one key per logical write (a UUID; 16–100 of
  `A–Z a–z 0–9 - _`) and sends the **same** key on every retry of that
  write — e.g. after a timeout, when it cannot know whether the first
  attempt was saved.
- Same key + same request (method, route parameters, body; key order in
  the body does not matter): the first response is returned again, byte
  for byte, with `Idempotent-Replayed: true`; nothing is written,
  audited or notified a second time.
- Same key + a different request: **422** `code: idempotency_key_reused`.
- A second request while the first is still running waits for it and
  then replays its result; after 10 s (`IDEMPOTENCY_LOCK_TIMEOUT_MS`) it
  answers **409** `code: idempotency_request_in_progress` + `Retry-After: 1`.
- A refused (4xx) or failed request stores nothing: the same key can be
  retried once the cause is fixed.
- The result is committed in the same transaction as the write, so a
  request that times out on the client still leaves either a completed
  key or nothing at all.
- Keys are scoped to the calling user and the operation; results are
  kept **24 hours** (`idempotency_keys`, pruned hourly by
  `idempotency:prune`); after that the key is unknown again.
- Without the header the endpoints behave as before (older clients).
  Other writes are not idempotent; payments and refunds stay bounded by
  the remaining amount / credit.

## Dependencies and outages (Phase 15)

| Dependency | Used for | When it is down |
|---|---|---|
| PostgreSQL | every record | API **500** `Server error.` (generic, nothing internal); `/up` 500 |
| Redis | every API request (global and named rate limits), cache, queue (notifications, push), scheduler heartbeat | API **503** `code: service_unavailable` + `Retry-After: 30` on every endpoint, public ones included; `/up` 500; the queue worker exits and is restarted by Docker; queued jobs persist (AOF) |
| Object storage (S3 / MinIO) | receipts, logos, avatars | uploads **503** `code: storage_unavailable` — nothing recorded, the previous file kept; everything else works (signed URLs are computed locally) |
| Queue worker | stored notifications, push | requests unaffected; jobs wait in Redis and run when the worker is back |

Only Redis connection failures become 503 (`ApiExceptionRenderer::isCacheOutage`);
every other unexpected failure stays a generic 500. No response names a
host, a connection string or a path. A Redis outage in the middle of a
request can surface after its database write was committed: idempotent
writes are safe to retry with the same `Idempotency-Key`.

## Contract tests (Phase 15)

`openapi.yaml` is checked against real responses, not only against the
route list: `tests/Feature/Contract/OpenApiResponseContractTest` calls all
136 operations (four roles, the full order / payment / subscription
lifecycle) and validates every response with `opis/json-schema` (a
**dev** dependency; nothing runs in production) — the status must be
documented for the operation, the content type declared, the body must
match its schema (required fields, types, nullability, enums, formats,
arrays, pagination), and it may not contain fields the schema does not
declare. Documented error responses (401, 403, 404, 422 validation and
rule codes, 429, 503 `storage_unavailable`, idempotent replays and key
reuse) are validated the same way. A self-test proves the validator
rejects drift. `ApiDocumentationTest` still pins routes = operations
(136 / 136) and the markdown references.

## Headers

Every API response carries `X-Request-Id` (echoing a well-formed incoming
value, otherwise a new UUID). Every response of the application — API,
`/up`, errors, 404s outside the API, 429s — carries (Phase 14, D8):

| Header | Value |
|---|---|
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `no-referrer` |
| `Cache-Control` | `no-store, private` |
| `Content-Security-Policy` | `default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'` |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), payment=(), usb=()` |
| `Cross-Origin-Resource-Policy` | `same-origin` |
| `Cross-Origin-Opener-Policy` | `same-origin` |

`Strict-Transport-Security` belongs to the TLS-terminating proxy (Phase 16).
The Super Admin web sets its own, stricter page headers (nonce CSP,
SUPER_ADMIN_WEB.md). The request id is attached to every log line written
while handling the request.

## Resource ids

Numeric route ids (`{order}`, `{customer}`, `{factory}`, …) must be a
positive integer of at most 18 digits (`[1-9][0-9]{0,17}`); notification
ids are UUIDs. Anything else — letters, `0`, leading zeros, signs,
exponents, values beyond a PostgreSQL `bigint` — matches no route and is a
plain 404 before any database query (Phase 14, D1).

## Cross-origin (CORS)

Browsers may call the API only from the origins listed in
`CORS_ALLOWED_ORIGINS` (comma-separated exact origins; **empty by default**).
Credentials are never allowed (authentication is by bearer token only);
allowed request headers are `Accept`, `Accept-Language`, `Authorization`,
`Content-Type`, `X-Request-Id`; exposed response headers `X-Request-Id`,
`Retry-After`, `Content-Disposition`. The mobile apps are not browsers and
the Super Admin web calls the API from its server, so production needs no
origin; Docker development lists the Flutter web origin
`http://localhost:8099` (Phase 14, D2).

## Client IP and proxies

`X-Forwarded-For` / `X-Forwarded-Proto` are honoured only when the direct
peer is listed in `TRUSTED_PROXIES` (comma-separated IPs or CIDR ranges;
empty by default = trust nobody; a wildcard or anything that is not an IP
/ CIDR is refused at request time). The forwarded host and port are never
trusted. Per-IP rate limits and security logs therefore always use the real
client address or the peer's. Docker development trusts only the Super
Admin web container (`172.31.254.2`, its own network), which forwards the
browser's address; production proxy addresses are set in Phase 16
(Phase 14, D5).

## Authorization order

For every authenticated route the checks run in this order: token
(401) → account active (403) → role for the surface (403) → factory
membership / tenant (403) → record lookup inside the tenant (404) →
permission (403) → subscription / plan (403). A refused role or a
suspended account is therefore 403 whether or not a requested id exists
(Phase 14, F13).
