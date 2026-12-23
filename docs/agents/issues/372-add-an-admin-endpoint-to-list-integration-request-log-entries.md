# Issue: Add an admin endpoint to list integration request log entries

## Description

Part of the epic #369. Depends on the data-model sub-issue (#370, merged) for the
`integration_request_logs` table, the `IntegrationRequestLog`/`IntegrationRequestLogStatus`
models and the `IntegrationRequestLogRepository`.

Add an admin API endpoint that lists the logged `POST /v1/messages` send attempts for the
caller's organization, so operators can browse delivery history through the admin UI instead
of digging through server logs.

**Out of scope:**

- The data model itself and the write-path hook (#370, #371, already landed).
  `IntegrationRequestLogRepository` currently only has `create()` (used by #371's write-path
  hook); adding the paginated, filtered **read** method this endpoint needs to that
  repository **is** in scope here — it's the endpoint's own data access, not the write-path.
- The frontend page consuming this endpoint (#373, depends on this issue's contract).

## Problem

Today, the only way to investigate an integration failure is to dig through application
server logs. #370 and #371 now record every `POST /v1/messages` send attempt as a database
row (`integration_request_logs`), but nothing exposes those rows through the API yet — an
organization has no way to browse its own send history ("this email was sent to this other
destination") without shell/log access to the server.

## Expected Behavior

- Scoped to the caller's organization (equal-access policy, like every other `pidgey-admin`
  resource — no `is_admin` check).
- Paginated, ordered by `created_at` descending (newest first), with `id` descending as a
  tiebreaker when two rows share the same `created_at` (second-precision `DATETIME`, so
  collisions are possible under load) — otherwise their relative order across pages would be
  undefined.
- Filterable by `integrationId` (the only filter for this first pass; a `status` filter can
  be added later if needed).
- Returns, per entry: the integration (id/slug), the recipient (`to` address), the status,
  and the timestamp. Never message content (none is stored) and never the API token used
  (stored, but outside this endpoint's field list).

### `POST /integration-request-logs/search.json`

```json
{ "integrationId": 3, "page": 1, "perPage": 20 }
```

| Field | Rules |
| --- | --- |
| `integrationId` | optional; integer, minimum 1 when given |
| `page` | optional; integer, minimum 1; default `1` |
| `perPage` | optional; integer, minimum 1, maximum `100`; default `20` |

- `null` or absent means "not given" for all three, same as elsewhere in the admin API.
- An invalid `page`/`perPage`/`integrationId` (wrong type, out of range) answers
  `400 VALIDATION_FAILED`.
- `integrationId` is a **filter**, not a path id lookup: an id that doesn't exist, belongs to
  another organization, or belonged to a now-deleted integration simply matches **no** rows
  — an empty `requestLogs` array, never `404`. (A deleted integration's old log rows have
  `integration_id = NULL` per the FK's `ON DELETE SET NULL`, so they're excluded from any
  `integrationId` filter and visible only in the unfiltered list.)
- A `page` past the last page answers `201` with an empty `requestLogs` array and the real
  pagination metadata (not `400`/`404`).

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
| `id` | `integration_request_logs.id`. |
| `integrationId`, `integrationSlug` | The integration used, or both `null` once it has been deleted (same flat-fields style as the admin user item's `organizationId`/`organizationName`). |
| `to` | The logged `recipient` column — named `to` to match the public sending contract's field name, not the DB column name. |
| `status` | `sent` or `failed`. |
| `createdAt` | ISO 8601 UTC with milliseconds. |

**Guards:** origin check (it's a `POST`), gate, body validation, handler — the standard order
for a `POST` admin route. No admin check. No operator log line (it's a read, like every other
list endpoint).

## Solution

`POST /integration-request-logs/search.json`, not `GET`: it needs a filter/pagination body,
and `conventions/format.md` is explicit that "request bodies never go in query strings" — the
codebase has no query-string usage anywhere today. The one existing precedent for a filtered
admin list, `POST /admin/users/search.json`, follows the same shape, so this endpoint mirrors
it rather than introducing `GET` + query string as a second pattern. (`pidgey-admin.md`'s
"reads with no body use `GET`" rule still holds for `GET /integrations.json` etc. — those
truly take no input.)

`IntegrationRequestLogRepository` gets a new paginated, filtered read method (joining the
integration's current slug) alongside its existing `create()`.

### Alternative solutions considered

- **`GET` with query-string params** (`?integrationId=3&page=1&perPage=20`) — rejected: the
  codebase has no query-string usage anywhere, and the one existing filtered-list precedent
  (`admin/users/search.json`) is `POST` with a body, for the same "bodies never go in query
  strings" reason. Introducing `GET` + query string here would add a second, inconsistent
  pattern.
- **Cursor-based pagination** (an opaque cursor instead of `page`) — not needed for this
  first pass: page/`perPage` is simpler for the admin UI (#373) to render as a page control,
  and the `totalCount` cost (below) is accepted for now.

This is the first paginated list endpoint in the API; the general pagination pending decision
in `api/pending.md` stays open for other endpoints, but this issue's shape is a reasonable
default for them to follow later if they need one.

### Testing strategy

At least:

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

### Performance & security considerations

- Both query paths (filtered and unfiltered) are covered by the existing indexes
  (`ix_integration_request_logs_organization_id_created_at` and
  `..._organization_id_integration_id`) — no new index needed.
- `totalCount` costs one extra `COUNT` query per request; acceptable at this scale (one
  organization's log volume). Revisit (e.g. drop the count, or move to cursor pagination) if
  it shows up as a hot path later — not a blocker for this first pass.
- No new attack surface: no message content is stored to leak, the API token used is never
  returned, and organization scoping follows the same equal-access pattern as every other
  `pidgey-admin` resource.

## Benefits

- Operators can see which integration sent to which recipient, and whether it succeeded,
  without server/log access — closing the gap #369 set out to close.
- Establishes a concrete pagination/filter shape (`POST .../search.json`, page/`perPage`,
  flat response envelope) that other admin list endpoints can reuse once they need one,
  instead of each inventing its own.
- Keeps the existing safety guarantees: organization isolation, no message content exposure,
  no API token exposure.
