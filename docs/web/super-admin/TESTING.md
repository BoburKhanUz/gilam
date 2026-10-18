# Super Admin web — testing and verification (Phase 12)

## Backend (Laravel)

`backend/tests/Feature/Platform/` — 13 tests for the Phase 12 API additions
(G1–G6): dashboard state counts equal `Entitlements` on each factory's
latest term, plan distribution, Asia/Tashkent period boundaries and the
zero-filled month series, new / cancelled / expired terms, employees at
limit, ledger totals = rows with period / factory / plan (incl. `none`) /
method filters, the plan snapshot surviving a plan change (D4), audit
withholding of factory-internal details and actor names (D2), audit
filters, the 8-hour Super Admin token vs 30 days for other roles (D3), the
factory plan filter and the feature catalogue, roles (owner / employee /
customer 403, anonymous 401), reads writing no audit, bounded queries
(dashboard: 10 domain queries, the whole request ≤ 16 asserted).

Mutation testing: 41 mutants over the new code (aggregation, filters,
scopes, withholding, TTL, snapshot, catalogue, route middleware) — **41/41
killed** (two survivors of the first run were killed by sharper tests: the
latest-term selection and cancellations counted by `cancelled_at`).

Full suite: `docker compose exec app php artisan test` — see PROJECT_STATE.

## Web unit / component tests (Vitest)

```bash
cd frontend && npm test
```

144 tests (Phase 16c; 110 in Phase 16b, 75 in Phase 12): session sealing (round trip, tamper, wrong key, expiry, fresh
IV), the API transport (envelope, pagination, 422 fields, codes,
`Retry-After`, unreachable API, non-JSON), error mapping for 401 / 403 /
404 / 409 / 422 / 429 / 5xx / network, validation rules mirroring the API,
Tashkent date and soʻm formatting, form → request bodies (catalogue-driven
plan features, `features.*` error mapping, payment `paid_at` in +05:00),
CSRF origin checks and redirect targets, `proxy.ts` (production CSP without
`unsafe-inline` / `unsafe-eval`, per-request nonce, login redirect), the
login / logout / expired route handlers (sealed HttpOnly SameSite=Strict
cookie; owner / employee / customer refused **and their token revoked**;
401 / 403 / 429 / network mapping; cross-site refused; no-JS redirects),
components (state badges with text + icon, form validation blocking the
request, API field errors with the input kept, no double submit,
confirmation dialog labelling / cancel / single run, pagination, error
state), uz / ru dictionaries (same keys, placeholders, no revenue wording)
and an **API contract test** against captured admin responses
(`tests/fixtures/`).

Phase 16b adds: the sealed two-factor challenge (round trip, never in
clear, a session never opens as a challenge nor the reverse, expiry,
tamper, foreign key); the login route's 202 (challenge cookie HttpOnly,
SameSite=Strict, ≤ 5 minutes, no session, no `auth/me` call; no-JS
redirect); the `/auth/two-factor` route (code with spaces stripped,
recovery code, session only for a Super Admin with any other account's
token revoked, wrong code keeps the challenge, 401 clears it and goes back
to the password, 429 with the wait, cross-site refused, empty code and
start-over without an API call, no-JS redirects); `api()` sending
`two_factor_setup_required` to `/security`; the QR code (square modules
only, quiet zone, the three finder patterns); the code step of the login
form (focus, client checks, recovery code alone, expiry back to the
password, start over); the security panel (set-up with the grouped key
and QR code, recovery codes shown once and focused, "saved" refreshes;
six-digit check before any request; low-codes warning; regenerate and
turn-off dialogs); the code and code-or-recovery-code rules.

Phase 16c adds the error reports (`tests/unit/error-report.test.ts`,
`client-error-report.test.tsx`): the DSN parsing (endpoint, key, prefix;
refused shapes), the message scrubbing (the API's rules), the stack parser
(V8 and Firefox/Safari, oldest first, queries dropped, 50 frames), the
event (method and path only, route, digest, environment, release, the
cause chain innermost first, nothing personal in the JSON, thrown objects
never serialized), the sender (nothing without a DSN, one envelope with
the key and a timeout, never throws, one digest twice is sent once, 30 a
minute), `onRequestError` (never the headers), the client-error action
(nothing without a session, bounded values, paths only) and the error
boundary (reports a browser error, leaves a digest to the server).

## End-to-end + accessibility (Playwright + axe)

**Always against a throwaway database (Phase 15, QF3)** — the suite never
writes to the development database:

```bash
docker compose up -d            # postgres, redis, minio, app image
cd frontend && npm run e2e      # = bash e2e/run-isolated.sh [playwright args]
```

`e2e/run-isolated.sh` creates `carpet_platform_e2e_<run>` on the Docker
PostgreSQL, migrates and seeds it (Super Admin and demo accounts with
passwords generated for that run only), serves the API on it from its own
container (`127.0.0.1:8191`, own Redis prefix, synchronous queue), builds
and serves the web app against that API (`127.0.0.1:3191`), runs
Playwright, and — also after a failure or Ctrl-C — removes the web server,
the container, the database and the run's Redis keys. Ports:
`E2E_API_PORT`, `E2E_WEB_PORT`; skip the build with `E2E_SKIP_BUILD=1`.
The run's API allows 1000 requests a minute per user
(`API_RATE_LIMIT_PER_USER`): as one Super Admin the suite makes about 140
in its first minute, over production's 120, and a fast run (CI) got 429
answers. Every other limit is as in production; backend tests cover the
120.
Running Playwright directly (`npm run e2e:playwright`) is refused unless
`E2E_ISOLATED=1`, which only the script sets. Playwright is the
environment's (D10); `@axe-core/playwright` is a dev dependency.

The development database was cleaned once (2026-10-01) of the earlier
runs' residue after a backup: 9 `E2E Wash …` factories with their owners,
subscriptions, subscription payments, notifications and audit entries,
and their 18 `E2E_T…` / `E2E_P…` plans — each verified to be a Playwright
artifact with no order, customer, payment, service or employee depending
on it (PHASE_15_QA_FINAL.md).

28 tests (serial; in the throwaway database they create plans `E2E_T…` /
`E2E_P…` and a factory `E2E Wash …`):

- **auth** — protected page → login with `next`; empty fields refused
  before any request; wrong password; a factory owner refused with no
  session; Super Admin: HttpOnly + SameSite=Strict cookie, ≤ 8 h, not
  readable by `document.cookie`, no token or API URL in the page, return
  to the requested page, logout ends the session; forged cookie ignored.
- **admin** — dashboard figures, period switch, API-refused period (error
  state + retry); uz ⇄ ru; plan validation, creation from the catalogue,
  the API's duplicate-code error with input kept, edit; deactivate /
  activate with a cancelled confirmation first; factory + owner creation
  with validation; list search / plan filter / empty state; the
  subscription lifecycle (payment validation and recording, plan change,
  cancel at period end, cancel now, re-assignment requiring a first
  payment); owner suspend (reason required) / activate / password reset
  (mismatch refused) / edit; factory edit / suspend / activate; payments
  ledger (factory filter, plan snapshot per payment, totals, "plan not
  recorded"); audit (platform entry details, factory entries withheld);
  not-found pages.
- **axe** WCAG 2.1 A / AA on every screen and on open dialogs — zero
  violations; any console error or CSP violation fails a test.
- **navigation** (Phase 15, QF8; `e2e/navigation.spec.ts`) — refresh and
  direct URLs on every protected page and a factory detail; back / forward
  through the history; no horizontal scrolling at 390 px; logout in one
  tab ends the session in another; a session revoked or expired **on the
  server** (token deleted / `expires_at` in the past, in the throwaway
  database) sends the next request to sign-in with the expired notice and
  the cookie removed; a form submitted after the session ended creates
  nothing; an unreachable API (the run's API container paused) shows the
  error state, and retry recovers. A page passes only with its data: an
  error state (a refused or failed API request) fails the refresh,
  history and 390 px checks, not just a missing heading. With the data
  loaded, the 390 px check found the dashboard chart's hidden table
  (its figures for screen readers) widening the page by 58 px once
  payments were recorded; the table is now hidden by a wrapper. The
  session tests sign in as a second Super Admin seeded for the run
  (`E2E_ADMIN2_*`), so the shared session of the other tests is
  untouched.
- **customers** (Phase 16b, in `admin.spec.ts`) — exact lookup only, the
  password reset dialog.
- **two-factor** (Phase 16b; `e2e/two-factor.spec.ts`) — a third Super
  Admin of the run (`E2E_ADMIN3_*`) turns two-factor on (the key read from
  the page, codes computed by the test as an authenticator app would),
  sees the ten recovery codes once; the password alone then leads to the
  code step (no session cookie yet, the challenge cookie HttpOnly and
  SameSite=Strict); a wrong code is refused, the right one signs in; a
  recovery code signs in once; new recovery codes replace the old ones;
  turning it off with a recovery code lets the password alone sign in
  again. axe on the security page (off, set-up, recovery codes) and on the
  code step.

Result (Docker stack, throwaway database): **28 passed** (19 + 8 navigation + 1 two-factor).

## Live verification (Phase 12 checks 1–16)

Scripted against the Docker stack (API + web), with independent SQL
cross-checks; credentials from files. **28 / 28 passed**:

| # | Check | Result |
|---|---|---|
| 1 | Super Admin login (web: sealed cookie; API: 8-hour token; other roles 30 days) | pass |
| 2 | Owner and employee tokens → 403 on every admin endpoint, reads and writes | pass |
| 3 | Customer token → 403; no token → 401 | pass |
| 4 | Factory list: API total = SQL count; web lists them | pass |
| 5 | Factory detail (API + web) | pass |
| 6 | Plan list (API + web) | pass |
| 7 | Plan creation | pass |
| 8 | Plan update (features merge) | pass |
| 9 | Plan deactivation / activation | pass |
| 10 | Factory creation on a trial plan; plan change | pass |
| 11 | Manual payment; plan snapshotted on the row (SQL) | pass |
| 12 | Immediate cancellation → cancelled, read-only; again → 422 `no_live_subscription` | pass |
| 13 | Dashboard = API = SQL (factories, payments received in the period, state counts sum to factories); web shows the same numbers | pass |
| 14 | Ledger totals = Σ rows = SQL = by-plan = by-method; web total; every row belongs to its subscription's factory | pass |
| 15 | Factory-internal audit: no metadata / actor names; no customer names or phones in the audit API or page; owners still see only their own subscription without internal fields | pass |
| 16 | Audit entries for every administrative action (plan created / updated / deactivated / activated, factory created, plan changed, payment recorded, cancelled); reads write none | pass |

## Security scan

- Client bundles (local build and the Docker image): no session secret,
  no API URL, no token field names; the image has no secret in its files
  or environment.
- Source: no `dangerouslySetInnerHTML`, `NEXT_PUBLIC_`, `localStorage` /
  `sessionStorage`, `eval`, or logging of requests / tokens.
- Tracked files: no `.env`, `.env.local`, sign-in state (`e2e/.auth/` is
  ignored), keys or tokens.
- Headers verified on the Docker service (CSP with nonce, DENY framing,
  nosniff, no-referrer, Permissions-Policy, COOP, no-store).
- CSRF: a Server Action posted with a foreign `Origin` is aborted by
  Next.js; cross-site login / logout are refused (unit + e2e).
- XSS: HTML / script payloads stored in factory fields render escaped.
- IDOR: every id goes to the API, which authorizes (checks 2, 3, 15).
- Transport: the Next.js server calls the API over the internal Docker
  network (plain HTTP in development); TLS termination is Phase 16.

## Screenshots

Full matrix — 1280×800, 1440×900, 1024×768, 768×1024 × dashboard,
factories, factory detail, plans, plan form, subscription, payment form,
loading, empty, validation error, API error, confirmation dialog — plus
Russian at 1280 and an unreachable-API state: 56 captures, **no horizontal
overflow, no console errors**. Issues found and fixed: a hidden table
label widening the page at 768 px, the stacked navigation absorbing spare
height on short pages at 768 px, label columns squeezing values, unequal
button sizes, a stretched single-month chart bar. Representative set:
[SCREENS.md](SCREENS.md).
