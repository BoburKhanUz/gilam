# Super Admin — customer support (v1)

All endpoints: Bearer token, **SUPER_ADMIN only** (`role:super_admin`);
every other role gets 403, no token 401. Base URL `/api/v1`. Schemas:
`AdminCustomer`, `PasswordResetRequest` in [../openapi.yaml](../openapi.yaml).
Design: `docs/architecture/PHASE_16B_ACCOUNT_SECURITY.md` §1 (decision Q13).

There is deliberately no customer list or search: support finds one
account by the exact phone or e-mail the customer gives, so the platform
never browses customers' personal data.

## GET /api/v1/admin/customers/lookup

Query `login` (required, ≤ 255): the phone or e-mail the customer signs in
with, normalized like the sign-in — a phone may contain spaces, dashes,
dots, parentheses or a `00` prefix; an e-mail is case-insensitive.

`200` → `data.customer`: `id`, `name`, `phone`, `email`, `status`,
`created_at`, `last_login_at` — enough to confirm who is calling.
`404` when no **customer** signs in with that login (owners, employees and
Super Admins are never found here; partial values match nothing).

## POST /api/v1/admin/customers/{customer}/reset-password

Body `password` + `password_confirmation` (8–72 characters, at least one
letter and one number — the registration rules). For a customer who forgot
their password:

- the password is replaced and **every session of the customer ends**;
- the failed-login lock of the customer's phone and e-mail is lifted, so
  the new password works at once (Phase 14, D4 locks an account after 10
  wrong passwords);
- the account status is unchanged — a suspended customer stays suspended.

`404` for any account that is not a customer's. Audit:
`admin.customer_password_reset` (platform scope; the password is never
logged). The Super Admin hands the temporary password over out of band;
the customer changes it in the app (`POST /api/v1/auth/change-password`).
