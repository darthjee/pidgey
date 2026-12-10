# Integration Endpoints

Shared rules (access, guards, path ids, field rules, operator log) are in
[pidgey-admin.md](../pidgey-admin.md). The table is in
[organizations/data-model/integrations.md](../../../organizations/data-model/integrations.md);
the SMTP connections of an integration are listed and created under it, in
[smtp-connections.md](smtp-connections.md).
Errors use [conventions/errors.md](../../conventions/errors.md).

| Method & path | Success |
| --- | --- |
| `GET /integrations.json` | `200` |
| `POST /integrations.json` | `201` |
| `GET /integrations/:id.json` | `200` |
| `PATCH /integrations/:id.json` | `200` |
| `DELETE /integrations/:id.json` | `204` |
| `POST /integrations/:id/enable.json` | `200` |
| `POST /integrations/:id/disable.json` | `200` |

On every `:id` route, a malformed value is `400 BAD_REQUEST`, and an unknown, out-of-range or
other-organization id answers `404 NOT_FOUND` — `Integration not found` (see
[path id parameters](../pidgey-admin.md#id-path-parameter)).

## Integration item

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
| `slug` | Stable public name, unique in the organization. |
| `name` | Display name, as stored. |
| `enabled` | The integration's on/off flag. |
| `activeSmtpConnectionId` | Id of the integration's active SMTP connection, or `null` when it has none, so the UI can flag an integration that cannot send without a second request. |
| `createdAt`, `updatedAt` | ISO 8601 UTC with milliseconds. |

`organizationId` is not exposed: it is always the caller's organization.

## Field rules

| Field | Rules |
| --- | --- |
| `name` | **required** on create; string, not empty, max 255 characters |
| `slug` | **required** on create, **never writable** afterwards; string, not empty, max 64 characters, only `a`–`z`, `0`–`9` and `-` (upper case is rejected, not lowercased); unique in the organization, counting disabled integrations |

Both are trimmed before validation. Failures answer `400 VALIDATION_FAILED`, one `details`
entry per failed rule, `name` messages before `slug` messages:

| Rule | Message |
| --- | --- |
| Missing, `null` (on create) or empty | `name should not be empty` / `slug should not be empty` |
| Not a string | `name must be a string` / `slug must be a string` |
| Too long | `name must be shorter than or equal to 255 characters` / `slug must be shorter than or equal to 64 characters` |
| Slug format | `slug must contain only lowercase letters, digits and hyphens` |
| Slug already used in the organization | `slug is already used in this organization` |
| Non-`null` `slug` on `PATCH` | `slug cannot be changed` |

- A slug that is both too long and malformed gets both messages.
- Whether a slug is already used is only known when the row is inserted, so that message is
  reported only once every other rule passed, alone.

## `GET /integrations.json`

Lists the organization's integrations, ordered by `id` ascending, not paginated.

Success: **`200`**, `{ "integrations": [<integration item>, …] }` (an empty array when there
is none). Like every read, it writes no operator log line.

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

```json
{ "name": "Newsletter", "slug": "newsletter" }
```

- The integration starts **enabled** and with **no SMTP connection**. `enabled` in the body is
  dropped like any unknown field.
- A slug already used in the organization answers `400 VALIDATION_FAILED`, also when two
  concurrent creations race for it (the database decides, never a `500`). The same slug in
  another organization is accepted.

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

```json
{ "name": "Invoices and receipts" }
```

- A field absent or `null` is "not given", `slug` included: `"slug": null` is accepted and
  changes nothing.
- Any other `slug` (`""` and the current value included) answers `400 VALIDATION_FAILED` —
  `slug cannot be changed`, and nothing is changed.
- A `name` that is `""` or whitespace only answers `400 VALIDATION_FAILED`.
- `enabled` is dropped: it changes only through
  [enable and disable](#post-integrationsidenablejson-and-disablejson).
- An unknown id answers `404` before the field rules are checked.
- Renaming affects neither a token's links (by id) nor the slug.

Success: **`200`**, `{ "integration": <integration item> }`. When the name changed, one
operator log line (`integration-update`, the id, `fields: ["name"]`). A body that changes
nothing (empty, or the stored name) answers `200` with the unchanged item and writes no line.

## `DELETE /integrations/:id.json`

Deletes an integration (hard delete), **with its SMTP connections**.

Steps, in **one transaction**:

1. lock the integration row of the organization `FOR UPDATE`; unknown → `404`;
2. if **any non-revoked API token** is linked to it → `409 INTEGRATION_IN_USE`, nothing
   changes;
3. remove the links of revoked tokens, then the integration's SMTP connections, then the
   integration;
4. commit.

Success: **`204`**, no body. One operator log line (`integration-delete`, the id).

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
  is linked. The `default` integration is deleted like any other.
- A revoked token keeps its other links and shows one integration fewer.
- **Racing a token creation** that names the integration: creation locks it `FOR SHARE`,
  deletion `FOR UPDATE`, so they serialize. Either the token is created first and the deletion
  answers `409`, or the deletion wins and the creation answers the same
  `400 VALIDATION_FAILED` as for an unknown id, creating no token.

## `POST /integrations/:id/enable.json` and `disable.json`

Turn the integration on or off. No body (any body is ignored).

- Only `enabled` of that integration changes: no organization lock, no other integration, and
  which SMTP connection is active stays as it was.
- **Idempotent:** enabling an enabled integration, or disabling a disabled one, answers `200`.
- Disabling removes the integration from every linked token's
  [candidates](../sending.md#connection-resolution); the links stay. Enabling restores it.
- Concurrent enable and disable: the last write wins.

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

One operator log line (`integration-enable` / `integration-disable`, the id) on **every**
successful call, repeats included.

## Errors summary

| Case | Answer |
| --- | --- |
| Cross-site `POST` / `PATCH` / `DELETE` | `403 FORBIDDEN` — `Cross-site request rejected` |
| Not authenticated, or user not `approved` | gate's `401` |
| Malformed `:id` | `400 BAD_REQUEST` — `Validation failed (numeric string is expected)` |
| Unknown, out of range or foreign `:id` | `404 NOT_FOUND` — `Integration not found` |
| Invalid `name` or `slug`, slug already used, `slug` on `PATCH` | `400 VALIDATION_FAILED` |
| Delete while a non-revoked token is linked | `409 INTEGRATION_IN_USE` — `The integration is linked to active API tokens` |

## Testable rules

The implementation must cover at least:

- every route's success code and body shape; the gate's `401` before `:id` parsing and
  validation; no admin check;
- organization isolation: the list shows only the organization's integrations, and every `:id`
  route answers `404` for another organization's;
- the list's id order; `activeSmtpConnectionId` set or `null`;
- the `name` and `slug` rules with their messages, including upper case, 64 and 65 characters,
  a duplicate in the organization and the same slug in another organization;
- a created integration is enabled with `activeSmtpConnectionId: null`;
- `PATCH` writes `name` only; a non-`null` `slug` is `400` and changes nothing; `"slug": null`
  is `200` with no change;
- delete answers `409 INTEGRATION_IN_USE` and changes nothing while a non-revoked token is
  linked; otherwise it removes the revoked tokens' links, the connections and the integration
  in one transaction; delete racing a token creation ends in one of the two serialized
  outcomes;
- enable and disable are idempotent, keep the active connection, touch no other integration
  and log every call;
- the operator log lines, ids and field names only.

## Pending decisions

None.
