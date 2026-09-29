# Admin & Organization endpoints (v1)

## GET /api/v1/admin/permissions

The permission catalog: every factory-scoped permission, its group, label and
whether it is owner-only (never grantable to an employee).

- **Authentication:** Bearer token — **SUPER_ADMIN only**
- **200**

```json
{
  "success": true, "message": "OK",
  "data": { "permissions": [
    { "key": "orders.view", "group": "orders", "label": "Orders view", "owner_only": false },
    { "key": "employees.create", "group": "employees", "label": "Employees create", "owner_only": true }
  ] }
}
```

- **Errors:** 401; 403 for every other role.

## GET /api/v1/organization/context

What the Organization app loads after login: the factory the user acts for
and their effective permissions.

- **Authentication:** Bearer token — **FACTORY_OWNER or EMPLOYEE** with an
  active factory membership.
- The factory is resolved **server-side** from the user's membership. A
  `factory_id` query parameter, body field or header sent by the client is
  ignored (tested).
- The permission list is a UI hint only; every organization endpoint enforces
  its permission itself.
- **200**

```json
{ "success": true, "message": "OK",
  "data": { "factory_id": 7, "factory": { "id": 7, "display_name": "Toza Gilam", "status": "active" },
            "is_owner": false, "permissions": ["orders.view", "orders.measure"] } }
```

- `factory` (Phase 9): the caller's own factory, for every member — also
  employees without `factory.view` (the Organization app's header).
- `subscription` (Phase 11): what the app adapts to — `state`
  (`trialing` | `active` | `past_due` | `expired` | `cancelled` | `none`),
  `read_only`, `plan` (`id`, `code`, `name`), `features`
  (`analytics`, `exports`, `advanced_reports`), `limits` (`max_employees`,
  null = unlimited), `trial_ends_at`, `current_period_ends_at`,
  `grace_ends_at` (only while `past_due`), `cancel_at_period_end`. No
  prices. See [subscriptions.md](subscriptions.md).

- Owners: `is_owner: true` and every permission, for their own factory.
  Employees: exactly the permissions their owner granted — none by default.
- **Errors:** 401; 403 for SUPER_ADMIN, CUSTOMER, and any owner/employee
  without an active membership (`You do not have an active factory
  membership.`) — e.g. an inactive or deleted employee, or a suspended or
  deleted factory.
