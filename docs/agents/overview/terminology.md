# Terminology

| Term | Definition |
| --- | --- |
| **Organization** | The tenant. Owns users, SMTP connections and API tokens. Created at registration together with its first user; never deleted in v1. See [organizations/entities.md](../organizations/entities.md). |
| **User** | A person who logs in to the admin UI. Has a unique username (to log in) and a unique email (for recovery), belongs to exactly one organization and has a user status. All users of an organization have equal access (no roles). |
| **Admin** | A user with `is_admin = true`: a global instance admin who is still a normal member of one organization. Their only extra power is managing users across the instance (search, edit, approve, deny, recovery). No admin endpoint reads or edits other organizations' SMTP connections or API tokens, but since user management includes account recovery the admin is trusted with, in effect, every account (indirect access to any organization). See [organizations/entities.md](../organizations/entities.md#admin). |
| **User status** | `pending`, `approved` or `denied`. Only `approved` users pass the gate. New users start `approved` only when `USER_APPROVAL_REQUIRED` is exactly `false`, otherwise `pending` (the default). See [organizations/entities.md](../organizations/entities.md#user-status-lifecycle). |
| **Session** | One login of a user in the admin UI, identified by a session id and carried by an access token and a refresh token. See [api/authentication.md](../api/authentication.md). |
| **Access token** | Short-lived credential of a session, sent in the `access_token` cookie. See [api/authentication.md](../api/authentication.md). |
| **Refresh token** | Long-lived credential of a session, stored hashed and rotated on each use to obtain a new access token. See [api/authentication.md](../api/authentication.md). |
| **Authorization request** | Device authorization: a pending login on one device, approved from another, already logged-in session. See [api/endpoints/auth/device-authorization.md](../api/endpoints/auth/device-authorization.md). |
| **SMTP Connection** | The settings (host, port, encryption, credentials, from address) Pidgey uses to deliver email on behalf of an organization. Belongs to one integration of the organization; at most one connection of each integration is active. |
| **Integration** | A named sender of an organization, grouping SMTP connections and linked to API tokens. API tokens are linked to integrations when created. The links decide which sender a token reaches. It can be enabled or disabled; every organization starts with the `default` one. See [organizations/data-model/integrations.md](../organizations/data-model/integrations.md). |
| **API Token** | A secret credential sent as `Authorization: Bearer <token>` by API clients. Belongs to an organization, carries a set of scopes, is stored hashed, and can be revoked. Distinct from the access and refresh tokens of an admin UI session. |
| **Scope** | A permission carried by an API token (in v1 only `send`). See [api/authentication.md](../api/authentication.md). |
| **Send Request** | A single call to `POST /v1/messages` asking Pidgey to deliver one message synchronously through the active SMTP connection of an integration linked to the API token. |
| **Outcome** | The result of a send request returned in the API response: success, or a categorized failure (see [email/failures.md](../email/failures.md)). |
