# Phase 14 — Security Audit

Status: **audit approved (2026-09-30) — implemented** (as built:
`PHASE_14_SECURITY_FINAL.md`). The
audit itself changed no application code. Every statement below was
verified by reading the code at `15a2adf` and, where marked *live*, by
probing the Docker stack (`PUSH_DRIVER=log`, demo data). The owner's
decisions are recorded in §13a; the as-built result is
`PHASE_14_SECURITY_FINAL.md`.

## 1. Baseline

| Item | Value (Phase 13, `15a2adf`) |
|---|---|
| Backend tests | 660 passed, 17,570 assertions. Re-run for this audit: the first run (while the live probes had just finished) reported 1 failure whose name was not captured; three further full runs passed 660 / 660 — recorded as an unidentified intermittent failure to watch in Phase 14 |
| API routes / OpenAPI operations | 136 / 136 |
| Migrations | 31, none pending |
| Mutation (Phase 13) | 78 / 78 killed |
| Live checks (Phase 13) | 32 / 32 |
| Flutter | core 15, customer 76, organization 89; analyze clean |
| Docker | 8 / 8 healthy (web profile) |
| Dependency advisories | `composer audit`: none; `npm audit --omit=dev` (frontend): 0 |

Route surfaces (136): `auth` 5 (2 public), `factories` 4 (public),
`admin` 25, `organization` 79, `customer` 17, `notifications` 4,
`devices` 2.

## 2. Scope (inspected)

Repository structure; MASTER_ARCHITECTURE, BUSINESS_RULES, AUTHENTICATION,
FACTORY_MANAGEMENT, CUSTOMER_MANAGEMENT, ORDER_MANAGEMENT, SUBSCRIPTION_SAAS,
SUPER_ADMIN_WEB, PHASE_13 docs; `.env.example` files; `docker-compose.yml`;
nginx `default.conf`; `bootstrap/app.php` (middleware, priorities,
exception rendering); all middleware (`active`, `role`, `tenant`,
`writable`, `feature`, security headers, request id, JSON); policies
(`OrderPolicy`, `CustomerAddressPolicy`); `Gate::before` permission
resolution; `TenantContext`, `BelongsToFactory`, membership resolver;
every model's `$fillable` / `forceFill` use; all Form Requests
(prohibited fields, `exists` / `unique` rules); controllers of every
surface; API Resources exposing signed URLs; `SingleFileCollection`
(uploads, object keys, signing); notification / device code (Phase 13);
subscription gates and employee limit; payments / refunds / payment
gateway contract; Sanctum and token issuance / revocation; rate
limiters; security logging; Super Admin web (`proxy.ts`, session
sealing, login / logout route handlers, Server Actions, headers); both
Flutter apps and `carpet_mobile_core` (token storage, API client, push,
deep links, manifests, logging).

Live probes (scratchpad `p14_probe.py`, `p14_mass.py`): 43 cross-tenant
object routes, mass-assignment on 10 write endpoints and 5 more in the
first probe, role / permission boundaries, subscription gates, customer
isolation, notifications / devices, 9 malicious avatar files + 6
logo / receipt files, private bucket access, headers, CORS, malformed
input, malformed ids on 14 routes, login rate limit.

## 3. Authentication matrix (current behaviour)

| Aspect | Behaviour | Evidence |
|---|---|---|
| Login | phone or e-mail + password; constant-time (dummy hash for unknown accounts); suspended → 403 only after a correct password | `AuthenticateUser` |
| Tokens | Sanctum personal access tokens, prefix `cp_`, stored hashed, abilities `*`; expiry on the token: 30 days (staff, customers), **8 hours Super Admin** | `User::issueAccessToken`, `config/platform.php` |
| Token transport | `Authorization: Bearer` only; never in URLs; no cookie authentication on the API (`statefulApi()` not enabled) | `bootstrap/app.php`, `ApiClient` |
| Logout | deletes the current token; its push devices cascade (FK) | `AuthController::logout`, Phase 13 |
| Password change | current password required; every **other** token revoked | `ChangePassword` |
| Suspension (user) | every request refused by `active` at once; staff suspension (owner / Super Admin) also deletes all tokens | `EnsureUserIsActive`, `StaffAccounts::suspend` |
| Password reset by owner / Super Admin | sets a new password, deletes all tokens | `StaffAccounts::resetPassword` |
| Employee deactivated (`employees.status = inactive`) | user stays active, **tokens stay valid**; organization routes 403 (no membership); `auth/me`, `notifications`, `devices` still work | F3 |
| Employee deleted | account suspended + tokens deleted | `ManageEmployee::delete` |
| Factory suspended | owner and employees: organization routes 403 (no membership); tokens stay (reactivation restores access); `notifications`, `devices` still work | F3 |
| Super Admin | same login endpoint; separate short TTL; Super Admin web keeps the token server-side only (sealed cookie) | SUPER_ADMIN_WEB D1, D3 |
| Mobile storage | token in Android Keystore / iOS Keychain (`flutter_secure_storage`); expiry checked before any call; cleared with personal cache on sign-out and on any 401 | `SecureTokenStorage`, session controllers |
| Token exposure | never logged (security log keeps ids, identifier HMAC fingerprints, IP); not in fixtures (Phase 13 scan); not in bundles | `LogSecurityEvent`, Phase 13 scan |
| Rate limits | login 5 / min per identifier + IP and 30 / min per IP; register 5 / min, 30 / h per IP; password change 5 / min per user | F4, F5 |

## 4. Authorization matrix

Legend: ✔ allowed, ✖ refused (status), P = needs the named permission
(owner has every permission; employee only granted ones; `employees.create
/ update / delete` are owner-only and cannot be granted).

| Surface / action | Customer | Employee | Owner | Super Admin | Mechanism |
|---|---|---|---|---|---|
| `auth/*` (me, logout, change-password) | ✔ own | ✔ own | ✔ own | ✔ own | `auth:sanctum` + `active` |
| `factories/*` directory, estimate | public | public | public | public | throttle `estimates` |
| `customer/*` profile, addresses, orders | ✔ own only (404 otherwise) | ✖ 403 | ✖ 403 | ✖ 403 | `role:customer`; ownership queries + `OrderPolicy` / `CustomerAddressPolicy` |
| `notifications/*`, `devices` | ✔ own | ✔ own (also when deactivated — F3) | ✔ own (also when factory suspended — F3) | ✖ 403 | `role:customer,factory_owner,employee`; `for($user)` scoping |
| `organization/*` read | ✖ 403 | P, own factory | ✔ own factory | ✖ 403 | `role` + `tenant` + `can:<permission>` + global tenant scope |
| `organization/*` write | ✖ 403 | P + writable subscription | ✔ + writable subscription | ✖ 403 | + `writable` (403 `subscription_read_only`) |
| analytics / exports | ✖ | P + plan feature | ✔ + plan feature | ✖ | `feature:analytics` / `feature:exports` (403 `feature_not_in_plan`) |
| employees create / update / delete / access | ✖ | ✖ 403 (owner-only) | ✔ | ✖ | `Permission::isOwnerOnly` |
| `admin/*` (plans, factories, owners, subscriptions, payments, dashboard, audit) | ✖ 403 | ✖ 403 | ✖ 403 | ✔ | `role:super_admin` |

Live verification: every admin GET → 403 for customer, owner, employee;
owner → 403 on subscription assign / payment / cancel; customer → 403 on
organization; Super Admin → 403 on organization, customer and
notifications; staff → 403 on the customer surface; no token → 401 on
every surface; employee with `payments.*` only → 403 on 9 other
organization lists; employee with `customers.*` only → 403 on 6 others
and on a customer's payments (needs `payments.view` too); employee →
403 creating employees.

Authorization is not controller-only: every organization route carries
`can:<permission>` in the route file; the permission is answered by
`Gate::before` from the server-resolved membership (`TenantContext::allows`
also compares the user id). `Gate::before` grants the Super Admin every
ability, but the `role` middleware keeps the Super Admin out of the
customer and organization surfaces, so this never applies there.

## 5. Tenant isolation matrix

Mechanism for every tenant-owned model: `BelongsToFactory` (global scope on
`factory_id` from `TenantContext`, set by `tenant` middleware **before**
route-model binding — `prependToPriorityList`), refusal of writes naming
another factory (`CrossTenantWriteException`), `factory_id` immutable,
composite foreign keys in PostgreSQL (Phase 3).

| Resource | Tenant owner | Authorization mechanism | Live cross-tenant result |
|---|---|---|---|
| orders (+ items, measurements, finalize, workflow, discount, calculation) | factory | global scope + `can:orders.*`; items via `$order->items()` | GET / PATCH / PUT / POST / DELETE × 14 → **404**; data unchanged |
| order payments / refunds | factory | via bound order + `can:payments.*` | GET / POST × 3 → **404** |
| factory customers (+ statistics, block, orders, payments) | factory | global scope + `can:customers.*` | × 8 → **404**; `factory_customer_id` of another factory in a new order → 422 (tenant-scoped `exists`) |
| services, prices | factory | global scope + `can:services.*` / `pricing.*` | × 6 → **404** |
| employees, permissions, access actions | factory | global scope + owner-only | × 7 → **404** (incl. suspend, reset-password, revoke) |
| expenses, receipts | factory | global scope + `can:expenses.*` | × 4 → **404** |
| payments journal, dashboard, analytics, exports, activity, audit log | factory | global scope in the query objects | own factory only (tests since Phases 9–11) |
| subscriptions, subscription payments | factory | read: `organization/subscription` (own); write: Super Admin only | owner → 403 on admin subscription routes |
| notifications | recipient user | `UserNotification::for($user)` | other user's id → **404** (customer ↔ customer, employee ↔ owner, owner ↔ other owner) |
| device tokens | user + session | caller-scoped delete; session FK | customer B cannot delete customer A's device; a known token can be *moved* (F7) |
| media (logo, avatar, receipt) | owner model | no download endpoint; signed URL only from the owning resource; keys `factories/{id}/…`, `customers/{profile}/avatar/…`, random UUID names | bucket listing / unsigned object → **403** |
| customer addresses | customer | `CustomerAddressPolicy`; order placement resolves ids through the caller's own address book | other customer's address id → 404; in an order → 422 |
| audit logs | factory / platform | global scope; admin view withholds factory-internal details (Phase 12 D2) | tests (Phase 12) |

Query parameters: list filters with foreign ids return only own rows
(live: `orders?customer_id=<foreign>&factory_id=<foreign>` → own data);
`per_page` bounded (422 above 100); search terms are bound parameters
(no raw interpolation of input anywhere — every `*Raw` call interpolates
internal column names / formulas only).

## 6. API security matrix

| Category | Auth | Authorization | Rate limit | Validation |
|---|---|---|---|---|
| auth login / register | public | — | 5 / min identifier+IP & 30 / min IP; 5 / min & 30 / h IP | Form Requests; `role`, `status` prohibited on register (live 422) |
| auth me / logout / change-password | token | own | api 120 / min; change-password 5 / min | current password, `Password::defaults()` |
| public directory, estimate | public | visible factories only | api 60 / min IP; estimate 30 / min | bounded params |
| customer | token + `role:customer` | ownership | api; orders 10 / min; uploads 10 / min | prohibited fields (live: `role`, `status`, `user_id`, `phone` → 422) |
| notifications / devices | token + role | own rows | api; devices 20 / min | `user_id` prohibited; token format |
| organization | token + role + `tenant` | `can:` per route + scope | api 120 / min; exports 10 / min | prohibited `factory_id`, `owner_id`, `status`, `role`, `user_id`, totals, payment `type` / `status` (live: 10 endpoints → 422, DB unchanged) |
| admin | token + `role:super_admin` | Super Admin only | api 120 / min | Form Requests |

Response exposure: 404 / 405 / 5xx messages are generic; 4xx messages come
from our own code. Stack traces only with `APP_DEBUG=true` (F1, F9).

Headers (live): API `X-Content-Type-Options: nosniff`, `X-Frame-Options:
DENY`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store, private`,
`Server: nginx` (no version, `server_tokens off`), no `X-Powered-By`; nginx
denies dotfiles (`/.env`, `/.git` → 403); no `/storage` link, no
Telescope / Horizon / phpinfo (404). Missing on the API: CSP,
`Permissions-Policy`, CORP / COOP (F8). HSTS belongs to the TLS proxy
(Phase 16). CORS: `Access-Control-Allow-Origin: *` (F2).

## 7. File upload audit

| Upload | Endpoint | Controls | Live |
|---|---|---|---|
| customer avatar | `POST customer/profile/avatar` | `image`, `mimes:jpg,jpeg,png,webp` (content-sniffed), 2 MB, 64–4096 px, throttle 10 / min | `shell.php`, `shell.php.jpg`, script SVG, HTML, `../../etc/passwd.png`, NUL-byte name, 3 MB JPEG, 1×1 PNG, ZIP → all **422**; 11th request → 429 |
| factory logo | `POST organization/profile/logo` | same rules, `can:factory.manage`, writable | PHP / HTML / SVG → **422** |
| expense receipt | `POST organization/expenses` (multipart) and `…/{expense}/receipt` | `mimes:jpg,jpeg,png,webp,pdf`, 5 MB, `can:expenses.*` | PHP / HTML / SVG → **422** |

Stored name `Str::uuid().'.'.$file->extension()` (extension from the
content, never the client name); directory built server-side with the
tenant id; the client file name is kept only as metadata (truncated to
255). Previous files are deleted after commit; uploads are removed if the
transaction fails. Nothing is ever served from the application host.
Archives are not accepted (no zip-bomb surface). Accepted PDFs are served
only as signed URLs from the storage origin, not from the API origin.

## 8. Storage audit

- Bucket private: listing and unsigned object reads → **403** (live).
- Every URL is a presigned GET, **30 minutes**, generated only while
  rendering a resource the caller may already read (own avatar; logos of
  public or own factory; receipts with `expenses.view`). No endpoint takes
  a storage path or media id from the client.
- Signed against `AWS_PUBLIC_ENDPOINT` (Phase 13); the internal
  `minio:9000` host never appears in responses.
- Keys reveal factory / profile ids and a random UUID only.
- Presigned URLs cannot be revoked before expiry (S3 property); deleting a
  file removes the object.

## 9. Mobile security audit

| Area | Finding |
|---|---|
| Token | secure storage (Keystore / Keychain); expiry checked; cleared on sign-out and 401; never logged (`ApiException.toString()` has kind / status / code only) |
| Transport | release manifests `usesCleartextTraffic="false"`; cleartext only in debug / profile manifests; production config refuses non-https API URLs (`AppConfig`) |
| Local data | read-through cache (first pages, profile, user) in SharedPreferences, removed on sign-out; **Android auto-backup not disabled** (F10) |
| Push | FCM token registered after sign-in, removed before sign-out; server-side credentials never in the apps; builds without `google-services.json` keep push off |
| Deep links / pushes | only the launcher intent filter (no web / app links); push taps route by `order_id` / type through the router, whose permission guard applies; the API re-checks everything |
| Logs | `debugPrint` of push errors (no tokens / payloads); analytics only in development |
| Bundles | no bearer tokens, service accounts or secrets (Phase 13 scan) |

## 10. Super Admin audit

- API: `admin/*` only for `super_admin` (live 403 for the other three
  roles; 401 without a token); 8-hour tokens.
- Web (Next.js BFF): the token stays on the server, sealed in an
  AES-256-GCM cookie, `HttpOnly`, `SameSite=Strict`, `Secure` in
  production; non-admin logins are refused **and their token revoked**;
  login / logout route handlers check `Origin` (or `Sec-Fetch-Site:
  same-origin`); Server Actions carry Next.js' origin check; nonce CSP
  (`script-src 'self' 'nonce-…' 'strict-dynamic'`, `frame-ancestors
  'none'`, `form-action 'self'`), `X-Frame-Options`, `nosniff`,
  `no-referrer`, `Permissions-Policy`, COOP, `poweredByHeader: false`;
  `safeNext` blocks open redirects; server-only config (API base URL,
  session secret ≥ 32 chars) never reaches the bundle.
- Gap: all Super Admin web logins reach the API from the frontend
  container's IP (F5): the security log records that IP instead of the
  administrator's, and all web logins share one per-IP login bucket.

## 11. Findings

Severity scale: Critical / High / Medium / Low / Info. No Critical or High
finding was found: no cross-tenant access, privilege escalation, mass
assignment, dangerous upload or token leak could be demonstrated.

| # | Severity | Area | Summary |
|---|---|---|---|
| F1 | **Medium** | API / info disclosure | malformed or out-of-range ids → 500 with SQL in debug |
| F2 | **Medium** | CORS | any origin allowed (`*`) |
| F3 | **Medium** | Authorization (staff) | deactivated employees / staff of suspended factories keep `notifications`, `devices`, `auth/me` |
| F4 | **Medium** | Rate limiting | no per-account login limit across IPs |
| F5 | **Medium** | Rate limiting / audit | no trusted-proxy configuration; BFF hides the client IP |
| F6 | Low | Enumeration | registration and staff creation reveal registered phones / e-mails |
| F7 | Low | Push devices | a known FCM token can be re-registered by another account |
| F8 | Low | Headers | API lacks CSP / Permissions-Policy / CORP / COOP |
| F9 | Low | Configuration | nothing prevents `APP_DEBUG=true` in production |
| F10 | Low | Mobile | Android auto-backup includes the personal cache |
| F11 | Low | Rate limiting | organization uploads and admin writes only under the general limit |
| F12 | Info | Test coverage | no single route-by-route role × tenant matrix test |

### F1 — Malformed / out-of-range ids cause 500 (Medium)

- **Evidence (live):** `GET organization/{orders|customers|services|employees|expenses}/{abc | 99999999999999999999 | 1e3}`,
  `GET admin/factories/{…}`, `GET admin/factories/{…}/subscription` → **500**
  (`QueryException`: `invalid input syntax for type bigint` /
  `value … out of range for type bigint`); `GET factories/99999999999999999999`
  → 500 (`TypeError`, `int` parameter overflow); `GET admin/subscription-plans/99999999999999999999` → 500.
  Hand-resolved routes (`customer/orders/{id}`, `customer/addresses/{id}`,
  items, notifications, `factory-owners/{owner}`) correctly answer 404.
- **Current behaviour:** implicit route-model binding passes the raw
  segment to PostgreSQL; `whereNumber` constraints do not bound the value.
- **Impact:** with `APP_DEBUG=true` (development) the response contains the
  SQL statement, database host / port / name and file paths; in production
  a generic 500 (error-rate noise, alerting, easy log flooding) instead of
  the contract's 404. No authorization bypass (the tenant scope is still
  in the query).
- **Fix:** a global id pattern for bound parameters (`[1-9][0-9]{0,18}`)
  plus a bigint range guard, so any non-matching id is a 404 before
  reaching the database; add `int` bound for explicit int parameters.
  Obvious security fix — no business rule.

### F2 — CORS allows any origin (Medium)

- **Evidence (live):** preflight from `https://evil.example` → `204`,
  `Access-Control-Allow-Origin: *`, all methods / headers allowed;
  `config/cors.php` is not published (framework default).
- **Impact:** any website can script the API from a victim's browser. No
  cookie authentication exists, so a site cannot act as a user without a
  token; the risk is a token obtained elsewhere (e.g. phishing) being used
  from any origin, and least privilege being violated. None of the
  clients needs cross-origin access in production (mobile apps are not
  browsers; the Super Admin web calls the API server-side).
- **Fix:** publish `config/cors.php`, allowed origins from
  `CORS_ALLOWED_ORIGINS` (empty in production; the development Flutter web
  origin locally), credentials off. Needs **D2** (origin list).

### F3 — Deactivated staff keep non-tenant surfaces (Medium)

- **Evidence (code):** `ManageEmployee::deactivate` changes only
  `employees.status`; `ChangeFactoryStatus` changes only the factory; the
  `notifications` / `devices` group has no `tenant` middleware; the
  resolver refuses the membership only on `organization/*`.
- **Current behaviour:** a deactivated employee (or any staff of a
  suspended factory) keeps a valid token: `auth/me`, the notification
  history, marking read and registering push devices still work. Pushes
  are not sent to them (Phase 13 resolver).
- **Impact:** access to stored notification history (order numbers,
  subscription notices) after the owner removed access, contrary to the
  Phase 14 brief ("employee inactivity prevents notification access").
  Phase 13 D18 covered delivery only (contradiction C1).
- **Fix:** staff requests to `notifications` / `devices` require an active
  membership (the same resolver; 403 like the organization surface);
  optionally delete the user's devices on deactivation / factory
  suspension. Needs **D3**.

### F4 — No per-account login limit across IPs (Medium)

- **Evidence:** `auth-login` = 5 / min keyed `identifier|IP` and 30 / min per
  IP; nothing keyed by the identifier alone.
- **Impact:** a distributed attempt (many IPs) against one account is
  limited only by the number of IPs (5 guesses / min / IP). The password
  policy (8+ letters and numbers) is the only barrier.
- **Fix:** an additional per-identifier limit (e.g. 10 attempts / 15 min,
  429 with `Retry-After`), accepting that an attacker can then delay one
  user's login for that window. Business-facing → **D4**.

### F5 — Client IP not trustworthy behind proxies (Medium)

- **Evidence (live):** the app sees `172.18.0.1` (Docker gateway) for host
  traffic and `172.18.0.9` (frontend container) for every Super Admin web
  login; no `trustProxies()` configuration; the BFF does not forward the
  browser's address.
- **Impact:** in any proxied deployment every per-IP limiter (login 30 / min,
  register, anonymous API 60 / min) becomes one global bucket — any client
  can exhaust it for everyone (login lockout DoS); security logs record
  the proxy's IP (the Super Admin audit trail already does).
- **Fix:** configure trusted proxies from `TRUSTED_PROXIES` (default none);
  the BFF forwards `X-Forwarded-For` with the browser address and the API
  trusts only the frontend's network. Architecture → **D5** (production
  topology details remain Phase 16).

### F6 — Account enumeration (Low)

- **Evidence:** `auth/register` answers "The phone has already been taken";
  owners creating employees and the Super Admin creating owners get the
  same for any registered phone / e-mail. Login itself is uniform (401, dummy
  hash).
- **Impact:** confirms whether a phone number has an account (throttled
  5 / min, 30 / h per IP on registration).
- **Fix:** a neutral answer needs an OTP / verification flow, which is
  deferred (D4 of the master decisions). Accept and document → **D6**.

### F7 — Push token can be moved to another account (Low)

- **Evidence (live):** customer B registering customer A's FCM token moves
  the device to B (approved Phase 13 D17 "shared phone" rule).
- **Impact:** requires knowing the victim's FCM token (never exposed by the
  API; only readable on the device). The victim stops receiving pushes
  until the app re-registers (next start); the attacker receives only
  their own notifications.
- **Fix:** none proposed; keep D17. Document → **D7**.

### F8 — API security headers incomplete (Low)

- **Evidence (live):** API responses have nosniff / DENY / no-referrer /
  no-store but no `Content-Security-Policy`, `Permissions-Policy`,
  `Cross-Origin-Resource-Policy`, `Cross-Origin-Opener-Policy`.
- **Impact:** defence in depth for JSON responses opened directly in a
  browser.
- **Fix:** add `Content-Security-Policy: default-src 'none';
  frame-ancestors 'none'`, `Permissions-Policy` (all off),
  `Cross-Origin-Resource-Policy: same-origin`,
  `Cross-Origin-Opener-Policy: same-origin` in `SecurityHeaders`. Obvious
  → **D8**.

### F9 — Debug mode can reach production (Low)

- **Evidence:** development runs `APP_DEBUG=true` (backend `.env`); the
  renderer then includes exception class, message, file and line (seen
  through F1). Nothing refuses `APP_DEBUG=true` with `APP_ENV=production`.
- **Fix:** refuse to boot (or force debug off) when production and debug
  are combined; the development default stays. Obvious → **D9**.

### F10 — Android auto-backup includes personal cache (Low)

- **Evidence:** neither app sets `android:allowBackup` /
  `dataExtractionRules`; SharedPreferences hold the cached profile, user
  and first pages (tokens are in the Keystore and cannot be restored).
- **Impact:** personal data copied into cloud / device-transfer backups.
- **Fix:** `android:allowBackup="false"` (or extraction rules excluding
  shared preferences) in both apps; the language choice would then not
  survive a reinstall. → **D10**.

### F11 — Uploads and admin writes only under the general limit (Low)

- **Evidence:** logo, receipt and expense multipart uploads and all
  `admin/*` writes use only `api` (120 / min per user); customer uploads
  have 10 / min.
- **Impact:** an authenticated owner / employee can upload ~120 files (up to
  5 MB each) per minute into the bucket.
- **Fix:** apply the existing `customer-uploads`-style limit (10 / min per
  user) to organization uploads; no new admin limit (few, trusted users).
  → **D11**.

### F12 — Coverage gap: no global route matrix test (Info)

- **Evidence:** 26 feature test files cover cross-tenant cases per module,
  but no test enumerates every route × role × foreign id, so a new route
  missing `can:` or tenant binding would not be caught automatically.
- **Fix:** a matrix test built from `route:list`: every `organization/*`
  route with a foreign id → 404, every surface × wrong role → 403 / 401,
  every route declares a permission or is on an explicit allow-list. →
  **D12**.

## 12. Contradictions

| # | Contradiction | Sources | Resolution proposed |
|---|---|---|---|
| C1 | Brief: "employee inactivity prevents notification access"; Phase 13 D18 excludes inactive staff from **delivery** only and the implementation keeps their history readable | Phase 14 brief §9, PHASE_13 D18 | D3 |
| C2 | Brief: "do not add broad `*` CORS"; the repository already runs the framework default `*` | brief §17, framework default | D2 |
| C3 | Brief suggests limits for payments, subscriptions, admin, analytics; the architecture defines only the general limiter there | brief §15, AppServiceProvider | D11 (uploads only); no new business-facing limits otherwise |
| C4 | Permission names suggest `customers.view` guards customer data, but the approved order design shows customer name / phone / address on orders and in order search to anyone with `orders.view` | FACTORY_MANAGEMENT §3, ORDER_MANAGEMENT | keep (the order screen needs the contact for pickup / delivery); documented, no change unless the owner decides otherwise |
| C5 | Brief: "suspension removes / invalidates devices"; user suspension does (tokens deleted → devices cascade), factory suspension does not (tokens kept so reactivation restores access) | brief §9, SUBSCRIPTION / FACTORY_MANAGEMENT | D3 (membership check covers it without revoking tokens) |

## 13. Proposed decisions

**Obvious security fixes (no business rule changes):**

| # | Decision |
|---|---|
| D1 | F1: ids of bound routes must match `[1-9][0-9]{0,18}` and fit a PostgreSQL bigint; anything else is 404 before any query. Also bound explicit `int` parameters. |
| D8 | F8: add CSP `default-src 'none'; frame-ancestors 'none'`, `Permissions-Policy`, `Cross-Origin-Resource-Policy: same-origin`, `Cross-Origin-Opener-Policy: same-origin` to API responses (and `/up`). |
| D9 | F9: refuse `APP_DEBUG=true` when `APP_ENV=production` (boot fails with a clear message). |
| D12 | F12: add the route-matrix security test (all 136 routes) plus the Phase 14 regression tests listed in the brief §21. |

**Architecture changes:**

| # | Decision |
|---|---|
| D2 | F2: publish `config/cors.php`; `allowed_origins` from `CORS_ALLOWED_ORIGINS` (empty by default = no cross-origin browser access; development sets the Flutter web origin); no credentials. |
| D5 | F5: `trustProxies` from `TRUSTED_PROXIES` (default: none); the Super Admin BFF forwards the browser's address in `X-Forwarded-For`; Docker development trusts the frontend container network so admin logins log the real client IP. Production proxy addresses are set in Phase 16. |
| D10 | F10: disable Android backup of app data in both apps (`android:allowBackup="false"`). |

**Business-facing changes (need explicit approval):**

| # | Decision |
|---|---|
| D3 | F3 / C1 / C5: staff (owner, employee) calls to `notifications` and `devices` require an active factory membership (403 otherwise, same message as the organization surface); customers unchanged. Their devices are left in place (no pushes are sent; logout / suspension / 60-day pruning remove them). |
| D4 | F4: add a per-account login limit: **10 failed attempts per 15 minutes per identifier** (429 with `Retry-After`), in addition to the existing limits. |
| D6 | F6: accept registration / staff-creation enumeration until OTP exists; document. |
| D7 | F7: keep the D17 token-move rule; document the residual risk. |
| D11 | F11: organization uploads (logo, receipt, expense with receipt) limited to 10 / min per user (the customer-upload limit); no new admin limits. |

## 13a. Owner decisions (2026-09-30)

| # | Decision | Implementation constraint (as given) |
|---|---|---|
| D1 | **Approved** | — |
| D2 | **Approved** | no broad `*` CORS |
| D3 | **Approved** | enforce an active factory membership for owner / employee `notifications` and `devices` endpoints as documented |
| D4 | **Approved** | keep the existing IP-based throttling; add the per-account limit of 10 failures per 15 minutes with `Retry-After` |
| D5 | **Approved** | trust forwarded client IPs only from explicitly configured `TRUSTED_PROXIES`; never trust arbitrary `X-Forwarded-For` |
| D6 | **Deferred** | registration / staff-creation enumeration stays until the OTP / auth-recovery phase |
| D7 | **Keep** | the D17 shared-phone device-token behaviour stays exactly as approved in Phase 13 |
| D8 | **Approved** | must not weaken the Super Admin web CSP or security headers |
| D9 | **Approved** | prevent production startup with `APP_DEBUG=true` without breaking local development |
| D10 | **Approved** | — |
| D11 | **Approved** | must not break legitimate upload workflows |
| D12 | **Approved** | systematic authorization / tenant-isolation regression coverage, including the brief's §21 matrix |

General constraints: preserve all Phase 13 functionality; no unrelated
features or business rules; nothing from the deferred list (payment
gateway, OTP, password reset, e-mail / SMS / Telegram, notification
preferences, …).

## 13b. Found during implementation

### F13 — Role and account status checked after the record lookup (Low)

- **Evidence:** the route middleware ran as `auth → throttle → tenant →
  bindings → active → role → can`: the framework's priority list moved the
  tenant and route-model binding ahead of `active` / `role`, which are not
  in that list. Found by the D12 route matrix (wrong role × unknown ids).
- **Current behaviour (before the fix):** a signed-in customer, owner or
  employee calling `admin/factories/{id}`, `admin/factory-owners/{id}` or
  `admin/subscription-plans/{id}` got **404** for an id that does not exist
  and **403** for one that does; a suspended account with a still-valid
  token got 404 or 403 depending on the record. Tenant isolation was never
  affected (the tenant scope applied; another factory's ids were 404).
- **Impact:** an existence oracle for factory, owner-account and plan ids
  across surfaces for any signed-in user, contrary to the documented
  matrix (§4: ✖ 403). Low (ids of active factories are public in the
  directory; no data is returned).
- **Fix:** `active` and `role` added to the middleware priority list ahead
  of the tenant and binding (`bootstrap/app.php`): refusals are 403
  whatever the id. No business rule changes; only the status of requests
  that were already refused (404 → 403). Recorded here rather than folded
  silently into D12; regression-tested by `RouteMatrixTest` (existing and
  unknown ids for every refused route).

### Implementation notes

- **D1 bound:** the pattern is `[1-9][0-9]{0,17}` (at most 18 digits, always
  inside a PostgreSQL `bigint`), so no separate range guard is needed; ids
  of 19 digits (≥ 10¹⁸) are 404 — far beyond any sequence value.
- **D5 framework fallback:** Laravel's `TrustProxies` trusts **every**
  caller when no proxy is configured and the `Host` header ends in
  `.on-forge.com` / `.on-vapor.com` (or on Laravel Cloud). The Host header
  is client-controlled, so `TrustConfiguredProxies` replaces that
  resolution entirely: only `TRUSTED_PROXIES` counts (tested with a
  spoofed host).

## 14. Planned implementation (after approval)

1. D1 + D8 + D9 (API hardening) with regression tests.
2. D3 (membership check for staff on notifications / devices).
3. D2 + D5 (CORS, trusted proxies, BFF forwarding) with header / CORS tests.
4. D4 + D11 (rate limits) with 429 tests.
5. D10 (Android manifests) with a manifest check.
6. D12 route-matrix test + the brief §21 matrix (customer, employee,
   owner, Super Admin, cross-tenant, notifications, files, rate limits,
   headers).
7. Mutation testing of the changed security logic, live checks for the
   four roles incl. cross-tenant attempts, Flutter / web / Docker gates,
   `PHASE_14_SECURITY_FINAL.md`.

## 15. Live probe results (this audit)

| Probe | Result |
|---|---|
| 43 tenant-A object routes as tenant-B owner (GET / PATCH / PUT / POST / DELETE) | all 404; tenant-A orders unchanged (hash compare) |
| foreign `factory_customer_id` in order creation | 422 (tenant-scoped `exists`) |
| foreign ids in list filters | own rows only |
| malformed / huge ids on 14 routes | **500 on 8 routes (F1)**, 404 on 6 |
| mass assignment (15 endpoints: profile, settings, customers, services, orders, payments, employees, permissions, addresses, register, devices, expenses) | 422 or ignored; database unchanged |
| role boundaries (4 roles × surfaces, employees with partial permissions) | all refused as expected |
| subscription gates (read-only, feature) | 403 `subscription_read_only` / `feature_not_in_plan`; reads 200 |
| customer isolation (orders, addresses, address in order, notifications, devices) | 404 / 422; device not removable by others; token move = F7 |
| uploads: 9 avatar + 6 logo / receipt attacks | all 422; throttle 429 after 10 / min |
| private bucket (listing, unsigned object) | 403 |
| headers / banners | present as listed in §6; CORS `*` (F2) |
| malformed JSON, abusive `per_page`, SQL metacharacters | 422 / 200, no internals |
| login throttle | 429 after 5 attempts, `Retry-After` present |

Dev data created by the probes: one customer account `+998901404014`
("P14 Probe") and its notification / device rows (removed); every probe
session was logged out.
