# Phase 16c — Completion

The last part of Phase 16 ([`PHASE_16_PRODUCTION_AUDIT.md`](PHASE_16_PRODUCTION_AUDIT.md)
§10): error tracking in every application (decision Q7), the mobile
release (package G), a first load-test baseline (PF14), the mobile apps'
answer to a Super Admin with two-factor authentication (found in 16b),
`PROJECT_STATE.md` and the final report.

**Status:** done, 17 October 2026. This document describes what was built;
§6 lists what is left open and for whom.

## 1. Error tracking (Q7)

Self-hosted GlitchTip already runs in the production stack behind the
`errors` profile (16a: `docker-compose.prod.yml`, Caddy site
`ERRORS_DOMAIN`, its own database). 16c sends the applications' errors to
it, one GlitchTip project — and one DSN — per application: `backend`,
`admin-web`, `customer-app`, `organization-app`. Setting it up:
[MONITORING.md](../operations/MONITORING.md) §2.4; a new issue:
[RUNBOOK.md](../operations/RUNBOOK.md) §14.

### 1.1 Rules for every application

- **Off without a DSN.** Development, the test suites and CI send
  nothing; a missing DSN is not an error.
- **No personal data.** No request bodies, query strings, headers,
  cookies, IP addresses or user details; no argument values or local
  variables, no screenshots or view hierarchies; no breadcrumbs at all.
  Messages are scrubbed before they leave, with the same rules in PHP,
  TypeScript and Dart: e-mail addresses, phone numbers and any other run
  of seven or more digits, bearer tokens, long tokens and keys (32+
  characters with a digit or both cases), URL queries and fragments, and
  the Telegram bot token in its URL are replaced; messages stop at 1000
  characters. The API also cuts a database error to its first line with
  the quoted values replaced — PostgreSQL's `Key (phone)=(…)` detail line
  and the `(Connection: …, SQL: …)` part are dropped.
- **Errors only.** No performance tracing, profiling, sessions, session
  replay, logs or metrics.
- **Tagged** with the environment and the release: the image tag
  (`APP_VERSION`) for the API and the admin web,
  `<application id>@X.Y.Z+N` for the apps.
- **Never in the way.** Reporting cannot fail a request or crash an app:
  the API and the admin web give a report 2 seconds and swallow their
  reporter's errors; the apps' SDK keeps a report on the phone until it
  can be sent.

### 1.2 Backend

- `sentry/sentry-laravel` 4.28.0 with `sentry/sentry` 4.32.0 (MIT) and four
  small dependencies (`nyholm/psr7`, `symfony/psr-http-message-bridge`,
  `symfony/options-resolver`, `jean85/pretty-package-versions`). Package
  discovery is off for it (`dont-discover`): `bootstrap/providers.php`
  loads `Sentry\Laravel\ServiceProvider` only, never its tracing provider,
  and `bootstrap/app.php` hands the exception handler to it
  (`Integration::handles`) — unhandled exceptions in requests, queued jobs
  and scheduled commands, after Laravel's own `dontReport` list.
  Settings: `config/sentry.php`; DSN `SENTRY_LARAVEL_DSN` (in production
  `BACKEND_ERROR_DSN`, over the internal network, §1.5).
- **Not reported:** what Laravel never reports (validation, authentication,
  authorization, 404 and the other HTTP exceptions, rate limits);
  `DomainRuleViolation` — a business rule's 422, a refusal like a
  validation error; `DependencyUnavailable` and `RedisException` — a Redis
  or storage outage is the heartbeat's alert (one Telegram message, not
  one report per request). The SDK checks the whole exception chain.
- **No breadcrumbs, no spans.** The SDK turns most of them on by default;
  `config/sentry.php` turns each one off (SQL queries and bindings, logs,
  cache, Redis, queue, commands, HTTP client — whose URLs carry the
  Telegram bot token —, notifications, views). Outgoing requests carry no
  trace headers (`trace_propagation_targets` empty).
- **One gate for every event:** `ErrorReportScrubber::beforeSend`
  (`app/Support/Operations/`) scrubs the messages, empties the stack
  frames' variables, keeps of the request its method and its URL without
  the query, removes the user, the breadcrumbs and the extra data
  (whatever set them: an exception's `context()` lands there) and adds the
  request id as a tag, to find the log lines. The SDK's Laravel context
  integration (route parameters) is removed.
- **No argument values in stack traces** (`zend.exception_ignore_args = On`
  in `docker/php/php.prod.ini`) — in reports and in the logs alike.
- Connect timeout 1 s, total 2 s.

### 1.3 Admin web

- Next.js reports server errors itself: `onRequestError` in
  `src/instrumentation.ts` (Node.js runtime) — Server Components, Server
  Actions, route handlers, the proxy; redirects and `notFound()` never
  arrive there. Request headers (the session cookie among them) are not
  passed on.
- `src/lib/error-report.ts` (server only) turns an error into a Sentry
  event and posts it to the project's envelope endpoint (`X-Sentry-Auth`
  with the DSN's public key): the error's type and scrubbed message, up to
  50 stack frames and 3 causes, the request's method and path without the
  query, the route, Next.js's digest, the Node.js version. Settings, read at
  runtime: `ADMIN_WEB_ERROR_DSN`, `ADMIN_WEB_ENVIRONMENT` (production: from
  `APP_ENV`), `APP_VERSION`.
- Bounded: 2 seconds, never throws, at most 30 reports a minute per server
  process. Next.js hands one rendering error over twice (Server Components,
  then server rendering) with the same digest: the same digest within two
  seconds is sent once.
- Errors in client components reach the `(admin)` error boundary. One with
  a digest happened on the server and was reported there (the boundary
  only logs the digest); any other is sent through the Server Action
  `reportClientError` — only for a signed-in session, its fields cut to
  size (message 1000, name 100, stack 10 000, path 500 characters, a path
  must start with `/`) and within the same 30 a minute. The browser talks
  to no other host and the CSP stays `connect-src 'self'`.
- No SDK: `@sentry/nextjs` would add about 190 packages and a build plugin
  to the process that holds the Super Admin's token, for a panel with a
  handful of users; the event format it needs is small and stable.

### 1.4 Mobile apps

- `sentry_flutter` 9.30.1 (MIT), set up once in `carpet_mobile_core`
  (`ErrorReporting.run`, which both apps' `main.dart` wrap around the app):
  Dart errors, Flutter framework errors and native Android crashes.
- The DSN is a build-time `--dart-define=ERROR_DSN=…` like the API URL
  (empty = off). `AppConfig.resolve` checks it: a host, a key, a numeric
  project id, and `https` outside development.
- Off: tracing, sessions, screenshots, view hierarchy, replay, logs,
  metrics, client reports and every breadcrumb.
- `beforeSend` (`ErrorReporting.scrub`): the same message rules; a
  `FlutterError` keeps its summary line only (its details describe the
  widgets, with their texts); user, request, breadcrumbs and extra data
  removed; the `flutter_error_details` context and the device name removed.
- Native crashes are reported by the Android SDK itself, with its technical
  device data and a random installation id as the user id, which Dart
  cannot remove — declared in the Data safety form
  ([RELEASE_CHECKLIST.md](../mobile/RELEASE_CHECKLIST.md) §5).
- `sentry_flutter` 9.30.1 needs `jni` 0.14.2: both apps' lockfiles moved
  `jni` 1.0.3 → 0.14.2 (dropping `jni_flutter` and `jni_util`),
  `path_provider_android` 2.3.1 → 2.2.23 and `package_config` 3.0.0 →
  2.2.0. Every test passes and both apps build; revisit with the next
  `sentry_flutter` release.

### 1.5 GlitchTip

- `glitchtip/glitchtip:6.2.5`; sign-up and organization creation off, the
  owner's account made with `createsuperuser`.
- The API and the admin web report over the internal network
  (`http://<key>@glitchtip:8000/<project id>`: no TLS hop, and reports
  arrive while Caddy is down), so `ALLOWED_HOSTS` also lists `glitchtip`.
  The apps use the public DSN through Caddy (`https://<key>@<ERRORS_DOMAIN>/<id>`).
- A second line behind the applications' own scrubbing: GlitchTip scrubs
  at ingest (`GLITCHTIP_PII_SCRUB_DEFAULT`: secrets, card numbers, e-mail
  addresses) and drops client IP addresses (its default).
- Events are kept 90 days (`GLITCHTIP_RETENTION_DAYS`, GlitchTip's
  default).

## 2. Two-factor authentication and the mobile apps

A Super Admin with two-factor on who signs in to a mobile app gets the
202 challenge instead of a token ([`PHASE_16B_ACCOUNT_SECURITY.md`](PHASE_16B_ACCOUNT_SECURITY.md)
§2.9); the apps did not expect it
and showed nothing. Now `AuthRepository.login` in both apps turns that
answer into a refusal (`ApiException.twoFactorChallenge`) with its own
message, in Uzbek and Russian:

- customer app: "Bu hisob administrator paneli uchun. Ilovaga mijoz
  hisobingiz bilan kiring.";
- organization app: "Bu hisob administrator paneli uchun. Ilovaga korxona
  xodimi hisobi bilan kiring."

No token exists, so nothing is stored or revoked and no further request
is made (the tests check that no `auth/me`, organization context or
logout request follows).

Follow-up (approved after the 16c report): accounts that get a token but
belong elsewhere — a factory owner or employee, a Super Admin who has not
set up two-factor — were refused by the customer app as "Hisobingiz
bloklangan." and their new token was left valid on the server. Now the app
revokes that token (`auth/logout`) and says where the account belongs:
"Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring."
(Russian: "Этот аккаунт — для приложения предприятия…"), or the admin
panel message above. The organization app already revoked such tokens.

## 3. Mobile release (package G)

- **Versions:** `pubspec.yaml` `version: X.Y.Z+N`. `X.Y.Z` is the version
  users see; `N`, the Play version code, is `X·1000000 + Y·10000 + Z·100 + B`,
  where `B` (0–99) counts the builds of one version (1.2.3 → 1020300, its
  second build 1020301). It always grows with the version, a build can be
  traced back to it, and a rebuilt bundle needs no new version. Minor and
  patch stay below 100; `test/unit/version_test.dart` in each app enforces
  the formula. The apps are now customer `0.8.0+80000`, organization
  `0.9.0+90000`.
- **Builds:** `flutter build appbundle --release` with the production
  `--dart-define`s, signed with the upload key from `android/key.properties`
  (the release guard of Phase 15 refuses a build without it). The manual
  workflow `.github/workflows/mobile-release.yml` (environment
  `mobile-release`) tests both apps, checks the settings, builds both
  signed bundles from the environment's secrets and variables, removes the
  key from the runner and keeps the `.aab` files as workflow artifacts for
  30 days. Uploading to Play Console stays a person's step, as does the
  upload key, which only the owner holds (Play App Signing keeps the app
  signing key).
- **Checklist:** [`docs/mobile/RELEASE_CHECKLIST.md`](../mobile/RELEASE_CHECKLIST.md)
  — accounts, the store listing in Uzbek and Russian, the privacy-policy
  URL, the Data safety answers derived from what the apps actually send,
  content rating, the production `--dart-define`s, Firebase, GlitchTip,
  the testing tracks, a pre-release test pass and what is still open
  before the first production release (§6).

## 4. Load-test baseline (PF14)

[k6](https://k6.io) 2.3.0 scripts in `deploy/load/` run against the
production stack of the smoke test (TLS edge, production images and
settings) on the sandbox machine — 4 vCPU, 15 GB, the load generator on
the same machine — with the demo data and 200 customers made for the run
(`prepare.php` refuses any stack whose `APP_URL` is not a `.test` host).
Requests are spread over the accounts so that the API's own limits do not
measure the limiter. Method, numbers and how to repeat it:
[`docs/operations/LOAD_TEST.md`](../operations/LOAD_TEST.md).

- **As configured:** 0 errors at every step; p95 102 ms at about 29
  requests a second and 139 ms at 54; throughput levels off at **about 80
  requests a second**, beyond which requests queue (p95 about 9 s).
- **What saturated first:** PostgreSQL connections — PHP-FPM opens one per
  request (23 532 sessions for 22 679 requests), so PostgreSQL spent about
  as much CPU as PHP. With persistent PDO connections (an experiment in the
  sandbox container only, not in the repository): about **170 requests a
  second**, p95 77 ms at 100, 70 sessions in all, now limited by PHP CPU.
- **Found on the way:** the public directory (`GET /factories…`) was
  limited per IP address (60 a minute) even with a token; customers behind
  one carrier address shared it.
- **Follow-ups, approved after the report and done:** `DB_PERSISTENT`
  (one kept connection per PHP-FPM worker, on in the app container; the
  smoke test checks it) — the same test then levelled off at **about 190
  requests a second**, p95 62 ms at 100 and 106 ms at 150, 0 errors; and
  signed-in requests to public routes count per user (a minute of 5
  directory requests a second from one address: none refused). PHP-FPM's
  on-demand workers can delay a sudden rise in traffic by a few seconds —
  noted in LOAD_TEST.md §3, not changed.

## 5. Verification

- **Backend:** `ErrorReportingTest` (6 tests, the SDK's real client with a
  recording transport: nothing personal in an event — user, headers,
  cookie, query, body, exception context —, a database error without its
  values, refusals and outages not sent, an unreachable GlitchTip changes
  no response and costs under 2.5 s, no trace headers, the tracing
  provider not loaded), `ErrorReportScrubberTest` (19 messages and the
  length), the test suite sends nothing (`TestEnvironmentIsolationTest`).
  Mutants ER1–ER29 (scrubber, settings, wiring): 29 of 29 killed; the 7
  older mutants on `bootstrap/app.php` re-run, all killed. The
  whole suite: 893 tests, 38 244 assertions, green; Pint clean.
- **Admin web:** the sender (event shape, scrubbing, timeout, budget,
  digest dedupe, off without a DSN), `onRequestError`, the client-error
  action (session, sizes) and the error boundary (34 new tests); lint,
  typecheck, Vitest (144), build, Playwright (28).
- **Mobile:** scrubbing and set-up tests in the core (25), the 202 refusal
  and the version formula in both apps; analyze and format. With the
  follow-ups: customer 141, organization 96 tests passed (the live-API
  tests skip without a live server). Debug APKs of both apps contain the native
  SDK; a release bundle signed with a throwaway upload key verifies
  (`jarsigner`), version 0.8.0 / 80000.
- **GlitchTip end to end** in the sandbox, with the production images and
  the `errors` profile: four projects; from the API `sentry:test`, a
  console error and an error inside an API request (a probe route in the
  production image); from the admin web two server rendering errors; from
  Dart an envelope through Caddy's `ERRORS_DOMAIN`. All arrived with their
  release and environment and without a user; the API's request event
  with its method and path only and the request id, the admin web's with
  method and path. None of 14 private strings planted in them (e-mail,
  phone, token, argument, query, header, cookie, IP address and body
  values) appears in any stored event; a storage outage was not sent.
  Ingest scrubbing on, events still accepted.
- The production smoke test with the new images; the load test (§4).
- **Follow-ups:** backend 898 tests (38 728 assertions) and Pint clean;
  `PublicRouteLimitTest` (an address that used up its 60 still serves
  signed-in customers, 120 a minute per user, estimates per user) and
  `PersistentConnectionTest` (off unless set; a kept connection comes
  back with no transaction open and its `SET LOCAL` gone); mutants
  RL1–RL4 and PC1–PC2 killed, the 5 older ones on
  `AppServiceProvider.php` re-run and killed. The production smoke test
  with the changed files (the new step: 40 requests opened 1 database
  session; with `DB_PERSISTENT=false` the same requests opened 40) and
  the load test again (§4). The customer app: a factory owner, an
  employee and a Super Admin each see their message, the issued token is
  revoked, nothing is stored (fails with the old refusal).

## 6. Open (for the owner)

The four follow-ups the 16c report proposed were approved and are done:
persistent database connections and the directory limit per user (§4),
the customer app's refusal of staff accounts (§2) and the flaky search
test (its fixture now has fixed phone numbers). Still open:

- **Account deletion** (Play policy; [RELEASE_CHECKLIST.md](../mobile/RELEASE_CHECKLIST.md)
  §7): needs a decision on what is deleted and what the factories keep,
  and its own implementation — blocks the customer app's production
  release.
- Accounts and decisions of Q12 (Play Console, upload key, Firebase, map
  tiles, privacy-policy URL) and the GitHub environment `mobile-release`.
