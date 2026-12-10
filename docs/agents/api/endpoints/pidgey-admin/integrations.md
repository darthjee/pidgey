# Integration Endpoints

Shared rules (access, guards, field rules, operator log) are in
[pidgey-admin.md](../pidgey-admin.md). The table is in
[organizations/data-model/integrations.md](../../../organizations/data-model/integrations.md).
Errors use [conventions/errors.md](../../conventions/errors.md).

| Method & path | Success |
| --- | --- |
| `GET /integrations.json` | `200` |

Integrations are **read-only** here: the list exists so that an
[API token](api-tokens.md#post-api-tokensjson) can be linked to them. No endpoint creates,
renames, enables, disables or deletes one, so every organization has only its
[`default` integration](../../../organizations/data-model/integrations.md#the-default-integration).
Management is specified in [specs/integrations.md](../../../specs/integrations.md).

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

The examples show the shape with several integrations; today the list holds only `default`.

## Errors summary

| Case | Answer |
| --- | --- |
| Not authenticated, or user not `approved` | gate's `401` |

## Testable rules

The implementation must cover at least:

- the item shape and the id order; `activeSmtpConnectionId` set or `null`;
- the gate's `401` for anonymous calls; no admin check;
- organization isolation: the list shows only the organization's integrations.

## Pending decisions

None.
