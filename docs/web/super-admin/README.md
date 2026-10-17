# Super Admin web application (Phase 12)

The platform administrators' panel: factories and their owners, subscription
plans, factory subscriptions, subscription payments received, and the
platform audit log. Next.js 16 (App Router, TypeScript, React 19) in
[`frontend/`](../../../frontend). Design and decisions D1–D10:
[`docs/architecture/SUPER_ADMIN_WEB.md`](../../architecture/SUPER_ADMIN_WEB.md).
Screens: [SCREENS.md](SCREENS.md) · tests and verification: [TESTING.md](TESTING.md).

## How it works

```
Browser ──(sealed HttpOnly SameSite=Strict cookie)──▶ Next.js server ──(Bearer cp_…)──▶ Laravel /api/v1/admin/*
  no token, no API URL                                Server Components read,
                                                      Server Actions mutate
```

- **Session (D1).** `POST /auth/login` (route handler) signs in with
  `device_name: super-admin-web`, reads the role from `auth/me`, and
  **revokes the new token at once** for anyone who is not `super_admin`.
  The admin token is sealed with AES-256-GCM (key from
  `ADMIN_WEB_SESSION_SECRET`) into the `cp_admin_session` cookie: HttpOnly,
  SameSite=Strict, Secure outside local HTTP, expiring with the token
  (8 hours, D3). `POST /auth/logout` revokes the token; an API 401 goes to
  `/auth/expired`, which clears the cookie.
- **Two-factor authentication (Phase 16b, Q10).** For an account with it
  on, the API answers the password with a challenge instead of a token:
  the route handler seals it (AES-256-GCM, its own key derivation, so it
  can never pass for a session) into `cp_admin_two_factor` — HttpOnly,
  SameSite=Strict, 5 minutes — and the login form asks for the code;
  `POST /auth/two-factor` sends code or recovery code with the challenge,
  then creates the session as above. The browser never sees the challenge.
  Where the API requires two-factor (`two_factor_setup_required` on
  `/admin`), `api()` sends every page to **/security** until it is set up.
  The QR code of a new key is drawn on the server (`qrcode-generator`,
  MIT, no dependencies) and shown as an inline SVG: the key goes to no
  third-party service.
- **The API is the security boundary.** Every read and every mutation is
  an API call with the admin's token; `role:super_admin` is checked there.
  `src/proxy.ts` only redirects cookie-less page requests to `/login`.
- **CSRF.** SameSite=Strict cookie; Server Actions are origin-checked by
  Next.js; the login / logout route handlers require the same origin
  (`Origin`, or `Sec-Fetch-Site: same-origin` when `Referrer-Policy:
  no-referrer` makes the browser send `Origin: null`).
- **Headers.** Per-request nonce CSP (`script-src` and `style-src` with the
  nonce, no `unsafe-inline` / `unsafe-eval` in production,
  `frame-ancestors 'none'`), `X-Frame-Options: DENY`, `nosniff`,
  `Referrer-Policy: no-referrer`, `Permissions-Policy`, COOP, `no-store`.
- **No business logic in the browser.** Subscription states, totals and
  periods come from the API; the UI shows them with text + icon.
- **Localization (D8).** Uzbek (default) and Russian dictionaries in
  `src/lib/i18n/` — same keys enforced by the type and a test; an English
  dictionary can be added without touching components. The API's own
  messages are English and are shown as "server reply" detail.

## Configuration

Server-side environment only — nothing is `NEXT_PUBLIC_`
(template: [`frontend/.env.example`](../../../frontend/.env.example)).

| Variable | Meaning |
|---|---|
| `ADMIN_API_BASE_URL` | API base as seen from the Next.js server, e.g. `http://localhost:8080/api/v1` (Docker: `http://nginx/api/v1`) |
| `ADMIN_WEB_SESSION_SECRET` | ≥ 32 random characters (`openssl rand -base64 48`); changing it signs every admin out |
| `ADMIN_WEB_SECURE_COOKIES` | `false` only for plain-HTTP local runs; default: true in production builds |
| `ADMIN_WEB_TRUST_FORWARDED_FOR` | `true` only behind a reverse proxy that overwrites `X-Forwarded-For` with the browser's address; default `false`: a browser-sent `X-Forwarded-For` is dropped (Phase 14, D5) |
| `ADMIN_WEB_ERROR_DSN` | Phase 16c: the GlitchTip project's DSN (production: `http://<key>@glitchtip:8000/<id>`); empty: no error reports |
| `ADMIN_WEB_ENVIRONMENT`, `APP_VERSION` | the environment and release named in error reports (default `production`; the image tag) |

**Error reports (Phase 16c).** `src/instrumentation.ts` (`onRequestError`)
hands every server error — Server Components, Server Actions, route
handlers, the proxy — to `src/lib/error-report.ts`, which posts one event
in Sentry's envelope format to GlitchTip, without an SDK: the error's type,
scrubbed message and stack frames, the request's method and path (no
query), the route and Next.js's digest; never headers, cookies, form values
or the signed-in admin. It never throws, waits 2 seconds at most, sends a
digest handed over twice (Server Components, then server rendering) once,
and at most 30 reports a minute per server process. A rendering error in
the browser reaches the `(admin)` error boundary, which reports it through
the `reportClientError` Server Action — only for a signed-in session — so
the browser talks to no other host (the CSP stays `connect-src 'self'`).

**Client address (Phase 14, D5).** Every API call the server makes carries
`X-Forwarded-For` with the address this server saw, so the API's per-IP
limits and security log see the administrator's address instead of the
web container's. The API believes it only from `TRUSTED_PROXIES` — in
Docker the web container's fixed address `172.31.254.2` on its own
`admin_web` network.

The Super Admin account itself is created by the backend seeder
(`SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD`, see the root README).

## Run

Local development (API running on `localhost:8080`):

```bash
cd frontend
cp .env.example .env.local   # fill ADMIN_WEB_SESSION_SECRET, ADMIN_WEB_SECURE_COOKIES=false
npm ci
npm run dev                  # http://localhost:3000
```

Production build: `npm run build && npm run start`.

Docker (decision D9) — optional profile, the 7 core services are unchanged:

```bash
# in the repository .env: ADMIN_WEB_SESSION_SECRET=<openssl rand -base64 48>
docker compose --profile web up -d --build   # http://localhost:${FRONTEND_PORT:-3000}
```

The image (`frontend/Dockerfile`, node:22-alpine, standalone server, runs as
`node`, health check on `/login`) contains no secret; the API URL and the
session secret come from the container environment.

## Scripts

| Command | What |
|---|---|
| `npm run lint` | ESLint (Next core-web-vitals + TypeScript), zero warnings |
| `npm run typecheck` | `tsc --noEmit` |
| `npm test` | Vitest unit / component / route-handler tests |
| `npm run build` | production build |
| `npm run e2e` | Playwright end-to-end + axe against a running stack ([TESTING.md](TESTING.md)) |

## Layout

```
frontend/src/
  proxy.ts                 CSP nonce, login redirect (Next 16 "proxy", formerly middleware)
  app/auth/*/route.ts      login, two-factor (the code step), logout, expired (session lifecycle)
  app/login/               login page + form
  app/(admin)/             every authenticated screen (see SCREENS.md)
  app/actions/             Server Actions — one API call each, validated first
  components/              shell, forms, confirmation dialog, badges, chart, states
  lib/                     api (server-only), http transport, session sealing,
                           i18n, validation schemas, formatting, types
frontend/tests/            Vitest (unit, components, route handlers, API contract fixtures)
frontend/e2e/              Playwright specs (credentials from env / files)
```

## Retries (Phase 15)

Recording a subscription payment is idempotent: each opening of the
payment dialog gets a hidden `idempotency_key` (`IdempotencyKeyField`), the
server action forwards it as `Idempotency-Key`, and resubmitting the same
dialog after a failure replays the first result instead of recording a
second payment. When the API does not answer, the dialog says that
resubmitting is safe (`subscription.retrySafe`).

## Scope

Deferred (D5, not built): owners list, employees / customers / orders
overviews, reports, platform settings. Money is shown as **subscription
payments received** — no revenue, profit or MRR (D6). Factory list filters:
search, status, plan (D7); a subscription-state filter is deferred.
