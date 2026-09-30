# Phase 14 — Security: as built

Status: **implemented; every approved gate passed** (details below).
Audit, findings F1–F12, contradictions C1–C5 and the owner's decisions:
[`PHASE_14_SECURITY_AUDIT.md`](PHASE_14_SECURITY_AUDIT.md) (§13a decisions,
§13b the finding made during implementation, F13). This document records
what was built, how it is verified and what remains.

Baseline: Phase 13 at `15a2adf` — 660 tests / 17,570 assertions, 136 API
routes, 31 migrations. Phase 14 adds no route, no migration and no
business rule.

## 1. Decisions → implementation

| # | Finding | Decision | Built | Verified by |
|---|---|---|---|---|
| D1 | F1 malformed / huge ids → 500 with SQL (debug) | approved | Global route pattern `[1-9][0-9]{0,17}` for every bound id (`App\Http\Routing\RouteIds`, `Route::patterns` in `routes/api.php`); anything else matches no route → 404 before any query | `RouteIdTest` (every id route × 10 malformed values × 3 callers, zero queries; every route parameter constrained); live |
| D2 | F2 CORS `*` | approved | `config/cors.php`: `api/*`, origins only from `CORS_ALLOWED_ORIGINS` (empty default; Docker development: Flutter web `http://localhost:8099`), explicit methods / headers, credentials never | `SecurityHeadersTest` (off by default, only configured origin, no credentials, no wildcard, list parsing); live |
| D3 | F3 deactivated staff keep notifications / devices | approved | `member` middleware (`EnsureActiveMembership`) on `notifications/*` and `devices`: owners / employees need an active membership (same resolver and message as the organization surface); customers unchanged; tokens and devices kept | `StaffMembershipTest` (6 endpoints × inactive employee / suspended factory owner and employee; active staff and customers allowed; reactivation restores); live |
| D4 | F4 no per-account login limit | approved | `AuthenticateUser`: 10 failed logins per normalized identifier in 15 minutes (any IP) → 429 + `Retry-After` before the password is checked; success clears; unknown identifiers counted the same way; `auth.login.failed` reason `too_many_failures`; the existing per-IP route limits unchanged | `AccountLoginLimitTest` (10 cases); live (Retry-After counts down the 15-minute window) |
| D5 | F5 client IP not trustworthy | approved | `TrustConfiguredProxies` replaces the framework resolution: `X-Forwarded-For` / `-Proto` only from `TRUSTED_PROXIES` (IPs / CIDR, wildcard refused, host / port never trusted, no hosting-provider fallback). Super Admin web: drops browser `X-Forwarded-For` (unless `ADMIN_WEB_TRUST_FORWARDED_FOR=true` behind a proxy) and forwards the address it saw; Docker gives it a fixed address on its own network (`admin_web`, 172.31.254.2) which the API trusts | `TrustedProxiesTest` (10 cases incl. spoofed host); web unit tests (5); live: a client at 172.31.254.3 is logged as .3 through the web app, spoofed `6.6.6.6` ignored on both paths |
| D6 | F6 registration enumeration | **deferred** | unchanged until the OTP / auth-recovery phase | — |
| D7 | F7 push token move | **keep** | Phase 13 D17 behaviour unchanged | existing Phase 13 tests |
| D8 | F8 headers incomplete | approved | `SecurityHeaders` is global (every response incl. `/up`, 404s, 429s): nosniff, DENY, no-referrer, `no-store, private`, CSP `default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'`, Permissions-Policy (all off), CORP / COOP same-origin. nginx adds the same set to the responses it or PHP-FPM answers alone (denied dotfiles, unknown `*.php`) and hides the upstream copies. Super Admin web headers untouched | `SecurityHeadersTest`; live on API, `/up`, `/.env`, `/wp-login.php`, no duplicates; web `/login` keeps its nonce CSP |
| D9 | F9 debug in production | approved | `ProductionSafety::assertSafe` in `AppServiceProvider::boot`: `APP_ENV=production` + `APP_DEBUG=true` refuses to boot; every other environment unaffected | `ProductionSafetyTest` (boots the real application in a subprocess); live in the app container |
| D10 | F10 Android backup | approved | both apps: `allowBackup="false"`, `fullBackupContent="false"`, `dataExtractionRules` excluding every domain from cloud backup and device transfer | `android_manifest_test.dart` in both apps; debug APKs build |
| D11 | F11 organization uploads | approved | `organization-uploads` limiter (10 / min per user) on logo, receipt and expense creation; requests without a file are not counted | `OrganizationUploadLimitTest` (5 cases incl. shared budget, JSON not counted, nothing stored when refused); live |
| D12 | F12 no route matrix | approved | `RouteMatrixTest` (the whole route table × role × tenant) and `SecurityMatrixTest` (the brief's §21, one test per line) | see §3 |
| — | F13 (found by D12) | fixed as an obvious ordering fix, reported | `active` and `role` run before the tenant and the record lookup (middleware priority) | `RouteMatrixTest` (wrong role / suspended × existing and unknown ids → 403) |

Constraints honoured: Phase 13 behaviour preserved (full suite green); D6
not implemented; D7 unchanged; IP throttling kept alongside D4; forwarded
addresses only from configured proxies; the Super Admin web CSP and
headers untouched; production refuses debug while local development
boots; legitimate uploads unaffected (JSON expenses uncounted, 10 files a
minute); no new feature, business rule or deferred item.

## 2. Authorization and tenant isolation (as built)

Middleware order on every authenticated route: token (401) → account
active (403) → role for the surface (403) → factory membership / tenant
(403) → record lookup inside the tenant (404) → permission (403) →
subscription / plan (403). Staff on `notifications` / `devices` also need
the membership (D3). Ids that are not positive bigints never reach the
database (D1).

## 3. Test coverage added

| File | Tests | What |
|---|---|---|
| `Security/RouteMatrixTest` | 10 | 136 routes classified into 6 surfaces with their guards; anonymous → 401 everywhere; suspended accounts → 403 everywhere (existing and unknown ids); every role → 403 outside its surfaces (existing and unknown ids, nothing changed); all 46 organization id routes → 404 with another factory's ids for the owner and an all-permission employee (database snapshot unchanged) and 200 with own ids; customer id routes → 404 across customers; an employee without permissions → 403 on every organization route but `context`; every single permission opens only its own routes; owner-only routes refuse an all-permission employee |
| `Security/SecurityMatrixTest` | 29 | The brief's §21 line by line: customer (5), employee (5), owner (5 incl. subscription and payment isolation), Super Admin (4), cross-tenant lists (6 lists + activity, with a positive control), notifications (read, unread, mark read, mark all, register, remove, cross-user, cross-tenant), files (valid, extension, MIME, SVG, oversized, traversal, cross-tenant download, unauthorized delete), rate limits (login, exports, device registration, estimates, uploads), headers |
| `Security/RouteIdTest` | 4 | D1 |
| `Security/StaffMembershipTest` | 6 | D3 |
| `Auth/AccountLoginLimitTest` | 10 | D4 |
| `Security/TrustedProxiesTest` | 10 | D5 |
| `Security/SecurityHeadersTest` | 6 | D8, D2 |
| `Unit/Support/ProductionSafetyTest` | 4 | D9 |
| `Security/OrganizationUploadLimitTest` | 5 | D11 |
| web `tests/unit/forwarded.test.ts` | 5 | D5 (BFF) |
| mobile `android_manifest_test.dart` | 2 + 2 | D10 |

`phpunit.xml` pins `TRUSTED_PROXIES` and `CORS_ALLOWED_ORIGINS` to empty,
so tests never depend on the Docker environment.

Totals: backend **744 tests / 30,375 assertions** (660 before; 84 added),
Pint clean; web Vitest 80 / 80, tsc, eslint; mobile: core 15, customer 78,
organization 91 tests, analyze clean, debug APKs of both apps build (merged
manifest: `allowBackup="false"`, `fullBackupContent="false"`, extraction
rules).

## 4. Mutation testing (changed security logic)

51 mutants over `RouteIds`, the route files, `EnsureActiveMembership`,
`AuthenticateUser`, the upload limiter, `TrustConfiguredProxies`,
`bootstrap/app.php` (proxy, header and priority wiring),
`SecurityHeaders`, `ProductionSafety` and `config/cors.php`:
**50 killed, 1 equivalent**.

- First run 46 / 50; survivors TP4–TP6 showed three checks in
  `TrustConfiguredProxies::parse` shadowed by a redundant
  `IpUtils::checkIp`; it was removed, and TP4–TP6 plus a new TP10 (IPv6
  mask bound) are killed.
- AU11 ("attempts while locked extend the lock") is equivalent: Laravel's
  limiter fixes the window's end at the first hit, so extra hits cannot
  move it — no observable difference exists.

## 5. Live verification (Docker, development data)

- Audit probe re-run (4 roles, 43 cross-tenant routes, mass assignment on
  15 endpoints, 15 attack uploads, bucket privacy, headers, limits):
  **67 / 67**.
- Phase 14 probe (D1 ids on 10 routes, D2 four origins, D3 deactivate →
  6 refusals → reactivate, F13 on 14 cases, D8 on 4 response kinds, D11,
  D9 boot, D5, D4): **56 / 56**.
- Super Admin web e2e (Playwright, rebuilt image): **18 / 18**.
- `docker compose --profile web`: 8 / 8 healthy; `/up` 200; `infra:check`
  5 / 5; migrations 31, none pending (none added — nothing to roll back).

## 6. Known limitations

- **D6 (deferred):** registration and staff creation still say whether a
  phone / e-mail is taken (throttled) until the OTP / auth-recovery phase.
- **D7 (kept):** a known FCM token can be moved to another account.
- **D4 trade-off (approved):** anyone knowing a login identifier can keep
  that account locked for 15 minutes at a time; the lock answers the same
  generic 429 as every other limit.
- **D5 scope:** Docker development only (the web app's fixed address).
  Production proxy addresses, TLS and HSTS belong to Phase 16. In Docker
  the host itself appears as the network gateway (172.31.254.1) — the true
  peer for browsers on the host.
- **D1 bound:** ids of 19 digits (≥ 10¹⁸) are 404 although inside a
  bigint — unreachable by any sequence.
- nginx duplicates the API header list (`docker/nginx/conf.d/default.conf`);
  the two must be kept identical by hand — checked live, not in PHPUnit
  (the container cannot see the nginx configuration).
- Not covered by this phase: 2FA for the Super Admin, secret rotation,
  dependency / container scanning, WAF — Phase 16 or later.

## 7. Configuration

| Variable | Where | Default | Docker development |
|---|---|---|---|
| `CORS_ALLOWED_ORIGINS` | API | empty (no cross-origin browser access) | `http://localhost:8099` |
| `TRUSTED_PROXIES` | API | empty (trust nobody) | `172.31.254.2` (Super Admin web) |
| `ADMIN_WEB_TRUST_FORWARDED_FOR` | Super Admin web | `false` | `false` (browsers connect directly) |
| `APP_DEBUG` | API | — | `true` locally; refused with `APP_ENV=production` |
