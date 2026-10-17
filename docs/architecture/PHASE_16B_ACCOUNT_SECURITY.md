# Phase 16b — Account security

Two features the owner approved for launch
([`PHASE_16_PRODUCTION_AUDIT.md`](PHASE_16_PRODUCTION_AUDIT.md) §8):

- **Q13** — the Super Admin resets a customer's password (customers who
  forgot theirs had no way back in);
- **Q10** — TOTP two-factor authentication for the Super Admin, required
  in production.

## 1. Customer password reset (Q13)

Support flow: a customer who cannot sign in contacts support; the Super
Admin finds the account by its exact phone number or e-mail, confirms who is
calling (outside the system), sets a temporary password and tells the
customer, who changes it in the app (Profile → Change password).

| Endpoint | Rules |
|---|---|
| `GET /api/v1/admin/customers/lookup?login=` | Exact phone or e-mail, normalized like the login (spaces, dashes, dots, parentheses and a `00` prefix accepted; e-mail case-insensitive). Customers only; anything else, or no match, is 404 — there is no customer list or search, so the platform never browses personal data |
| `POST /api/v1/admin/customers/{customer}/reset-password` | `password` + `password_confirmation`, the platform password rules. Customers only (other roles 404). Every session of the customer ends; the failed-login lock of the customer's phone and e-mail is lifted, so the new password works at once. The account status is not changed (a suspended customer stays suspended) |

The audit log records `admin.customer_password_reset` (actor: the Super
Admin, subject: the customer, no values) — a platform action, shown with
its details in the platform audit log.

Admin web: **Mijozlar / Клиенты** — a lookup form, the customer's card
(name, phone, e-mail, status, registered, last sign-in) and a "Reset
password" dialog like the one for factory owners.

## 2. Super Admin two-factor authentication (Q10)

### 2.1 Properties

| Property | Value |
|---|---|
| Algorithm | TOTP, RFC 6238: HMAC-SHA1, 6 digits, 30-second steps; codes of the previous, current and next step are accepted |
| Secret | 20 random bytes (160 bits), shown once as Base32 and as an `otpauth://` QR code; stored encrypted with `APP_KEY` (Laravel's encrypter; `APP_PREVIOUS_KEYS` keeps old keys readable after a key change) |
| Replay | each time step is accepted once per account (`two_factor_last_used_step`, updated atomically) |
| Recovery codes | 10 single-use codes, 50 bits each (`XXXXX-XXXXX`), stored only as SHA-256 hashes; shown once, when created |
| Brute force | a challenge lives 5 minutes and allows 5 attempts; 5 failed second factors for an account within 15 minutes lock its second factor for the rest of the window (429) and send a Telegram warning — the password is then known to someone else |
| Sessions | a password alone never yields a token for an account with two-factor on; turning it on, turning it off and new recovery codes need the account's own session — turning it on or off ends every other session (the current one stays); the server command ends all of them |

### 2.2 Sign-in

```
POST /auth/login {login, password}
  └─ two-factor on → 202 {two_factor: {challenge, expires_at}}   (no token)
POST /auth/two-factor/challenge {challenge, code | recovery_code}
  └─ 200 {user, token}   — the same payload as a password login
```

- The challenge is a random 64-character value; only its SHA-256 hash is
  kept (cache, 5 minutes) with the user id, the device name and a keyed
  fingerprint of the password hash. The account is checked again at the
  second step: suspended, two-factor turned off or the password changed in
  between — the challenge is refused (401).
- Wrong code: 422 (attempts remain). Unknown, expired or exhausted
  challenge: 401 `two_factor_challenge_invalid` — sign in again. Locked
  account: 429 with `Retry-After`.
- Security log: `auth.two_factor.challenged`, `auth.two_factor.failed`
  (reason `invalid_code`, `invalid_recovery_code`, `too_many_failures`),
  then the usual `auth.login.succeeded`; a recovery code also logs
  `auth.two_factor.recovery_code_used` with the number left.

### 2.3 Enforcement

`AUTH_SUPER_ADMIN_TWO_FACTOR=required` (the default; `optional` for
development and tests): a Super Admin without confirmed two-factor
receives 403 `two_factor_setup_required` from every `/admin/*` endpoint;
`/auth/*` (profile, sign-out, password, two-factor setup) keeps working.
The admin web sends them to the security page.

### 2.4 Management (Super Admin, signed in)

| Endpoint | Body | Effect |
|---|---|---|
| `GET /auth/two-factor` | — | `enabled`, `confirmed_at`, `recovery_codes_left`, `required` |
| `POST /auth/two-factor` | `password` | a new pending secret: `secret`, `otpauth_url` (409 `two_factor_already_enabled` when on) |
| `POST /auth/two-factor/confirm` | `code` | turns it on; returns the recovery codes once; other sessions end |
| `POST /auth/two-factor/recovery-codes` | `password`, `code` | replaces the recovery codes; returns them once |
| `POST /auth/two-factor/disable` | `password`, `code` or `recovery_code` | turns it off (with enforcement, setup is required again) |

The four writes share `auth-password` with the password change (5 a
minute per user); a wrong code on new recovery codes or on turning it off
counts toward the account's lock like one at sign-in (the first code of a
set-up does not: whoever can call it already holds the session and the
password, and could read a new key anyway). The audit log records
`admin.two_factor_enabled`, `admin.two_factor_disabled` (`via: self` or
`console`), `admin.recovery_codes_regenerated` — platform actions, shown
with their details in the platform audit log.

### 2.5 Lost device

1. A recovery code signs in; then disable and set up again with the new
   phone.
2. No recovery code left: on the server,
   `./dc.sh exec app php artisan auth:two-factor:disable <e-mail>` turns
   it off, ends every session and is logged (`via: console`); the Super
   Admin sets it up again at the next sign-in ([`RUNBOOK.md`](../operations/RUNBOOK.md) §12).
   It never decrypts the key, so it also works when `APP_KEY` changed
   without `APP_PREVIOUS_KEYS` (the key can no longer be read).

### 2.6 Data

- `users.two_factor_secret` (encrypted text, hidden from serialization;
  whether it is set is read from the stored value, without decrypting),
  `users.two_factor_confirmed_at`, `users.two_factor_last_used_step`;
- `two_factor_recovery_codes` (`user_id`, `code_hash` unique per user,
  `used_at`), deleted with the user.

### 2.7 Admin web

- Login: after the password, a second step asks for the 6-digit code (or a
  recovery code). The BFF keeps the challenge in a sealed, HttpOnly,
  SameSite=Strict cookie (`cp_admin_two_factor`, AES-256-GCM with its own
  key derivation, so it can never pass for a session) for 5 minutes; the
  browser never sees it. `POST /auth/two-factor` (route handler) sends the
  code; "start over" drops the challenge. Without JavaScript both steps
  work as plain form posts.
- **Xavfsizlik / Безопасность** page: status; turn on (password → QR code
  and the key for manual entry → the first code → recovery codes shown
  once — copy, download, then "saved"); new recovery codes; turn off. The
  QR code is computed on the server (`qrcode-generator` 2.0.4: MIT, no
  dependencies) and drawn as an inline SVG — the secret never goes to a
  third party.
- With enforcement, any page whose API call answers
  `two_factor_setup_required` redirects to the security page.

### 2.8 Routes

144 API routes (136 before): `admin` +2 (the customer lookup and reset,
behind `two-factor`), a new `two-factor` surface of 5 (`auth:sanctum`,
`active`, `role:super_admin` — without the `two-factor` gate, so the
set-up is reachable), and 1 public (`POST /auth/two-factor/challenge`).
`tests/Feature/Security/RouteMatrixTest.php` classifies them; other roles
are refused the `two-factor` surface like `admin`.

### 2.9 Mobile apps

Customers and factory staff never have two-factor (Super Admins only), so
the apps' sign-in is unchanged. A Super Admin with two-factor on who tries
a mobile app gets the 202 without a token, which the apps do not expect:
no token is issued (as intended), but the app shows no specific message.
The apps refuse Super Admins anyway (they belong to the web panel).

## 3. Verification

Planned in the design, then run (2026-10-17, local Docker stack):

| Check | Result |
|---|---|
| Backend suite (PHPUnit, PostgreSQL) | 866 passed. New: `Unit/Support/Auth` (RFC 6238 Appendix B and RFC 4226 vectors, Base32 RFC 4648 vectors, recovery codes) 24; `Feature/Auth/TwoFactorLoginTest` 15 (no token before the second factor, each code once — also for two requests that read the account first, window ±1, a challenge's 5 attempts vs the account lock, the lock from any address with one Telegram warning, expiry, unknown challenges, a changed account, recovery codes once however typed, the security log without codes, keys or challenges); `Feature/Auth/TwoFactorManagementTest` 14 (set-up, replacement of a pending key, refusals with a reason, new recovery codes, turning off, enforcement — also before any record is looked up, fail-closed setting, the console command — also with an unreadable key); `Feature/Platform/CustomerPasswordResetTest` 8 |
| OpenAPI | every new response validated against `docs/api/openapi.yaml` (`OpenApiResponseContractTest`: 144 operations, each with a 2xx) |
| Security mutation check (`tests/Mutation/run.php`) | 45 new mutants killed: CS1–CS9 and TF1–TF36; the 66 older mutants on the files 16b touched re-run — all killed (the search texts of P12-A2 and P12-R1 updated for the new `admin` audit prefix and the `two-factor` middleware) |
| Pint | clean |
| Admin web | lint and typecheck clean; Vitest 110 passed (sealing of the challenge, both route handlers, the `/security` redirect, QR finder patterns, the code step, the security panel, schemas); production build |
| Playwright (throwaway database) | 28 passed: customer lookup and reset; a third Super Admin turns two-factor on, signs in with a code (after a wrong one) and with a recovery code, renews the codes and turns it off; axe clean on the security page and the code step |
| Production stack (`deploy/ci/smoke-test.sh`, release images built from this code) | passed, with a new step: a fresh Super Admin gets a token, `/admin` answers 403 `two_factor_setup_required`, `/auth/two-factor` reports `required: true` — the production default holds |

Tests updated because the route table grew (expected, listed for review):
`RouteMatrixTest` (144 routes, the challenge in `PUBLIC`, the `two-factor`
surface, `two-factor` among the admin guards), `RoutingConventionsTest`
(the challenge among the public routes), `OpenApiResponseContractTest`
(144 operations and the new calls), and the search texts of mutants
P12-A2 and P12-R1.
