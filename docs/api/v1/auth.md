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

**Errors**

- 401 `Invalid credentials.` — unknown account *or* wrong password (identical
  responses, and the same hashing work in both cases, so accounts can't be
  enumerated).
- 403 `Your account is suspended.` — only after a correct password.
- 422 — `login` / `password` missing.
- 429 — too many attempts (`Retry-After` header). While an account is
  locked every attempt is 429, even with the correct password; unknown
  logins are locked the same way; a successful login clears the count.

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

## Prepared, not yet exposed

The data model already supports these; endpoints arrive with their features
(see `docs/architecture/AUTHENTICATION.md`): password reset, email
verification, phone verification / OTP.
