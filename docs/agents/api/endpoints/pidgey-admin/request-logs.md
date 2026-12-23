# Integration Request Log Endpoints

Shared rules (access, guards, field rules, operator log) are in
[pidgey-admin.md](../pidgey-admin.md). The table is in
[organizations/data-model/integration-request-logs.md](../../../organizations/data-model/integration-request-logs.md).
Errors use [conventions/errors.md](../../conventions/errors.md).

| Method & path | Success |
| --- | --- |
| `POST /integration-request-logs/search.json` | `201` |

`POST`, not `GET`: the endpoint needs a filter/pagination body, and
[conventions/format.md](../../conventions/format.md) is explicit that request bodies never go
in query strings. This is the **first paginated** list in the admin API — see
[pidgey-admin.md#shared-rules](../pidgey-admin.md#shared-rules) and
[api/pending.md](../../pending.md) for how it differs from every other (unpaginated) list.

## Request log item

```json
{
  "id": 42,
  "integrationId": 3,
  "integrationSlug": "invoices",
  "to": "user@example.com",
  "status": "sent",
  "createdAt": "2026-12-20T10:00:00.000Z"
}
```

| Field | Content |
| --- | --- |
| `id` | `integration_request_logs.id`. |
| `integrationId`, `integrationSlug` | The integration used, or both `null` once it has been deleted (same flat-fields style as the admin user item's `organizationId`/`organizationName`). |
| `to` | The logged `recipient` column — named `to` to match the public sending contract's field name, not the DB column name. |
| `status` | `sent` or `failed`. |
| `createdAt` | ISO 8601 UTC with milliseconds. |

`organizationId` and the API token used are never exposed. No message content is exposed
either: none is stored.

## Field rules

```json
{ "integrationId": 3, "page": 1, "perPage": 20 }
```

| Field | Rules |
| --- | --- |
| `integrationId` | optional; integer, minimum 1 when given |
| `page` | optional; integer, minimum 1; default `1` |
| `perPage` | optional; integer, minimum 1, maximum `100`; default `20` |

`null` or absent means "not given" for all three, same as elsewhere in the admin API. An
invalid `page`/`perPage`/`integrationId` (wrong type, out of range) answers
`400 VALIDATION_FAILED`.

`integrationId` is a **filter**, not a path id lookup: an id that doesn't exist, belongs to
another organization, or belonged to a now-deleted integration simply matches **no** rows — an
empty `requestLogs` array, never `404`. A deleted integration's old log rows have
`integration_id = NULL` (the FK's `ON DELETE SET NULL`), so they are excluded from any
`integrationId` filter and visible only in the unfiltered list.

## `POST /integration-request-logs/search.json`

Lists the organization's log rows, newest first: ordered by `created_at` descending, with `id`
descending as a tiebreaker when two rows share the same `created_at` (second-precision
`DATETIME`, so collisions are possible under load) — otherwise their relative order across
pages would be undefined.

A `page` past the last page answers `201` with an empty `requestLogs` array and the real
pagination metadata, never `400`/`404`.

Success: **`201`**:

```json
{
  "requestLogs": [
    {
      "id": 42,
      "integrationId": 3,
      "integrationSlug": "invoices",
      "to": "user@example.com",
      "status": "sent",
      "createdAt": "2026-12-20T10:00:00.000Z"
    }
  ],
  "pagination": { "page": 1, "perPage": 20, "totalCount": 57, "totalPages": 3 }
}
```

| Field | Content |
| --- | --- |
| `page`, `perPage` | Echo the resolved (defaulted) request values. |
| `totalCount` | Total matching rows, regardless of pagination. |
| `totalPages` | `ceil(totalCount / perPage)`. |

Like every read, it writes no operator log line. No admin check: any approved organization
member can call it.

## Errors summary

| Case | Answer |
| --- | --- |
| Cross-site `POST` | `403 FORBIDDEN` — `Cross-site request rejected` |
| Not authenticated, or user not `approved` | gate's `401` |
| Invalid `integrationId`, `page` or `perPage` | `400 VALIDATION_FAILED` |

## Testable rules

The implementation must cover at least:

- organization isolation (only the caller's org's rows; another org's `integrationId` filter
  matches nothing);
- pagination boundaries (`page` past the last page, `perPage` at/over the max, defaults when
  omitted, `totalCount`/`totalPages` correctness);
- `integrationId` filter: a match, no match, another org's id, a deleted integration's id
  (matches nothing since those rows are now `NULL`);
- ordering, including the `id` tiebreaker for same-timestamp rows;
- response item shape, including `integrationId`/`integrationSlug` both `null` after the
  integration is deleted;
- no admin check: any approved org member can call it; gate's `401` for anyone else;
- no operator log line is written;
- guard order (origin check before the gate's `401`, same as the other admin `POST`s).

## Pending decisions

None of its own; the general pagination pending decision in
[api/pending.md](../../pending.md) stays open for other list endpoints, but this endpoint's
shape (`POST .../search.json`, `page`/`perPage`, flat response envelope) is a reasonable
default for them to follow later if they need one.
