# Super Admin Web Application (Phase 12)

Status: **implemented (Phase 12).** Decisions D1–D10 were approved as
worded in §14; §15 records where the build differs from the design text.
Run / configure: `docs/web/super-admin/README.md`; screens and tests:
`docs/web/super-admin/SCREENS.md`, `TESTING.md`. Sections 1–13 are the
original audit and design (§1 describes the repository *before* Phase 12). The repository is the source of truth; the master
specification (§45, §47, §48, §52, §53, §64, §65) and the Phase 12 prompt are
the requirements. Decisions that cannot be derived from them are listed in
§13 and are **not** assumed.

Related: `MASTER_ARCHITECTURE.md` §6–§8 · `AUTHENTICATION.md` ·
`SUBSCRIPTION_SAAS.md` (D11: admin web and platform revenue deferred here) ·
`FACTORY_MANAGEMENT.md` §8 (audit) · `docs/api/v1/admin-factories.md`,
`subscriptions.md` · `IMPLEMENTATION_PLAN.md` Phase 12.

---

## 1. Current state (audit)

Baseline verified at `7a23832` on `claude/awesome-maxwell-eas2nn`, clean
tree: 605 backend tests / 16,234 assertions, 127 API routes, 29 migrations
(0 pending), Docker 7/7 healthy, `/up` 200, `infra:check` 5/5.

### 1.1 Web application

| Item | Finding |
|---|---|
| `frontend/` | **Empty** — only `.gitkeep` (Phase 0 scaffold). README and MASTER_ARCHITECTURE call it "Next.js Super Admin web app" |
| Web tooling in repo | None: no `package.json` anywhere outside `backend/` (Vite scaffold removed in Phase 2), no lockfile, no ESLint / Prettier config, no web components, no design tokens |
| Runtime available | Node 22.22, npm 10.9, pnpm; Playwright + Chromium installed (used for Flutter web screenshots); npm registry reachable (Next.js 16.3, React 19.3 current) |
| `.gitignore` | Already ignores `frontend/node_modules/`, `frontend/.next/` |
| Docker | 7 services (app, queue, scheduler, nginx, postgres, redis, minio); **no Node service** |

### 1.2 Authentication (existing)

- `POST /api/v1/auth/login` (email or phone + password) is **shared by all
  roles**; it returns a Sanctum personal access token (`cp_…`, all
  abilities, `expires_at` = now + `AUTH_TOKEN_TTL_MINUTES`, default **30
  days**), throttled (5 / min per account + IP, 30 / min per IP), audited as
  security events (`UserLoggedIn`, `LoginFailed`, never the password).
- `GET auth/me`, `POST auth/logout` (revokes the current token),
  `POST auth/change-password` (revokes the other tokens).
- Super Admin accounts come only from `SuperAdminSeeder` with env
  credentials (D7); no public path creates one (tested).
- Sanctum's stateful (cookie / SPA) mode is **not** used: the API is
  token-only, `config/cors.php` is not published (framework default:
  `*` origin, no credentials — fine for bearer tokens).

### 1.3 Authorization boundary (existing, verified)

- Every `admin/*` route: `auth:sanctum → active → role:super_admin`
  (`routes/api/v1.php`). Owner, employee and customer tokens get 403, no
  token 401 — tested for `admin/permissions` (`RoleAccessTest`), for all 10
  subscription admin routes × 3 roles (`AdminSubscriptionApiTest`) and for
  factory / owner routes (`AdminFactoryManagementTest`,
  `FactoryOwnerManagementTest`).
- The Super Admin has **no** organization context: `organization/*` is
  403 (no membership; `ResolveFactoryContext`). `Gate::before` grants a
  Super Admin every permission *ability*, but no admin route relies on a
  permission ability — the role middleware is the boundary. No gap found.
- `{owner}` binds only `factory_owner` users (others 404).

### 1.4 Super Admin API (existing — 22 routes)

| Area | Endpoints | Notes |
|---|---|---|
| Permission catalogue | `GET admin/permissions` | |
| Factories | `GET admin/factories` (search, `status`, paginated), `POST` (factory + owner + plan, D1), `GET/PATCH {factory}`, `POST {factory}/suspend`, `/activate` (reason required) | Each item: profile, settings, owner, `employees_count`, **subscription summary** (state, read_only, plan, features, limits, dates) |
| Owners | `GET/PATCH admin/factory-owners/{owner}`, `/suspend`, `/activate`, `/reset-password` | No owner *list* — owners are reached through their factory |
| Plans | `GET/POST admin/subscription-plans`, `GET/PATCH {plan}`, `/activate`, `/deactivate` | `features` = the whole catalogue; unknown keys 422 |
| Factory subscription | `GET/POST admin/factories/{f}/subscription`, `/payments`, `/cancel` | Overview: summary + price, usage, payments (with `recorded_by`, `notes`), term history |

### 1.5 What does not exist

- **Platform aggregates**: no endpoint counts factories by status,
  subscriptions by (effective) state, plans in use, or sums the
  subscription ledger. Effective state is computed in PHP
  (`Entitlements::resolve`), not in SQL.
- **Platform subscription payments list**: payments are only listed per
  factory.
- **Platform audit log API**: `audit_logs` (233 rows in dev; 17 with
  `factory_id` NULL = platform-level plan actions) is readable only through
  `organization/audit-logs` (one factory, tenant-scoped).
- **Factory list filters** by subscription state or plan.
- **Employees / customers / orders overviews**, **reports**, **system
  settings** (no settings table; grace days, token TTL, timezone are env
  config).
- **Plan at payment time**: `subscription_payments` has no plan column; a
  plan change keeps the same subscription row, so "payments by plan" can
  only attribute a payment to the term's *current* plan.

### 1.6 Audit coverage of admin actions (existing)

Every admin mutation already writes `audit_logs`: `factory.created /
profile_updated / settings_updated / suspended / activated`, `owner.created /
updated / suspended / activated / password_reset`, `subscription.assigned /
plan_changed / renewed / cancelled`, `subscription_payment.recorded`,
`subscription_plan.created / updated / activated / deactivated`
(`factory_id` NULL), system `subscription.status_changed`. Columns: actor,
action, subject type / id, metadata (field diffs `changes: {field: [old,
new]}`, reason, amounts), IP, request id, time. Factory-scoped metadata can
contain personal data (e.g. customer / employee phone on `*.created`).

## 2. Contradictions

| ID | Existing documentation | Current repository | Resolution (proposed) |
|---|---|---|---|
| C1 | IMPLEMENTATION_PLAN Phase 12 and spec §47 / §52 list Factory Owners, Employees / Customers / Orders overviews, Reports, System Settings | No API for any overview, reports or settings; the Phase 12 prompt's minimum is dashboard, factories, plans, factory subscription, subscription payments, audit log | Build the prompt's areas; owners inside factory detail (API exists); overviews / reports / settings **deferred** (D5) — each needs its own API and privacy rules |
| C2 | MASTER_ARCHITECTURE §6: "Sanctum bearer tokens (mobile apps and the admin web app)" | Bearer tokens are 30-day, all-ability; a browser holding one in JS storage is an XSS exfiltration target | Keep bearer tokens but **never in the browser**: the Next.js server holds the token in an encrypted HttpOnly cookie session (BFF, §5). Update the sentence |
| C3 | Spec §45 "subscription revenue", "revenue by period" | The ledger holds cash received (manual payments, no refunds / accrual rules); BUSINESS_RULES defines no subscription revenue recognition | Report **"subscription payments received"** (cash, by `paid_at`) only; no "revenue" / "profit" label (D6) |
| C4 | Spec §47 "manage platform settings" | No settings store; platform values are env config | Deferred (D5); optional read-only display is not proposed without a requirement |
| C5 | MASTER_ARCHITECTURE §7 "UI strings externalized (uz/ru/en)" | Both apps ship uz + ru | Admin web: uz + ru, strings externalized so en can be added (D8) |
| C6 | AUTHENTICATION: one token TTL for every role (30 days) | Phase 12 prompt: short-lived admin credentials | Additive backend config for a shorter Super Admin token TTL (D3) |
| C7 | README tree: `frontend/  # Next.js Super Admin web app` | Directory empty | Build it there (spec §6 requires `frontend/`) |
| C8 | Phase 12 prompt: payments "by plan" | No plan on the payment row (§1.5) | D4: snapshot the plan on new payments (additive migration) or attribute to the term's current plan |
| C9 | Phase 12 prompt: dashboard counts by subscription state; factory list filters | State is resolved in PHP per factory | Dashboard: resolve per factory in PHP over one query (bounded at platform scale; measured). List filter by state: D7 |

## 3. Scope (proposed for Phase 12)

**Web (`frontend/`)** — authentication; dashboard; factories (list, search,
status filter, pagination, create with plan, detail, edit, suspend /
activate); owner (view, edit, suspend / activate, reset password) inside
factory detail; factory subscription (state, dates, features, usage, term
history, payments; assign / change plan, record payment, cancel at period
end / immediately — each confirmed); plans (list, create, edit, activate /
deactivate, catalogue-driven features); platform subscription payments
(list, filters, totals); audit log (platform view); uz + ru.

**Backend (additive only, read-only endpoints unless a decision says
otherwise):** G1 `GET admin/dashboard`, G2 `GET admin/subscription-payments`,
G3 `GET admin/audit-logs`, G4 shorter Super Admin token TTL (D3), G5 plan
snapshot on payments (only if D4 = snapshot), G6 factory list filters (only
if D7 = yes). No change to any organization / customer endpoint.

## 4. Deferred (not invented)

Employees / customers / orders overviews and reports (C1), system settings
(C4), impersonation (never — the prompt forbids it), editing organization
data (orders, services, customers) from the admin, marketplace commission
(§46), accrual revenue / "profit", XLSX / PDF export of admin lists,
English UI, notifications, 2FA for Super Admin (no requirement; noted as a
Phase 14 security-audit candidate), SSR hosting / TLS topology (Phase 16).

## 5. Architecture

```
Browser ──(HttpOnly, Secure, SameSite=Strict session cookie)──▶ Next.js server
   (no token, no API URL secrets)                                │  Server Components: GET via server fetch
                                                                  │  Server Actions: mutations (Origin-checked)
                                                                  ▼
                                               Laravel /api/v1/admin/* (Bearer cp_…)
```

- **Next.js 16, App Router, TypeScript, React 19** in `frontend/`, npm with
  a committed lockfile.
- **BFF session.** `POST /login` (route handler) calls `auth/login` with
  `device_name: "super-admin-web"`, then `auth/me`; a non-`super_admin`
  account is refused ("this panel is for platform administrators") and its
  new token is **revoked immediately** (`auth/logout`). For an admin, the
  token is sealed (AES-256-GCM, key `ADMIN_WEB_SESSION_SECRET` from the
  environment, server-only) into an HttpOnly, Secure (in production),
  SameSite=Strict, path `/` cookie. The browser never sees the token or the
  backend URL (`ADMIN_API_BASE_URL`, server-only env; nothing `NEXT_PUBLIC_*`
  carries a secret).
- **Reads**: Server Components call the API from the server with the
  session token (no client fetch waterfalls, no client-side aggregation).
- **Mutations**: Server Actions (Next.js compares `Origin` with `Host` →
  CSRF protection) plus SameSite=Strict; forms keep working without JS for
  the basic path; `useActionState` for pending / errors.
- **Logout**: revokes the token (`auth/logout`) and clears the cookie. Any
  401 from the API clears the session and redirects to login (expired /
  revoked token); 403 shows "not allowed".
- **Route protection**: `middleware.ts` redirects requests without a
  session cookie to `/login`; the real check is the API (every page's data
  call fails 401 / 403 otherwise). The frontend is never the boundary.
- **Types**: hand-written TypeScript types for the admin schemas used,
  checked against captured API responses in tests (contract fixtures, like
  the apps) and against `openapi.yaml` names.
- **No new UI kit**: CSS Modules + design tokens (CSS variables), one icon
  package (`lucide-react`, SVG icons — spec §65 no emoji), charts as small
  inline SVG bars (no chart library). i18n: a typed dictionary per locale
  (uz, ru) and a locale cookie — no i18n dependency.
- **Security headers**: CSP (self; no inline scripts except Next's nonce),
  `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`,
  `X-Content-Type-Options`, `Permissions-Policy`; React escaping only (no
  `dangerouslySetInnerHTML`).
- **Docker**: D9.

## 6. Screens

| Screen | Route | Data | Actions |
|---|---|---|---|
| Login | `/login` | — | email + password; locale switch |
| Dashboard | `/` | G1 | period (month default: today / week / month / quarter / year / custom — server-resolved `ReportPeriod`) |
| Factories | `/factories` | `GET admin/factories?search&status&page` (+ G6 filters if D7) | create |
| New factory | `/factories/new` | plans (active) | `POST admin/factories` (+ first payment for a plan without trial) |
| Factory | `/factories/[id]` | `GET admin/factories/{id}`, subscription overview | edit, suspend / activate (reason), owner edit / suspend / activate / reset password |
| Factory subscription | `/factories/[id]/subscription` | `GET …/subscription` | assign / change plan, record payment, cancel (period end / now) — confirmation dialogs |
| Plans | `/plans` | `GET admin/subscription-plans` | create, edit, activate / deactivate |
| Plan form | `/plans/new`, `/plans/[id]` | catalogue from the plans response (`features` keys) + `PlanFeature` metadata in G1 | save |
| Subscription payments | `/payments` | G2 (period, factory, method, plan) | open factory |
| Audit log | `/audit` | G3 (factory, action group, actor, period) | open subject |

Every list: server pagination, search where the API has it, loading /
empty / error (retry) states, keyboard-navigable tables with `<th scope>`.
Subscription states shown with text + icon (never colour alone), labels
from the API state values (trialing, active, past_due, expired, cancelled,
none) — the web never computes a state.

## 7. Proposed API additions (backend gaps)

All `role:super_admin`, read-only, paginated where lists, documented in
OpenAPI, same envelope.

- **G1 `GET admin/dashboard?period=&date=&from=&to=`** —
  `factories` {total, active, suspended}; `subscriptions` by effective state
  {trialing, active, past_due, expired, cancelled, none} (each factory's
  latest term resolved with `Entitlements::resolve` — one query, no N+1);
  `plans` [{plan, factories}] (live terms); `employees` {total, factories_at_limit};
  for the period (Asia/Tashkent, `ReportPeriod`): `payments` {amount, count}
  (by `paid_at`), `new_subscriptions` (terms created), `renewals`
  (payments recorded), `cancellations` (terms with `cancelled_at` in the
  period), `expirations` (`subscription.status_changed` → expired in the
  period); `payments_by_month` for the chart (≤ 12 buckets); feature
  catalogue metadata (key, type) for the plan form.
- **G2 `GET admin/subscription-payments?period…&factory_id=&plan_id=&method=`**
  — ledger rows newest first with factory (id, name), plan (per D4), amount,
  method, reference, paid_at, period_starts_at / ends_at; `totals`
  {amount, count} of the whole filter; `by_plan`, `by_method`. `notes` and
  `recorded_by` are included (Super Admin view, as today per factory).
- **G3 `GET admin/audit-logs?factory_id=&action=&scope=&actor_id=&period…`**
  — newest first, with factory (id, name) and actor; scope per D2.
- **G4** `AUTH_ADMIN_TOKEN_TTL_MINUTES` (default 480 = 8 h) applied when a
  `super_admin` logs in (D3); other roles unchanged.
- **G5 / G6** only if D4 / D7 approve them.

## 8. Security model

- The browser holds only an encrypted, HttpOnly session cookie; no token
  in JS, `localStorage` or URLs; no `NEXT_PUBLIC_` secrets.
- Only `super_admin` sessions are created; the API re-checks the role on
  every call (`role:super_admin`); a suspended admin's tokens are revoked by
  the existing suspension flow.
- CSRF: SameSite=Strict + Server Action origin check; login / logout route
  handlers verify `Origin`.
- XSS: React escaping, strict CSP, no HTML rendering of API data.
- IDOR / tenant: every id goes to the API, which authorizes; the admin API
  is the only cross-tenant surface and stays read / platform-scoped.
- Logging: the web logs no request bodies, tokens or passwords.

## 9. Platform revenue definitions (for D6)

| Metric | Definition | Source |
|---|---|---|
| Subscription payments received | Σ `subscription_payments.amount` with `paid_at` in the period (Asia/Tashkent days) | ledger |
| Renewals | number of payments in the period | ledger |
| New subscriptions | subscription terms created in the period (`subscriptions.created_at`) | subscriptions |
| Cancellations | terms with `cancelled_at` in the period | subscriptions |
| Expirations | `subscription.status_changed` audit entries to `expired` in the period | audit |
| Active / trialing / past due / expired / cancelled / none | effective state now | `Entitlements` |

"Revenue", "profit" and MRR are **not** reported: no recognition rule
exists (BUSINESS_RULES §15 / §16).

## 10. Testing

- **Backend**: feature tests per new endpoint (Super Admin 200, owner /
  employee / customer 403, anonymous 401, validation 422, period
  boundaries, totals = rows, state counts = `Entitlements`, no cross-factory
  leakage, query counts), G4 TTL test, docs-sync; mutation over aggregation,
  filters, TTL and role gate.
- **Web**: Vitest + Testing Library (jsdom) for components, forms, error
  mapping, session sealing; route-handler tests for login (non-admin
  refused and revoked), logout, 401 → login; Playwright end-to-end against
  Docker + `next start` (login, every screen, every mutation, confirmations,
  validation errors, loading / empty / error), axe-core accessibility scan
  per screen (D10); TypeScript `--noEmit`, ESLint, production build, no
  console / hydration errors.
- **Live**: the 16 checks of the prompt, credentials from env / files.
- **Screens**: 1440×900, 1280×800, 1024×768, 768×1024 × uz / ru; states
  dashboard, factories, factory detail, plans, plan form, subscription,
  payment form, loading, empty, validation, server error, confirmation.

## 11. Performance

Server-side pagination everywhere (`per_page` ≤ 100); dashboard one API
call backed by grouped queries (target ≤ 12 queries, asserted); factory
list already eager-loads owner / media / latest subscription; pages fetch
in parallel on the server; no client-side aggregation.

## 12. Documentation

This file; `docs/web/super-admin/` (README: run / env / build; TESTING;
SCREENS); API reference + OpenAPI for G1–G6; MASTER_ARCHITECTURE (C2),
AUTHENTICATION (D3), README, IMPLEMENTATION_PLAN, PROJECT_STATE.

## 13. Decisions required

| # | Question | Recommendation |
|---|---|---|
| D1 | Web authentication model | **BFF**: Next.js server keeps the Sanctum token in an AES-GCM-sealed HttpOnly SameSite=Strict cookie; browser never sees it; Server Actions for mutations. (Alternative: Sanctum SPA cookie mode — needs backend session / CSRF stack changes; not recommended) |
| D2 | Platform audit log scope | Platform actions in full (`factory.*`, `owner.*`, `subscription*`, `subscription_plan.*`) with metadata; factory-internal actions (orders, customers, employees, expenses…) listed **without metadata** (action, subject, actor, time) to avoid exposing personal data; filterable by factory |
| D3 | Admin token lifetime | Additive `AUTH_ADMIN_TOKEN_TTL_MINUTES`, default 480 (8 h), applied to `super_admin` logins; web session cookie expires with it |
| D4 | Payments by plan | Additive migration: `subscription_payments.subscription_plan_id` (nullable FK, set on every new payment; existing rows back-filled from their term's current plan, documented) — accurate after plan changes. Alternative: no migration, attribute to the term's current plan |
| D5 | Areas beyond the prompt's minimum (owners list, employees / customers / orders overviews, reports, settings) | Deferred (C1, C4); owners handled inside factory detail |
| D6 | Revenue wording | "Subscription payments received" (cash) + counts in §9; no revenue / profit / MRR |
| D7 | Factory list filter by subscription state / plan | Plan filter: yes (SQL on the latest term). State filter: **defer** — it needs a SQL copy of `Entitlements::resolve` rules; the dashboard shows the counts instead |
| D8 | Languages | uz (default) + ru, externalized for a later en |
| D9 | Docker | Add a `frontend` service (Node 22, `next start`, port 3000, profile `web` so the 7 core services and their health checks are unchanged by default) |
| D10 | Web dev dependencies | `next`, `react`, `react-dom`, `lucide-react`; dev: `typescript`, `@types/*`, `eslint` + `eslint-config-next`, `vitest`, `@testing-library/react`, `jsdom`, `@axe-core/playwright`; Playwright reused from the environment |

## 14. Approved decisions (as worded by the product owner)

- **D1** — Next.js server-side encrypted HttpOnly cookie for the Sanctum bearer token.
- **D2** — Platform-level audit actions in full; factory-internal audit events without personal / detail payloads.
- **D3** — Super Admin login token lifetime: 8 hours. Other roles remain 30 days.
- **D4** — Additive payment-plan snapshot migration. New payments record the plan in force at payment time. Existing payments are handled conservatively and clearly marked; historical plan attribution is not misrepresented. *(Built: existing rows keep `NULL` = "plan not recorded", shown as such and reported in their own `by_plan` bucket — **no back-fill**, unlike the §13 recommendation.)*
- **D5** — Owners list, employees / customers / orders overviews, reports and settings deferred; owners managed inside factory detail.
- **D6** — "Subscription payments received" terminology; no revenue, profit or MRR.
- **D7** — Factory plan filter; subscription-state filter deferred.
- **D8** — Uzbek default + Russian; strings externalized for English.
- **D9** — Optional Next.js Docker service through a compose profile; the 7 core services and their health checks unchanged by default.
- **D10** — The minimal dependency set of §13.

## 15. As built

**Backend (additive).** G1 `GET admin/dashboard`, G2 `GET
admin/subscription-payments`, G3 `GET admin/audit-logs`
(`app/Domain/Platform/`, `PlatformController`); G4
`AUTH_ADMIN_TOKEN_TTL_MINUTES` (480); G5 migration
`2026_10_06_000001_add_plan_snapshot_to_subscription_payments_table`
(`DATABASE_DESIGN.md` §14c); G6 `plan_id` filter on `GET admin/factories`.
No organization or customer endpoint changed. API reference:
`docs/api/v1/admin-platform.md`, OpenAPI schemas `PlatformDashboard`,
`PlatformSubscriptionPayment`, `PlatformAuditLog`.

Differences from the design text:

| Design | As built | Why |
|---|---|---|
| §7 G1: the feature catalogue in the dashboard response | `features_catalogue` on `GET admin/subscription-plans` | the plan form reads the plan list anyway; the dashboard stays figures only |
| §7 G1: `renewals` | `payments_received.count` | the same number (payments recorded in the period, §9); not duplicated |
| §5: `middleware.ts` | `src/proxy.ts` | Next.js 16 renamed the middleware convention to `proxy` |
| §5: login checks the role with `auth/me` | as designed; the login response's own user is not trusted for the role | — |
| §5 / §8: route handlers verify `Origin` | `Origin` host = `Host`, **or** `Origin: null` with `Sec-Fetch-Site: same-origin` | with `Referrer-Policy: no-referrer` browsers send `Origin: null` on native form POSTs (logout, no-JS login); `Sec-Fetch-Site` is set by the browser and cannot be forged cross-site |
| §5: CSP "self; no inline scripts except Next's nonce" | nonce for scripts **and** styles; no inline `style` attributes anywhere (SVG attributes for the chart) | stricter; no `unsafe-inline` at all in production |
| §6: plan form at `/plans/[id]` | view and edit are one page (`/plans/[id]`) with activate / deactivate | one screen per plan |
| §6: owner actions in factory detail | plus `/factories/[id]/owner` for the edit form | a full form is clearer than a dialog |
| §11: dashboard ≤ 12 queries | 10 queries in `PlatformDashboard`; the whole request (auth included) asserted ≤ 16 | — |
| §10: Playwright + axe "per screen" | also each open confirmation dialog; console errors / CSP violations fail a test | — |
| D9: `next start` in Docker | Next.js standalone server (`node server.js`) in the image; `next start` for local production runs | smaller image, no dev dependencies |

Verification (details in `docs/web/super-admin/TESTING.md`): backend 13
new tests, 41 / 41 mutants killed; web 75 unit / component tests, 18
Playwright tests with axe WCAG 2.1 AA on every screen, live checks 1–16
(28 / 28) with SQL cross-checks, security scan, screenshot matrix at 1440 /
1280 / 1024 / 768 in uz and ru.
