# API Token Endpoints

Shared rules (access, guards, `:id` handling, field rules, operator log) are in
[pidgey-admin.md](../pidgey-admin.md). Token format, hashing, scopes and the checks on `/v1`
are in [authentication/api-tokens.md](../../authentication/api-tokens.md); the table in
[organizations/data-model/api-tokens.md](../../../organizations/data-model/api-tokens.md).
Errors use [conventions/errors.md](../../conventions/errors.md).

| Method & path | Success |
| --- | --- |
| `GET /api-tokens.json` | `200` |
| `POST /api-tokens.json` | `201` |
| `DELETE /api-tokens/:id.json` | `204` |

These routes manage tokens with the **cookie session**; an API token never authenticates them
(see [disjoint credentials](../../authentication/api-tokens.md#disjoint-credentials)).

## API token item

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
| `id` | `api_tokens.id`. |
| `name` | Label, as stored (after trimming). |
| `tokenPrefix` | `api_tokens.token_prefix`, the non-secret display prefix. |
| `scopes` | Array of scope names. |
| `integrations` | The [linked integrations](../../../organizations/data-model/api-token-integrations.md), `{ id, slug, name }`, ordered by `id`; `name` is the current one. Read-only. An empty array when the token has no link. |
| `createdAt` | ISO 8601 UTC with milliseconds. |
| `lastUsedAt` | Last successful use on `/v1`, or `null` if never used. |
| `revokedAt` | Revocation time, or `null` while the token is active. |

Never included: `token_hash`, `organizationId`, or the plain token (except `token` in the
create response, below).

## `GET /api-tokens.json`

Lists the organization's tokens, **including revoked ones** (with `revokedAt` set), ordered by
`id` ascending, not paginated.

Success: **`200`**, `{ "apiTokens": [<API token item>, …] }` (an empty array when there is
none). Revoked tokens are listed with their integrations.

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

## `POST /api-tokens.json`

Creates a token.

Request:

```json
{ "name": "Shop backend", "scopes": ["send"], "integrationIds": [3, 7] }
```

| Field | Rules |
| --- | --- |
| `name` | **required**; string, not empty (after trimming), max 255 characters. Not unique |
| `scopes` | **required**; non-empty array of strings, each a known scope name (v1: only `send`) |
| `integrationIds` | **required**; non-empty array of integers, each the id of an [integration](integrations.md) of the caller's organization |

- An unknown scope name → `400 VALIDATION_FAILED`
  (`each value in scopes must be one of the following values: send`).
- An empty array of scopes → `400 VALIDATION_FAILED` (`scopes should not be empty`).
- **Duplicates are removed** before storing, in `scopes` (`["send", "send"]` → `["send"]`) and
  in `integrationIds` (`[3, 3]` → `[3]`).
- Two tokens may share a `name`.
- **Disabled integrations** and integrations **without an active connection** are accepted:
  their state may change later.

### `integrationIds` messages

| Value | Message |
| --- | --- |
| Missing, `null` or not an array | `integrationIds must be an array` |
| An element that is not a JSON integer (a string, float, boolean, `null`, or a number too large for an integer) | `each value in integrationIds must be an integer` |
| Empty array, or any id that is not an integration of the organization (unknown, another organization's, `0`, negative) | `integrationIds must be a non-empty list of the organization's integrations` |

- The first two are shape errors: they are reported together with the `name` and `scopes`
  errors, in the order `name`, `scopes`, `integrationIds`.
- The third is checked only once the shape of the **whole** body is valid, so it is always the
  only detail (a blank `name` with `[]` reports only the `name` error).
- It is **one message for every cause**, so the answer is not an oracle for the ids of other
  organizations.
- An empty object (`{}`) is read as an empty array.

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "integrationIds must be a non-empty list of the organization's integrations",
    "details": [
      "integrationIds must be a non-empty list of the organization's integrations"
    ]
  },
  "statusCode": 400,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

### Creation

1. generate the plain token as in
   [authentication/api-tokens.md](../../authentication/api-tokens.md#format) (CSPRNG, `pdg_`
   prefix);
2. in **one transaction**: lock the named integration rows of the organization `FOR SHARE`, so
   none can be removed before the commit (rows of other organizations are neither read nor
   locked), and refuse the request when any id is not among them; store the SHA-256 hex in
   `token_hash`, the display prefix in `token_prefix`, the organization from the session,
   `name` and the deduplicated `scopes`; and
   [link](../../../organizations/data-model/api-token-integrations.md) the token to exactly
   those integrations. Any failure creates no token;
3. answer.

Success: **`201`**, the item plus `token`, the **plain token, returned once**:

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

- The plain token is **never** returned again (not by the list, not by any other route),
  never stored and never logged. A lost token cannot be recovered: revoke it and create a new
  one.
- One operator log line (`api-token-create`, the new id); never the plain token or its hash.
  The links are not logged: they are visible in the item.

## Immutable links

There is **no token `PATCH`**: a token's integrations, like its scopes, are fixed at creation.
To change what a token is linked to, create a new one and revoke the old one: adding a link
could silently redirect the token's selector-less traffic. A revoked token keeps its links. The links decide which connection a send with the token uses (see
[connection resolution](../sending.md#connection-resolution)).

## `DELETE /api-tokens/:id.json`

Revokes a token: sets `revoked_at` to now. The row is **kept** (it stays in the list with
`revokedAt`). No body.

Success: **`204`**, no body.

- A revoked token is rejected on `/v1` immediately (`401`, see
  [authentication/api-tokens.md](../../authentication/api-tokens.md#checks)).
- Revoking an **already revoked** token answers `204` again (idempotent) and keeps the
  original `revoked_at`.
- One operator log line (`api-token-revoke`, the id) when the token was active; none on an
  idempotent repeat.
- There is no un-revoke.

## Errors summary

| Case | Answer |
| --- | --- |
| Cross-site `POST` / `DELETE` | `403 FORBIDDEN` — `Cross-site request rejected` |
| Not authenticated, or user not `approved` | gate's `401` |
| Malformed `:id` | `400 BAD_REQUEST` — `Validation failed (numeric string is expected)` |
| Validation failure | `400 VALIDATION_FAILED` |
| Unknown, out of range or foreign `:id` | `404 NOT_FOUND` — `API token not found` |

## Edge cases

- `scopes` empty, containing an unknown name, or with duplicates → `400`, `400`,
  deduplicated.
- `scopes` not an array (e.g. `"send"`) → `400 VALIDATION_FAILED`.
- `scopes: ["admin"]` (the removed scope) → `400 VALIDATION_FAILED`.
- `integrationIds` naming one valid and one foreign id → `400`, no token created.
- A whitespace-only `name` → `400 VALIDATION_FAILED`.
- Revoking another organization's token → `404`, same body as unknown.
- Revoking an already revoked token → `204`.
- A token of an organization with no `approved` user is created normally (the creator is
  approved), but it is refused on `/v1` whenever the organization has no approved user (see
  [authentication/api-tokens.md](../../authentication/api-tokens.md#checks)).

## Testable rules

The implementation must cover at least:

- the item shape; `token_hash` never exposed; the plain token only in the create response,
  and its SHA-256 equals the stored `token_hash`;
- the gate's `401` for anonymous calls, before validation; no admin check;
- organization isolation: `404` on revoke for another organization's token; the list shows
  only the organization's tokens;
- `name` and `scopes` rules, including deduplication and unknown scopes;
- the list includes revoked tokens; revoke sets `revoked_at`, keeps the row and is idempotent;
- a revoked token is refused on `POST /v1/messages`;
- `integrationIds`: required, deduplicated, one same message for empty, unknown and foreign
  ids; disabled and connection-less integrations accepted;
- the token and its links are written together or not at all;
- the item's `integrations`, ordered by id, in both list and create;
- operator log lines on create and revoke, never containing the plain token or its hash.

## Pending decisions

- **Pending decision:** send the create response (the only one carrying the plain token)
  with `Cache-Control: no-store`, as defense in depth. v1 sends no cache headers, as
  everywhere else ([conventions/format.md](../../conventions/format.md#cache-headers); see
  the cache headers item in [api/pending.md](../../pending.md)).

Token expiration and finer-grained scopes are pending in
[authentication/api-tokens.md](../../authentication/api-tokens.md#pending-decisions).
