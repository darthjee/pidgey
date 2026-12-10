# Integrations: Admin API (spec)

Part of the [integrations spec](../integrations.md) (epic #311). Tables and
invariants are in [data-model.md](data-model.md). **Built:**
[`GET /integrations.json`](#get-integrationsjson) with the [integration item](#integration-item)
and the [API tokens](#api-tokens) section (S2, #318), and every other route here (S4a, #320); as
built in [integrations.md](../../api/endpoints/pidgey-admin/integrations.md),
[smtp-connections.md](../../api/endpoints/pidgey-admin/smtp-connections.md) and
[api-tokens.md](../../api/endpoints/pidgey-admin/api-tokens.md).

The shared rules of the admin surface are **unchanged** and stay in
[api/endpoints/pidgey-admin.md](../../api/endpoints/pidgey-admin.md): access (cookie session of
an approved user, no admin check), guards and their order, the origin check
(`403 FORBIDDEN` — `Cross-site request rejected`), `:id` handling, field rules (trimming,
unknown fields dropped, absent or `null` = not given), unpaginated lists ordered by `id`, and
the operator log. Errors use
[api/conventions/errors.md](../../api/conventions/errors.md).

The admin API is consumed only by the bundled frontend and is not bound by the `/v1`
additive-only rule, so its routes are reshaped without compatibility shims.

The example responses below are the source of the frontend fixtures, which copy them byte for
byte (see [frontend/testing.md](../../frontend/testing.md#api-response-fixtures)). They
describe one organization: integrations `1`, `3` and `7`.

| Method & path | Success | Change |
| --- | --- | --- |
| `GET /integrations.json` | `200` | new |
| `POST /integrations.json` | `201` | new |
| `GET /integrations/:id.json` | `200` | new |
| `PATCH /integrations/:id.json` | `200` | new |
| `DELETE /integrations/:id.json` | `204` | new |
| `POST /integrations/:id/enable.json` | `200` | new |
| `POST /integrations/:id/disable.json` | `200` | new |
| `GET /integrations/:integrationId/smtp-connections.json` | `200` | replaces `GET /smtp-connections.json` |
| `POST /integrations/:integrationId/smtp-connections.json` | `201` | replaces `POST /smtp-connections.json` |
| `GET /smtp-connections/:id.json` | `200` | same path |
| `PATCH /smtp-connections/:id.json` | `200` | same path |
| `DELETE /smtp-connections/:id.json` | `204` | same path |
| `POST /smtp-connections/:id/activate.json` | `200` | same path, scoped to the integration |
| `POST /smtp-connections/:id/deactivate.json` | `200` | same path, scoped to the integration |
| `POST /smtp-connections/:id/test.json` | `201` | unchanged |
| `GET /api-tokens.json` | `200` | item gains `integrations` |
| `POST /api-tokens.json` | `201` | body gains `integrationIds` |
| `DELETE /api-tokens/:id.json` | `204` | unchanged |

On every `/integrations/:id…` route, and for `:integrationId`, the
[`:id` rules](../../api/endpoints/pidgey-admin.md#id-path-parameter) apply: a malformed value
is `400 BAD_REQUEST`; an unknown, out-of-range or other-organization id answers
`404 NOT_FOUND` — `Integration not found`.

## Integration item

Example (the read answer wraps it as `{ "integration": <item> }`):

```json
{
  "id": 3,
  "slug": "invoices",
  "name": "Invoices",
  "enabled": true,
  "activeSmtpConnectionId": 12,
  "createdAt": "2026-10-17T12:00:00.000Z",
  "updatedAt": "2026-10-20T09:30:00.000Z"
}
```

| Field | Content |
| --- | --- |
| `id` | `integrations.id`. |
| `slug` | The immutable selector name. |
| `name` | Display name, as stored. |
| `enabled` | The integration's on/off flag. |
| `activeSmtpConnectionId` | Id of the integration's active connection, or `null` when it has none, so the UI can flag an integration that cannot send without a second request. |
| `createdAt`, `updatedAt` | ISO 8601 UTC with milliseconds. |

`organizationId` is not exposed: it is always the caller's organization.

## Field rules

| Field | Rules |
| --- | --- |
| `name` | **required** on create; string, not empty (after trimming), max 255 characters |
| `slug` | **required** on create, **never writable** afterwards; string, 1–64 characters, only `a`–`z`, `0`–`9` and `-` (upper case is rejected, not lowercased); unique in the organization, counting disabled integrations |

Every failure answers `400 VALIDATION_FAILED`. Messages follow the templates of
[conventions/validation.md](../../api/conventions/validation.md#message-templates) where one
exists.

The `slug` messages (decided in #320):

| Rule | Message |
| --- | --- |
| Missing or empty | `slug should not be empty` |
| Not a string | `slug must be a string` |
| Over 64 characters | `slug must be shorter than or equal to 64 characters` |
| Format | `slug must contain only lowercase letters, digits and hyphens` |
| Already used in the organization | `slug is already used in this organization` |
| Present and not `null` on `PATCH` | `slug cannot be changed` |

## `GET /integrations.json`

Lists the organization's integrations, ordered by `id` ascending, not paginated.

Success: **`200`**, `{ "integrations": [<integration item>, …] }` (an empty array when there
is none).

```json
{
  "integrations": [
    {
      "id": 1,
      "slug": "default",
      "name": "Default",
      "enabled": true,
      "activeSmtpConnectionId": 4,
      "createdAt": "2026-10-17T11:00:00.000Z",
      "updatedAt": "2026-10-17T11:00:00.000Z"
    },
    {
      "id": 3,
      "slug": "invoices",
      "name": "Invoices",
      "enabled": true,
      "activeSmtpConnectionId": 12,
      "createdAt": "2026-10-17T12:00:00.000Z",
      "updatedAt": "2026-10-20T09:30:00.000Z"
    },
    {
      "id": 7,
      "slug": "newsletter",
      "name": "Newsletter",
      "enabled": true,
      "activeSmtpConnectionId": null,
      "createdAt": "2026-10-21T10:00:00.000Z",
      "updatedAt": "2026-10-21T10:00:00.000Z"
    }
  ]
}
```

## `POST /integrations.json`

Creates an integration.

Request:

```json
{ "name": "Newsletter", "slug": "newsletter" }
```

- The integration starts **enabled** and with **no SMTP connection**. `enabled` in the body is
  dropped like any unknown field.
- A slug already used in the organization answers `400 VALIDATION_FAILED`, also when two
  concurrent creations race for it. The same slug in another organization is accepted.

Success: **`201`**:

```json
{
  "integration": {
    "id": 7,
    "slug": "newsletter",
    "name": "Newsletter",
    "enabled": true,
    "activeSmtpConnectionId": null,
    "createdAt": "2026-10-21T10:00:00.000Z",
    "updatedAt": "2026-10-21T10:00:00.000Z"
  }
}
```

One operator log line (`integration-create`, the new id).

## `GET /integrations/:id.json`

Success: **`200`**, `{ "integration": <integration item> }`.

## `PATCH /integrations/:id.json`

Renames an integration. **Only `name` is writable.**

Request:

```json
{ "name": "Invoices and receipts" }
```

- A non-`null` `slug` in the body answers `400 VALIDATION_FAILED` (the slug is immutable), and
  nothing is changed. `"slug": null` counts as "not given", as the shared rule says (decided in
  #320).
- `enabled` is dropped: it changes only through [enable and disable](#post-integrationsidenablejson-and-disablejson).
- A `name` that is `""` or whitespace only answers `400 VALIDATION_FAILED`.
- Renaming affects neither a token's links (by id) nor a selector (by slug).
- As on the other `PATCH` routes, a body that changes nothing answers `200` with the unchanged
  item and writes no log line.

Success: **`200`**, `{ "integration": <integration item> }`. When the name changed, one
operator log line (`integration-update`, the id, the changed field names).

## `DELETE /integrations/:id.json`

Deletes an integration (hard delete), with its SMTP connections.

Steps, in **one transaction**:

1. lock the integration row of the organization `FOR UPDATE`; unknown → `404`;
2. if **any non-revoked API token** is linked to it → `409 INTEGRATION_IN_USE`, nothing
   changes;
3. remove the links of revoked tokens, then the integration's SMTP connections, then the
   integration;
4. commit.

Success: **`204`**, no body. One operator log line (`integration-delete`, the id).

`409` answer:

```json
{
  "error": {
    "code": "INTEGRATION_IN_USE",
    "message": "The integration is linked to active API tokens"
  },
  "statusCode": 409,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

- "Active" tokens means non-revoked ones. A token of an organization with no approved user is
  not revoked, so it counts.
- To retire an integration still in use, disable it, or revoke the tokens linked to it first.
- Deleting an integration that holds an active connection is allowed when no non-revoked token
  is linked.
- `INTEGRATION_IN_USE` is a new specific code: it is added to the registry of
  [conventions/errors.md](../../api/conventions/errors.md#specific-codes).

## `POST /integrations/:id/enable.json` and `disable.json`

Turn the integration on or off. No body (any body is ignored).

- A single-row update of `enabled`: **no organization lock**, and no other integration is
  touched.
- **Idempotent:** enabling an enabled integration, or disabling a disabled one, answers `200`
  with the item.
- Which SMTP connection is active does not change.
- Disabling removes the integration from every linked token's candidates; the links stay.
  Enabling restores it.

Success: **`200`**, `{ "integration": <integration item> }`. Example after disabling `3`:

```json
{
  "integration": {
    "id": 3,
    "slug": "invoices",
    "name": "Invoices",
    "enabled": false,
    "activeSmtpConnectionId": 12,
    "createdAt": "2026-10-17T12:00:00.000Z",
    "updatedAt": "2026-10-25T12:00:00.000Z"
  }
}
```

One operator log line (`integration-enable` / `integration-disable`, the id).

The line is written on **every** successful call, idempotent repeats included (decided in #320).

## SMTP connections

Connections are always created and listed inside an integration, and then addressed by their
own id (shallow nesting). The organization-wide `GET /smtp-connections.json` and
`POST /smtp-connections.json` are **removed** (they answer the unknown-route `404`).

Everything not listed here is as in
[api/endpoints/pidgey-admin/smtp-connections.md](../../api/endpoints/pidgey-admin/smtp-connections.md):
field rules, write-only password, credential redirection, create ordering, host policy, the
test email and its limit, and `404 NOT_FOUND` — `SMTP connection not found`. A connection
belongs to the organization of its integration; another organization's connection answers that
same `404`.

### SMTP connection item

The item gains a read-only `integrationId`:

```json
{
  "id": 12,
  "integrationId": 3,
  "name": "Mailpit",
  "host": "mailpit",
  "port": 1025,
  "encryption": "none",
  "username": null,
  "hasPassword": false,
  "fromAddress": "noreply@example.com",
  "active": true,
  "createdAt": "2026-10-17T12:00:00.000Z",
  "updatedAt": "2026-10-20T09:30:00.000Z"
}
```

| Field | Content |
| --- | --- |
| `integrationId` | The integration holding the connection. **Not writable:** a connection cannot move to another integration. |
| `active` | Whether this is the active connection **of its integration**. |

The other fields are unchanged. `activate`, `deactivate`, `GET` and `PATCH` on a connection
answer `{ "smtpConnection": <item> }` with this item.

### `GET /integrations/:integrationId/smtp-connections.json`

Lists the connections of one integration, ordered by `id`, not paginated.

Success: **`200`**, `{ "smtpConnections": [<item>, …] }` (an empty array when there is none):

```json
{
  "smtpConnections": [
    {
      "id": 12,
      "integrationId": 3,
      "name": "Mailpit",
      "host": "mailpit",
      "port": 1025,
      "encryption": "none",
      "username": null,
      "hasPassword": false,
      "fromAddress": "noreply@example.com",
      "active": true,
      "createdAt": "2026-10-17T12:00:00.000Z",
      "updatedAt": "2026-10-20T09:30:00.000Z"
    },
    {
      "id": 13,
      "integrationId": 3,
      "name": "Office relay",
      "host": "smtp.example.com",
      "port": 587,
      "encryption": "tls",
      "username": "relay-user",
      "hasPassword": true,
      "fromAddress": "noreply@example.com",
      "active": false,
      "createdAt": "2026-10-18T08:15:00.000Z",
      "updatedAt": "2026-10-18T08:15:00.000Z"
    }
  ]
}
```

### `POST /integrations/:integrationId/smtp-connections.json`

Creates a connection inside the integration, **inactive**.

Request (same fields as today; `integrationId` and `active` in the body are dropped):

```json
{
  "name": "Office relay",
  "host": "smtp.example.com",
  "port": 587,
  "encryption": "tls",
  "username": "relay-user",
  "password": "s3cret",
  "fromAddress": "noreply@example.com"
}
```

Success: **`201`**:

```json
{
  "smtpConnection": {
    "id": 13,
    "integrationId": 3,
    "name": "Office relay",
    "host": "smtp.example.com",
    "port": 587,
    "encryption": "tls",
    "username": "relay-user",
    "hasPassword": true,
    "fromAddress": "noreply@example.com",
    "active": false,
    "createdAt": "2026-10-18T08:15:00.000Z",
    "updatedAt": "2026-10-18T08:15:00.000Z"
  }
}
```

- A disabled integration accepts new connections.
- An unknown or other-organization `:integrationId` answers
  `404 NOT_FOUND` — `Integration not found`, including when the integration is deleted while
  the create is in flight.
- One operator log line (`smtp-connection-create`, the new id).

### `GET`, `PATCH`, `DELETE /smtp-connections/:id.json`

Same paths and behaviour as today, organization-scoped through the integration.

- `PATCH` writes neither `integrationId` nor `active` (both dropped).
- Deleting the **active** connection is allowed: its integration then has no active connection
  and is not a candidate until another one is activated. Other integrations are not affected.

### `POST /smtp-connections/:id/activate.json`

Makes the connection the **only active connection of its integration**. No body.

Steps, in **one transaction**:

1. find the target connection of the organization; unknown → `404`;
2. lock its **integration** row `FOR UPDATE` (not the organization row), then the target
   connection row;
3. set `active = false` on every other connection of the **same integration**;
4. set `active = true` on the target;
5. commit.

Success: **`200`**, `{ "smtpConnection": <item> }` with `active: true`. One operator log line
(`smtp-connection-activate`, the id).

- Idempotent on the already active connection.
- Connections of other integrations are never touched.
- The integration lock serializes concurrent activations: exactly one connection of the
  integration ends up active. A unique index backs the rule
  ([data-model.md](data-model.md#at-most-one-active-connection-per-integration)).
- Allowed on a disabled integration, which stays disabled.

### `POST /smtp-connections/:id/deactivate.json`

Sets `active = false` on the target only, in a transaction that holds the same **integration**
lock. Idempotent. The integration then has no active connection until another one is
activated. Success: **`200`**, the item with `active: false`; one operator log line
(`smtp-connection-deactivate`, the id).

### `POST /smtp-connections/:id/test.json`

**Unchanged.** Any connection of the organization, by id: active or not, whatever its
integration's `enabled` flag. It needs no token and no token link. The test-email limit stays
per organization.

## API tokens

### API token item

The item (list and create answers) gains a read-only `integrations`:

```json
{
  "id": 5,
  "name": "Shop backend",
  "tokenPrefix": "pdg_",
  "scopes": ["send"],
  "integrations": [
    { "id": 3, "slug": "invoices", "name": "Invoices" },
    { "id": 7, "slug": "newsletter", "name": "Newsletter" }
  ],
  "createdAt": "2026-10-22T14:00:00.000Z",
  "lastUsedAt": "2026-10-23T09:30:00.000Z",
  "revokedAt": null
}
```

| Field | Content |
| --- | --- |
| `integrations` | The linked integrations, `{ id, slug, name }`, ordered by `id`. A deleted integration simply disappears from it (only possible on a revoked token), so a revoked token can show an empty array. `name` is the current one. |

The other fields are as in
[api/endpoints/pidgey-admin/api-tokens.md](../../api/endpoints/pidgey-admin/api-tokens.md#api-token-item).

### `GET /api-tokens.json`

Unchanged apart from the item. Revoked tokens are listed with their links.

```json
{
  "apiTokens": [
    {
      "id": 2,
      "name": "Legacy script",
      "tokenPrefix": "pdg_",
      "scopes": ["send"],
      "integrations": [{ "id": 1, "slug": "default", "name": "Default" }],
      "createdAt": "2026-10-10T08:00:00.000Z",
      "lastUsedAt": "2026-10-18T07:45:00.000Z",
      "revokedAt": "2026-10-19T16:00:00.000Z"
    },
    {
      "id": 5,
      "name": "Shop backend",
      "tokenPrefix": "pdg_",
      "scopes": ["send"],
      "integrations": [
        { "id": 3, "slug": "invoices", "name": "Invoices" },
        { "id": 7, "slug": "newsletter", "name": "Newsletter" }
      ],
      "createdAt": "2026-10-22T14:00:00.000Z",
      "lastUsedAt": "2026-10-23T09:30:00.000Z",
      "revokedAt": null
    }
  ]
}
```

### `POST /api-tokens.json`

Request:

```json
{ "name": "Shop backend", "scopes": ["send"], "integrationIds": [3, 7] }
```

| Field | Rules |
| --- | --- |
| `name`, `scopes` | Unchanged |
| `integrationIds` | **required**; non-empty array of integers, each the id of an integration of the organization. **Duplicates are removed** before storing, like `scopes` |

- An empty array, an unknown id and another organization's id all answer
  `400 VALIDATION_FAILED` with **the same message**
  (`integrationIds must be a non-empty list of the organization's integrations`), so the
  response is not an oracle for foreign ids.
- A missing field or a value that is not an array answers `integrationIds must be an array`,
  and a non-integer element `each value in integrationIds must be an integer`. When each is
  reported is in
  [api-tokens.md](../../api/endpoints/pidgey-admin/api-tokens.md#integrationids-messages).
- **Disabled integrations** and integrations **without an active connection** are accepted:
  their state may change later.

Steps: the token and its links are inserted in **one transaction**, which locks each named
integration row `FOR SHARE` and only links integrations of the caller's organization. On any
failure no token is created.

Success: **`201`**, the item plus `token`, the plain token returned once:

```json
{
  "apiToken": {
    "id": 5,
    "name": "Shop backend",
    "tokenPrefix": "pdg_",
    "scopes": ["send"],
    "integrations": [
      { "id": 3, "slug": "invoices", "name": "Invoices" },
      { "id": 7, "slug": "newsletter", "name": "Newsletter" }
    ],
    "createdAt": "2026-10-22T14:00:00.000Z",
    "lastUsedAt": null,
    "revokedAt": null,
    "token": "pdg_…"
  }
}
```

One operator log line (`api-token-create`, the token id only; the links are visible in the
admin API).

### Immutable links

There is **no token `PATCH`**: links, like scopes, are fixed at creation. To change what a
client can reach, create a new token and revoke the old one.
[`DELETE /api-tokens/:id.json`](../../api/endpoints/pidgey-admin/api-tokens.md#delete-api-tokensidjson)
is unchanged: a revoked token keeps its links.

## Operator log

New actions, one line per successful write, with the acting user's id, the organization id,
the action and the integration id (and, for updates, the changed field names), as in
[pidgey-admin.md](../../api/endpoints/pidgey-admin.md#operator-log). Never a token, a hash or a
password.

| Action | Route |
| --- | --- |
| `integration-create` | `POST /integrations.json` |
| `integration-update` | `PATCH /integrations/:id.json` |
| `integration-delete` | `DELETE /integrations/:id.json` |
| `integration-enable` | `POST /integrations/:id/enable.json` |
| `integration-disable` | `POST /integrations/:id/disable.json` |

`smtp-connection-create` is now written by the nested create route. `api-token-create` and the
other actions are unchanged.

## Errors summary

| Case | Answer |
| --- | --- |
| Cross-site `POST` / `PATCH` / `DELETE` | `403 FORBIDDEN` — `Cross-site request rejected` |
| Not authenticated, or user not `approved` | gate's `401` |
| Malformed `:id` / `:integrationId` | `400 BAD_REQUEST` — `Validation failed (numeric string is expected)` |
| Unknown, out of range or foreign integration | `404 NOT_FOUND` — `Integration not found` |
| Unknown, out of range or foreign connection | `404 NOT_FOUND` — `SMTP connection not found` |
| Invalid `name` or `slug`, slug already used, `slug` on `PATCH` | `400 VALIDATION_FAILED` |
| Missing, empty, unknown or foreign `integrationIds` | `400 VALIDATION_FAILED` |
| Delete while a non-revoked token is linked | `409 INTEGRATION_IN_USE` — `The integration is linked to active API tokens` |

## Edge cases

- **Deletion racing a token creation** that names the integration: creation locks it
  `FOR SHARE`, deletion `FOR UPDATE` and checks the links inside its own transaction, so they
  serialize. Either the token is created first and the deletion answers
  `409 INTEGRATION_IN_USE`, or the deletion wins and the creation answers the same
  `400 VALIDATION_FAILED` as for an unknown id, creating no token.
- **Revoked tokens only:** deleting the integration removes their links and its connections;
  each revoked token shows one integration fewer.
- **Activating a connection of a disabled integration:** allowed; the integration stays
  disabled and is still not a candidate.
- **Test email on a connection of a disabled integration:** allowed.
- **Concurrent activations within one integration:** serialized by the integration lock;
  exactly one ends active.
- **Concurrent activations in two integrations:** independent; both end active.
- **Concurrent enable and disable:** each is a single-row update; the last write wins.
- **Integration with no connection:** listed with `activeSmtpConnectionId: null`.

## Testable rules

The implementation must cover at least:

- every route's success code and body shape; the gate's `401` before `:id` parsing and
  validation; no admin check;
- organization isolation: `404` on every integration and connection `:id` route for another
  organization's resource; lists show only the organization's rows;
- `name` and `slug` rules, including upper case, 64 and 65 characters, a duplicate in the
  organization and the same slug in another organization;
- a created integration is enabled with `activeSmtpConnectionId: null`;
- `PATCH` writes `name` only; a `slug` in the body is `400` and changes nothing;
- delete answers `409 INTEGRATION_IN_USE` and changes nothing while a non-revoked token is
  linked; otherwise it removes the revoked tokens' links, the connections and the integration
  in one transaction;
- delete racing a token creation ends in one of the two serialized outcomes;
- enable and disable are idempotent, keep the active connection and touch no other
  integration;
- the nested list and create are limited to one integration; a created connection is
  inactive; the organization-wide routes are gone;
- `integrationId` and `active` are ignored on connection `PATCH`;
- activate and deactivate change only connections of the same integration; concurrent
  activations leave exactly one active;
- the test email works on an inactive connection and on a disabled integration's connection;
- `integrationIds`: required, deduplicated, one same message for empty, unknown and foreign
  ids; disabled and connection-less integrations accepted; no token created on failure;
- the token item's `integrations`, ordered by id, in both list and create;
- the operator log lines, ids only.
