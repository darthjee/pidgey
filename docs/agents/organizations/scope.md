# Organization Scope

Organization-scoped resources:
- Users
- SMTP connections (see [email/smtp-connections.md](../email/smtp-connections.md); endpoints
  in [api/endpoints/pidgey-admin/smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md))
- API tokens (see [api/authentication.md](../api/authentication.md); endpoints in
  [api/endpoints/pidgey-admin/api-tokens.md](../api/endpoints/pidgey-admin/api-tokens.md))
- Integrations (see [data-model/integrations.md](data-model/integrations.md); endpoints
  in [api/endpoints/pidgey-admin/integrations.md](../api/endpoints/pidgey-admin/integrations.md)).
  A token is only linked to integrations of its own organization.

The organization itself is read and renamed through
[api/endpoints/pidgey-admin/organization.md](../api/endpoints/pidgey-admin/organization.md).
Every user of the organization has the same access to these endpoints (see
[api/endpoints/pidgey-admin.md](../api/endpoints/pidgey-admin.md#access)).

Isolation rules:
- The current organization is derived from the authenticated principal (authenticated user
  or API token), never from request input.
- Every repository query on these resources filters by `organization_id`. SMTP connections are
  scoped through their integration: the filter is on `integrations.organization_id`.
- Accessing another organization's resource returns `404`, not `403`, with the same body as
  an unknown id.

Admin exception:
- The admin's user-management endpoints (`/admin/users/*.json`, see
  [entities.md](entities.md#admin) and
  [api/endpoints/admin-users.md](../api/endpoints/admin-users.md)) are the **only** direct
  cross-organization access, and only over users (each admin user item also carries the
  user's organization id and name).
- No admin endpoint reads or edits another organization's integrations, SMTP connections or API
  tokens: an
  admin's direct access to them is limited to their own organization, like any other user's.
- This is not full isolation from the admin: user management includes account recovery, so
  the admin can take over any user's account and thus reach any organization indirectly. The
  admin is trusted with every account (see [entities.md](entities.md#admin), including the v1
  limits and the pending decisions on this).
