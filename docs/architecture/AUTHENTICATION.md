# Authentication, Roles, Permissions & Tenant Context

Established in Phase 2. Companion to `MASTER_ARCHITECTURE.md`; API-level
details are in `docs/api/`.

## 1. User model: identity only

`users` holds identity and authentication data only: `name`, `phone`
(E.164), `email` (optional, lower-cased), `password` (bcrypt), `role`,
`status`, `email_verified_at`, `phone_verified_at`, `last_login_at`.

**Decision:** no factory, customer or employee data lives on `users`. Those
are separate domain models related to a user (Phase 3+):

```
users (identity) ──1:1── customer profile data    (customers)
      │          ──1:N── factory memberships      (owner / employees)  ──N:1── factories
      └─ role: account type, decides which API surface a user may use
```

Why: one person can later be a customer at one factory and staff at
another; memberships can gain history (hired/left); tenant isolation must
come from relationships, never from columns a user could influence; and
authentication code stays independent of the business domain.

**Phone is the primary identifier** (mobile-first market; factories take
orders by phone). Email is optional for customers and used by Super Admins.
Both are unique; login accepts either.

## 2. Roles

`App\Enums\UserRole`: `super_admin`, `factory_owner`, `employee`, `customer`.
One role per user. Stored in `users.role` with a foreign key to the `roles`
catalog table, so the database rejects unknown roles. The catalog rows ship
with the migration (users can't exist without them); `RoleSeeder` keeps
labels in sync with the enum.

| Role | Created by | How |
|---|---|---|
| CUSTOMER | themselves | `POST /api/v1/auth/register` — the only public account creation |
| FACTORY_OWNER | SUPER_ADMIN | `POST /api/v1/admin/factories` — created together with the factory (Phase 4) |
| EMPLOYEE | their FACTORY_OWNER | `POST /api/v1/organization/employees` — owner-only, joins the owner's factory (Phase 4) |
| SUPER_ADMIN | platform operator | `SuperAdminSeeder` from `SUPER_ADMIN_*` env (D7) |

Roles are never accepted from client input: registration rejects `role`
(and other privileged fields) with 422, and `role`/`status` are not
mass-assignable on the model — they are only set with `forceFill` by
server-side provisioning code.

## 3. Permissions

`App\Enums\Permission` — 33 factory-scoped permissions, string values used as
Gate abilities (`orders.view`, `employees.create`, …). Mirrored into the
`permissions` table by `PermissionSeeder`; Phase 5's per-employee grants will
reference `permissions.id`.

Resolution (`AppServiceProvider` → `Gate::before`):

| Role | Result for a permission ability |
|---|---|
| SUPER_ADMIN | allowed (platform-wide) |
| FACTORY_OWNER | allowed — only inside their own factory's tenant context |
| EMPLOYEE | allowed only if granted on their membership, and never for owner-only permissions |
| CUSTOMER | denied |

Non-permission abilities fall through to Laravel policies (added with each
domain model from Phase 3).

**Owner-only permissions:** `employees.create`, `employees.update`,
`employees.delete` can never take effect for an employee, whatever is stored.
This follows master spec §33 ("Only Factory Owner can create/update/
deactivate employees"; "Employee cannot create another employee"). §79.14's
wording ("unless permission explicitly allows it") conflicts with that; the
stricter rule was chosen as the least-privilege default. Allowing delegation
later is a one-line change in `Permission::isOwnerOnly()` plus a business
decision.

**Final (Phase 3, Decision 2):** a new employee starts with **zero**
permissions; the owner grants each one explicitly. **Final (Decision 1):**
only the factory owner manages employees; that authority is never a
grantable permission.

## 4. Enforcement layers

Every protected operation is enforced server-side; client-side hiding is a
convenience only.

1. **`auth:sanctum`** — valid, unexpired token → otherwise 401.
2. **`active`** — suspended accounts are refused (403) even with a valid token.
3. **`role:<roles>`** — which API surface: `/admin` (super_admin),
   `/organization` (factory_owner, employee), `/customer` (customer, later).
4. **`tenant`** — resolves the factory membership (below) → otherwise 403.
5. **`can:<permission>`** or a policy — the specific action.

Tests assert every non-public route carries `auth:sanctum` + `active`.

## 5. Tenant context (D1 foundation)

```
authenticated user
   → FactoryMembershipResolver::resolve(user)     (the ONLY place membership is decided)
   → FactoryMembership {userId, factoryId, isOwner, grantedPermissions}
   → TenantContext (request-scoped)               (the ONLY place tenant code reads factoryId from)
   → Gate / policies / (Phase 3) query scopes
```

- The `tenant` middleware (`ResolveFactoryContext`) runs on organization
  routes. Client-supplied `factory_id` / `owner_id` / `employee_id` never
  influence it (tested).
- `TenantContext::allows()` only authorizes the user the context was
  resolved for, so it can't be used to authorize someone else.
- `TenantContext::factoryId()` throws if called outside a tenant context —
  missing middleware fails loudly instead of leaking data.
- Binding (Phase 3): `EloquentFactoryMembershipResolver`:
  FACTORY_OWNER → the non-deleted factory with `factories.owner_id = user`;
  EMPLOYEE → the user's non-deleted, active `employees` row and its
  `employee_permissions`. A suspended or deleted factory, or an inactive or
  deleted employee, yields no membership (403).

### Tenant domain (implemented in Phase 3)

1. `factories.owner_id` (one non-deleted factory per owner) and `employees`
   (one current employment per user) + `employee_permissions` (explicit
   grants, none by default — Decision 2). This replaced the Phase 2 plan of a
   single `factory_memberships` table: owner rights are structural, not a
   grant (Decision 1). See `docs/database/DATABASE_DESIGN.md` §0.
2. `App\Tenancy\BelongsToFactory` on every tenant-owned model: a global
   scope filters reads by `TenantContext::factoryId()`, creates are stamped
   with it, writes naming another factory and moving a record between
   factories throw `CrossTenantWriteException`.
3. Composite foreign keys make cross-tenant references impossible in the
   database itself (order ↔ customer, item ↔ service/price, payment ↔ order).
4. Customer-owned data is authorized by ownership policies
   (`OrderPolicy`, `CustomerAddressPolicy`).
5. Cross-tenant tests at query, write, policy and HTTP level
   (`tests/Feature/Domain/TenantIsolationTest.php`).

Evolving the isolation strategy later (e.g. database-per-tenant for very
large tenants) means changing the resolver and the scope trait, not
controllers or queries.

## 6. Tokens

Sanctum personal access tokens, one per device (`device_name`). Explicit
`expires_at` = issue time + `AUTH_TOKEN_TTL_MINUTES` (default 30 days),
returned to the client; **Super Admin** logins use
`AUTH_ADMIN_TOKEN_TTL_MINUTES` instead (default 480 = 8 hours, Phase 12 D3). `cp_` prefix for secret scanning. Expired rows are
pruned daily by the scheduler. Logout revokes the current token; password
change revokes all others.

## 7. Password handling

bcrypt via Laravel's `hashed` cast (`BCRYPT_ROUNDS`, default 12). Rules:
8–72 characters (72 = bcrypt's input limit), at least one letter and one
number; Super Admin seed passwords need 12+ with upper/lower case, numbers
and symbols. Plain-text passwords are never stored, returned or logged
(`dontFlash`, explicit resource allow-lists, tested log content).

Login hashes a dummy value when the account doesn't exist, and returns the
same 401 for "unknown account" and "wrong password", so phone numbers can't
be enumerated. Suspension is revealed only after a correct password.

## 8. Prepared for later (not exposed yet)

| Capability | Already in place | To add with the feature |
|---|---|---|
| Password reset | `password_reset_tokens` table; Laravel password broker | `POST /auth/password/forgot` + `/reset` (email first); a phone-keyed token store for SMS resets |
| Email verification | `email_verified_at` | verification notification + endpoint |
| Phone verification / OTP | `phone_verified_at`; `auth-password`-style named limiters | a `VerificationCodeSender` contract with an SMS driver (none in development, per D4), code storage with expiry/attempt limits, and a config switch to require verified phones |

## 9. Security events & logging

Auth actions dispatch events implementing `App\Events\Auth\SecurityEvent`
(`auth.registered`, `auth.login.succeeded`, `auth.login.failed`,
`auth.logout`, `auth.password.changed`). `LogSecurityEvent` writes them as
JSON to `storage/logs/security-*.log` (90-day retention). The domain audit
log (`audit_logs`, Phase 4) records management actions — factory, owner,
employee, permission, service, price and customer changes — with actor,
factory, subject, metadata, IP and request id; keys containing
`password`, `token` or `secret` are stripped (FACTORY_MANAGEMENT.md §8). Failed logins record a
keyed HMAC of the identifier — attempts on one account correlate without
storing the phone number/email. Every log line carries `request_id` (and
`user_id` / `factory_id` when known) from Laravel's `Context`. In Docker,
application logs are JSON on stderr (`docker compose logs`).

## 10. Staff account management (Phase 4)

- Owner accounts: Super Admin only (`admin/factory-owners/{owner}`: view,
  update identity, suspend with reason, activate, reset password).
  `{owner}` binds only `factory_owner` users.
- Employee accounts: owner only (`employees.create/update/delete` are
  owner-only permissions, never effective for employees). Lifecycle:
  deactivate (no factory access, login allowed), activate, suspend (login
  blocked), revoke access, reset password, delete (soft) —
  FACTORY_MANAGEMENT.md §4.
- Suspending an account or resetting its password revokes **every** token
  immediately. Passwords are set by the owner/admin (no SMS/email flow, D4)
  and never logged.
- Permission grants: `PUT organization/employees/{id}/permissions` replaces
  the set; membership is resolved per request, so changes apply on the
  employee's next request.

## 11. Customer surface (Phase 5)

- `customer/*`: `auth:sanctum → active → role:customer`; owners, employees
  and the Super Admin get 403. No customer id appears in any path — every
  endpoint acts on the signed-in account.
- Address ids are looked up inside the caller's own profile (another
  customer's id → 404), then `CustomerAddressPolicy` re-checks ownership.
- Changing the e-mail requires `current_password` and clears
  `email_verified_at`; the phone (login identifier and the key for linking
  walk-in records) is not changeable until OTP exists (D4).
- A suspended customer gets 403 everywhere; factory-level blocking only
  stops new orders with that factory.


## 12. Super Admin web session (Phase 12)

The admin web app (`frontend/`, `SUPER_ADMIN_WEB.md`) is a
backend-for-frontend: its Next.js server calls `POST auth/login`
(`device_name: super-admin-web`), confirms `role = super_admin` with
`GET auth/me` and otherwise revokes the new token immediately
(`POST auth/logout`). The token is sealed (AES-256-GCM,
`ADMIN_WEB_SESSION_SECRET`) into an HttpOnly, SameSite=Strict cookie that
expires with the token (8 hours); the browser never sees a token or the API
URL. Logout revokes the token; an API 401 clears the cookie. Authorization
is unchanged: every call is checked by `auth:sanctum, active,
role:super_admin`. Details: `docs/web/super-admin/README.md`.
