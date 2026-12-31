# Auth endpoints (v1)

Base URL: `/api/v1`. Envelope, error format and rate limits:
[../README.md](../README.md). Schemas: [../openapi.yaml](../openapi.yaml).

## POST /api/v1/auth/register

Register a **customer** account. The only public account-creation endpoint;
Factory Owners are created by the Super Admin and Employees by their
Factory Owner (later phases). The role is always `customer`.

- **Authentication:** none
- **Rate limit:** `auth-register` — 5/min and 30/hour per IP

| Field | Rules |
|---|---|
| `name` | required, string, 2–120 chars |
| `phone` | required; international number, normalized to E.164 (`+998 90 111-22-33`, `00998901112233` → `+998901112233`); unique |
| `email` | optional, valid email, ≤ 255, lower-cased, unique |
| `password` | required, 8–72 chars, at least one letter and one number, must match `password_confirmation` |
| `password_confirmation` | required |
| `device_name` | optional, ≤ 100 — labels the issued token |
| `role`, `status`, `permissions`, `factory_id`, `owner_id`, `employee_id`, `is_admin` | **prohibited** — any value → 422 |

**201**

```json
{
  "success": true,
  "message": "Registration successful.",
  "data": {
    "user": {
      "id": 2, "name": "Aziz Karimov", "phone": "+998901112233",
      "email": "aziz@example.com", "role": "customer", "status": "active",
      "phone_verified_at": null, "email_verified_at": null,
      "created_at": "2026-09-27T05:39:10+00:00"
    },
    "token": { "type": "Bearer", "access_token": "2|cp_…", "expires_at": "2026-10-27T05:39:11+00:00" }
  }
}
```

**Errors:** 422 (validation, including any prohibited field), 429.

## POST /api/v1/auth/login

- **Authentication:** none
- **Rate limit:** `auth-login` — 5/min per account + IP, 30/min per IP; plus
  the per-account lock (Phase 14, D4): 10 wrong passwords for one login
  within 15 minutes, from any IP, lock it until the window ends

| Field | Rules |
|---|---|
| `login` | required — phone (any common formatting) or email |
| `password` | required |
| `device_name` | optional, ≤ 100 |

**200** — same `data` shape as registration (`user` + a new `token`).

**202** — Phase 16b: the password was right and the account has two-factor
authentication on (Super Admins). No token yet: send the challenge with a
code to [`POST /api/v1/auth/two-factor/challenge`](#post-apiv1authtwo-factorchallenge)
within 5 minutes.

```json
{
  "success": true,
  "message": "Enter the code from your authenticator app.",
  "data": { "two_factor": { "challenge": "pZ4…(64 characters)", "expires_at": "2026-10-17T09:05:00+05:00" } }
}
```

**Errors**

- 401 `Invalid credentials.` — unknown account *or* wrong password (identical
  responses, and the same hashing work in both cases, so accounts can't be
  enumerated).
- 403 `Your account is suspended.` — only after a correct password.
- 422 — `login` / `password` missing.
- 429 — too many attempts (`Retry-After` header). While an account is
  locked every attempt is 429, even with the correct password; unknown
  logins are locked the same way; a successful login clears the count.
  Also 429 for the right password while the account's second factor is
  locked (5 wrong codes within 15 minutes, below).

## POST /api/v1/auth/logout

Revokes the token used for this request. Other devices stay signed in.

- **Authentication:** Bearer token
- **200** `{"success": true, "message": "Logged out.", "data": {}}`
- **Errors:** 401, 403 (suspended)

## GET /api/v1/auth/me

The authenticated user's own profile.

- **Authentication:** Bearer token
- **200** `data.user` — same `User` object as above
- **Errors:** 401, 403 (suspended)

## POST /api/v1/auth/change-password

- **Authentication:** Bearer token
- **Rate limit:** `auth-password` — 5/min per user

| Field | Rules |
|---|---|
| `current_password` | required, must be the current password |
| `password` | required, 8–72 chars, letter + number, confirmed, different from `current_password` |
| `password_confirmation` | required |

**200** `{"success": true, "message": "Password changed. Other devices have been signed out.", "data": {}}`
— every other token of the user is revoked; the calling token stays valid.

**Errors:** 401, 403 (suspended), 422, 429.

## Sign in with Telegram (customers)

A customer signs in with a code from the platform's Telegram bot instead of
a password (design: `docs/architecture/TELEGRAM_LOGIN.md`):

1. The app calls `start`, keeps `request` and opens `bot_url`.
2. The customer presses **Start** and shares their own number in the bot.
3. The bot sends a 6-digit code; the customer copies it back to the app.
4. The app calls `verify` with `request` and the code → a token.

There is no separate registration: a phone nobody uses yet gets a new
customer account, with its phone verified and without a password. Staff and
Super Admins cannot sign in this way. Off (503) until the server has a bot.

Refusals with a `code`: 503 `telegram_login_unavailable`, 401
`telegram_login_expired`, 403 `staff_account`, `admin_account`.

## POST /api/v1/auth/telegram/start

- **Authentication:** none
- **Rate limit:** `auth-telegram` — 30/min per IP, shared with `verify`

| Field | Rules |
|---|---|
| `locale` | optional, `uz` or `ru` (default `uz`) — the bot's language and a new account's |
| `device_name` | optional, ≤ 100 — labels the issued token |

**201**

```json
{
  "success": true,
  "message": "Open the bot to get a code.",
  "data": { "telegram_login": { "request": "pZ4…(64 characters)", "bot_url": "https://t.me/example_bot?start=Xk2…", "expires_at": "2026-12-30T09:10:00+05:00" } }
}
```

`request` is the app's secret: a code is worthless without it, so it never
goes into a link, a log or an error report.

**Errors:** 422, 429, 503 `code: telegram_login_unavailable`.

## POST /api/v1/auth/telegram/verify

- **Authentication:** none
- **Rate limit:** `auth-telegram` — 30/min per IP, shared with `start`;
  5 attempts per sign-in

| Field | Rules |
|---|---|
| `request` | required, ≤ 128 — from `data.telegram_login.request` |
| `code` | required, 6 digits (spaces are ignored) — from the bot |

**200** — same `data` shape as registration (`user` + a new `token`).

**Errors**

- 401 `code: telegram_login_expired` — unknown, expired (10 minutes),
  already used or out of attempts: start again.
- 403 `code: staff_account` / `admin_account` — the phone belongs to a
  factory owner, an employee or a Super Admin. 403 without a code: the
  customer is suspended.
- 422 `errors.code` — a wrong code, or one older than 5 minutes (share the
  number again for a new one); the sign-in can be retried until its 5
  attempts are spent.
- 429.

## POST /api/v1/auth/telegram/webhook

Called by Telegram, never by a client: the messages customers write to the
bot. Registered with `php artisan telegram-login:webhook`.

- **Authentication:** the `X-Telegram-Bot-Api-Secret-Token` header
- **Rate limit:** none for Telegram; a phone gets at most 5 codes in 15
  minutes. Anyone else: 60/min per IP

**200** — the bot's answer as a Bot API `sendMessage` call, or an empty
success envelope when there is nothing to say (groups, other updates).

**Errors:** 403 (not Telegram), 422, 429.

## Sign in with an SMS code (customers)

The customer app's main sign-in (design: `docs/architecture/SMS_LOGIN.md`):

1. The app calls `start` with the phone and keeps `request`.
2. The customer types the 6-digit code from the SMS.
3. The app calls `verify` with `request` and the code → a token.

The account rules are those of the Telegram sign-in above. Off (503) until
the server has an SMS provider.

Refusals with a `code`: 503 `sms_login_unavailable`, 401
`sms_login_expired`, 403 `staff_account`, `admin_account`.

## POST /api/v1/auth/sms/start

- **Authentication:** none
- **Rate limit:** `auth-sms-start` — 10/min and 60/hour per IP; one message
  a minute and 5 an hour per phone

| Field | Rules |
|---|---|
| `phone` | required, an Uzbek number: `+998` and 9 digits (normalized first) |
| `locale` | optional, `uz` or `ru` (default `uz`) — the message's language and a new account's |
| `device_name` | optional, ≤ 100 — labels the issued token |

**201** — the same whether or not the number has an account.

```json
{
  "success": true,
  "message": "The code has been sent.",
  "data": { "sms_login": { "request": "pZ4…(64 characters)", "expires_at": "2026-12-30T09:05:00+05:00", "resend_in": 60 } }
}
```

`request` is the app's secret, as in the Telegram sign-in. For another
message call `start` again after `resend_in` seconds.

**Errors:** 422, 429 (`Retry-After`), 503 `code: sms_login_unavailable` (no
provider, or it did not take the message).

## POST /api/v1/auth/sms/verify

- **Authentication:** none
- **Rate limit:** `auth-sms-verify` — 30/min per IP; 5 attempts per sign-in

| Field | Rules |
|---|---|
| `request` | required, ≤ 128 — from `data.sms_login.request` |
| `code` | required, 6 digits (spaces are ignored) — from the SMS |

**200** — same `data` shape as registration (`user` + a new `token`) and
`new_account`: when true the account has a placeholder name, so ask for the
name and send it with `PATCH /api/v1/customer/profile`.

**Errors**

- 401 `code: sms_login_expired` — unknown, expired (10 minutes), already
  used or out of attempts: ask for a new code.
- 403 `code: staff_account` / `admin_account`, or without a code: the
  customer is suspended.
- 422 `errors.code` — a wrong code, or one older than 5 minutes; 5 attempts.
- 429.

## Two-factor authentication (Super Admin)

Phase 16b, decision Q10 (design: `docs/architecture/PHASE_16B_ACCOUNT_SECURITY.md` §2).
TOTP (RFC 6238: SHA1, 6 digits, 30 seconds — Google Authenticator,
Microsoft Authenticator, 1Password, Aegis…) for **Super Admin** accounts.

- **Required in production:** with `AUTH_SUPER_ADMIN_TWO_FACTOR=required`
  (the default; anything but `optional` means required) every `/admin`
  endpoint answers a Super Admin without it **403** with
  `code: two_factor_setup_required` until it is set up. `/auth/*` keeps
  working, so it can be. Development and the test suite use `optional`.
- **Each code works once:** a 30-second step already used is refused (also
  in two parallel requests); codes one step either side of now are
  accepted.
- **Lock:** 5 wrong second factors for one account within 15 minutes — any
  challenge, any IP, also on the management endpoints below — lock it for
  the rest of the window (429 with `Retry-After`, also at login with the
  right password) and send the operators a Telegram warning: someone may
  know the password.
- **Recovery codes:** 10 single-use `XXXXX-XXXXX` codes, shown only when
  they are made; only their SHA-256 hashes are stored. Case, spaces and
  dashes do not matter when typed.
- **Stored:** the key encrypted with `APP_KEY` (rotate it only with
  `APP_PREVIOUS_KEYS` — docs/operations/RUNBOOK.md §9); never shown again
  after set-up and never logged. The security log records each step
  (`auth.two_factor.*`) without codes, keys or challenges.
- **Lost the device and every recovery code:** `php artisan
  auth:two-factor:disable <e-mail or phone>` on the server
  (docs/operations/RUNBOOK.md §12) — ends every session.

Refusals with a `code`: 409 `two_factor_already_enabled`,
`two_factor_not_enabled`, `two_factor_not_pending`; 401
`two_factor_challenge_invalid`; 403 `two_factor_setup_required` (`/admin`).

## POST /api/v1/auth/two-factor/challenge

The second step of a sign-in: the challenge from the login's 202 and a
code (or a recovery code) → a token for the device named at login.

- **Authentication:** none
- **Rate limit:** `auth-two-factor` — 10/min per IP; 5 attempts per
  challenge; the account lock above

| Field | Rules |
|---|---|
| `challenge` | required, ≤ 128 — from `data.two_factor.challenge` of the 202 |
| `code` | the 6-digit code from the authenticator app; required without `recovery_code` |
| `recovery_code` | a recovery code instead; required without `code` |

**200** — same `data` shape as registration (`user` + a new `token`).

**Errors**

- 401 `code: two_factor_challenge_invalid` — unknown, expired (5 minutes)
  or out of attempts, or the account changed since the password step
  (suspended, two-factor turned off, password changed): sign in again.
- 422 — a field missing, or a wrong code (`errors.code`) / recovery code
  (`errors.recovery_code`); the same challenge can be retried until its 5
  attempts are spent.
- 429 — the account's second factor is locked (`Retry-After`), or the per-IP limit.

## GET /api/v1/auth/two-factor

- **Authentication:** Bearer token, **SUPER_ADMIN only** (works while set-up is required)

**200**

```json
{
  "success": true,
  "message": "OK",
  "data": { "two_factor": { "enabled": true, "confirmed_at": "2026-10-17T09:00:00+05:00", "recovery_codes_left": 9, "required": true } }
}
```

`enabled` — set up and confirmed (a key still waiting for its first code is
off); `required` — this server refuses `/admin` without it.

**Errors:** 401, 403 (not a Super Admin, suspended).

## POST /api/v1/auth/two-factor

Starts the set-up: a new key for the authenticator app. Nothing is on until
it is confirmed with its first code; starting again replaces a key that was
never confirmed.

- **Authentication:** Bearer token, **SUPER_ADMIN only**
- **Rate limit:** `auth-password` — 5/min per user

| Field | Rules |
|---|---|
| `password` | required, the current password |

**200**

```json
{
  "success": true,
  "message": "Add the key to your authenticator app, then confirm with its first code.",
  "data": { "setup": { "secret": "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP", "otpauth_url": "otpauth://totp/Carpet%20Platform:boss%40example.uz?secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP&issuer=Carpet%20Platform&algorithm=SHA1&digits=6&period=30" } }
}
```

Show `otpauth_url` as a QR code and `secret` for typing in. The issuer is
`AUTH_TWO_FACTOR_ISSUER` (default `APP_NAME`).

**Errors:** 401, 403, 409 `two_factor_already_enabled`, 422 (wrong password), 429.

## POST /api/v1/auth/two-factor/confirm

Turns two-factor authentication on with the first code of the new key.
Every other session of the account ends (this one stays). Audited
`admin.two_factor_enabled`.

- **Authentication:** Bearer token, **SUPER_ADMIN only**
- **Rate limit:** `auth-password` — 5/min per user

| Field | Rules |
|---|---|
| `code` | required, the 6-digit code |

**200** — the recovery codes; this is the only time they are shown.

```json
{
  "success": true,
  "message": "Two-factor authentication is on. Other sessions have been signed out.",
  "data": { "recovery_codes": ["7KQ2M-XH4PD", "…10 codes"] }
}
```

**Errors:** 401, 403, 409 `two_factor_not_pending` (start with
`POST /auth/two-factor`) / `two_factor_already_enabled`, 422 (wrong code), 429.

## POST /api/v1/auth/two-factor/recovery-codes

New recovery codes; every earlier one stops working. Needs a current code
as well as the password, so a stolen session alone cannot mint lasting
access. Audited `admin.recovery_codes_regenerated`.

- **Authentication:** Bearer token, **SUPER_ADMIN only**
- **Rate limit:** `auth-password` — 5/min per user; wrong codes count toward the account lock

| Field | Rules |
|---|---|
| `password` | required, the current password |
| `code` | required, a current code |

**200** — `data.recovery_codes`: 10 new codes, shown once.

**Errors:** 401, 403, 409 `two_factor_not_enabled`, 422 (wrong password or code), 429.

## POST /api/v1/auth/two-factor/disable

Turns two-factor authentication off: the key and every recovery code are
removed and every other session ends (this one stays). Where it is
required, `/admin` refuses again until it is set up. Audited
`admin.two_factor_disabled` (`via: self`).

- **Authentication:** Bearer token, **SUPER_ADMIN only**
- **Rate limit:** `auth-password` — 5/min per user; wrong codes count toward the account lock

| Field | Rules |
|---|---|
| `password` | required, the current password |
| `code` | a current code; required without `recovery_code` |
| `recovery_code` | a recovery code instead; required without `code` |

**200** `{"success": true, "message": "Two-factor authentication is off. Other sessions have been signed out.", "data": {}}`

**Errors:** 401, 403, 409 `two_factor_not_enabled`, 422 (wrong password, code or recovery code), 429.

## Prepared, not yet exposed

The data model already supports these; endpoints arrive with their features
(see `docs/architecture/AUTHENTICATION.md`): password reset, email
verification.
