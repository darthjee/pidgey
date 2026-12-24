# Pidgey Admin Endpoints

These endpoints follow the Citadel conventions ([conventions.md](../conventions.md)) and the
authentication model ([authentication.md](../authentication.md)). Organization isolation is
defined in [organizations/scope.md](../../organizations/scope.md). Errors use
[conventions/errors.md](../conventions/errors.md).

| File | Content |
| --- | --- |
| [organization.md](pidgey-admin/organization.md) | `GET /organization.json`, `PATCH /organization.json`. |
| [smtp-connections.md](pidgey-admin/smtp-connections.md) | SMTP connections: list and create under `/integrations/:integrationId/`, then read, update, delete, activate, deactivate and test email on `/smtp-connections/:id*.json`. |
| [integrations.md](pidgey-admin/integrations.md) | `/integrations*.json`: list, create, read, rename, delete, enable, disable. |
| [api-tokens.md](pidgey-admin/api-tokens.md) | `/api-tokens*.json`: list, create (plain token returned once), revoke. |
| [request-logs.md](pidgey-admin/request-logs.md) | `POST /integration-request-logs/search.json`: paginated, filterable send-attempt history. |

## Endpoints

| Method & path | Purpose | Success |
| --- | --- | --- |
| `GET /organization.json` | Read the caller's organization | `200` |
| `PATCH /organization.json` | Update it | `200` |
| `GET /integrations/:integrationId/smtp-connections.json` | List an integration's connections | `200` |
| `POST /integrations/:integrationId/smtp-connections.json` | Create a connection in an integration | `201` |
| `GET /smtp-connections/:id.json` | Read one | `200` |
| `PATCH /smtp-connections/:id.json` | Update one | `200` |
| `DELETE /smtp-connections/:id.json` | Delete one | `204` |
| `POST /smtp-connections/:id/activate.json` | Make it its integration's active connection | `200` |
| `POST /smtp-connections/:id/deactivate.json` | Make it inactive | `200` |
| `POST /smtp-connections/:id/test.json` | Send a test email through it | `201` |
| `GET /integrations.json` | List integrations | `200` |
| `POST /integrations.json` | Create an integration | `201` |
| `GET /integrations/:id.json` | Read one | `200` |
| `PATCH /integrations/:id.json` | Rename one | `200` |
| `DELETE /integrations/:id.json` | Delete one, with its connections | `204` |
| `POST /integrations/:id/enable.json` | Turn it on | `200` |
| `POST /integrations/:id/disable.json` | Turn it off | `200` |
| `GET /api-tokens.json` | List tokens | `200` |
| `POST /api-tokens.json` | Create a token (plain token returned once) | `201` |
| `DELETE /api-tokens/:id.json` | Revoke a token | `204` |
| `POST /integration-request-logs/search.json` | List (paginated, filterable) the organization's send-attempt history | `201` |

- Reads with no body use `GET`. The "reads as `POST`" rule of
  [conventions/format.md](../conventions/format.md#paths) applies only when a read needs a
  body, which none of these does.
- The public sending API (`POST /v1/messages`) is not part of this surface: it keeps its own
  `/v1` contract ([sending.md](sending.md)).

## Access

- Every route goes through the [gate](../authentication/gate.md#the-gate): a valid cookie
  session of an `approved` user. Anyone else, including a `pending` caller, gets the gate's
  uniform `401`.
- **No admin check:** any approved user of the organization has the same access (the equal
  access policy of [organizations/entities.md](../../organizations/entities.md#equal-access-policy)).
- An instance admin has this access over **their own organization only**, like any other
  member; there is no cross-organization access to organizations, SMTP connections or API
  tokens or integrations (see [organizations/scope.md](../../organizations/scope.md)).
- The organization is always the authenticated user's `organization_id`, **as read by the
  gate**, never request input. Every query filters by it.
- Resources of another organization answer `404`, with the same body as an unknown id, as if
  they did not exist.

## Guards

Every route goes through, in this order (see
[authentication/gate.md](../authentication/gate.md#guard-order)):

1. **Origin check** on `POST`, `PATCH` and `DELETE`
   ([conventions/origin-check.md](../conventions/origin-check.md)); `GET` routes skip it.
2. **Gate** (above).
3. **Path id parsing** (`:id`, `:integrationId`) on the routes that take one (below).
4. **Body validation** ([conventions/validation.md](../conventions/validation.md)).
5. **Handler** (including the organization-scoped lookup).

An anonymous caller with an invalid `:id` or body gets the gate's `401`, never a `400`.

## `:id` path parameter

The routes `/smtp-connections/:id…`, `/integrations/:id…` and `/api-tokens/:id.json` take the
resource id in the path; `/integrations/:integrationId/smtp-connections.json` takes the id of
the integration, with the same rules.

| `:id` / `:integrationId` | Answer |
| --- | --- |
| Does not match `^[1-9][0-9]*$` (e.g. `0`, `-1`, `01`, `1.5`, `abc`) | `400 BAD_REQUEST` — `Validation failed (numeric string is expected)` |
| Well-formed but no such resource, out of range for the column (e.g. a huge number), or a resource of another organization | `404 NOT_FOUND` — `SMTP connection not found` / `Integration not found` / `API token not found` |

The format check runs after the gate and before body validation; the lookup runs in the
handler, and an unknown id answers `404` before the field rules are checked.

## Shared rules

- String fields are **trimmed** before validation, except secrets (the SMTP `password`),
  which are never trimmed. "Not empty" and length limits are checked after trimming.
- An optional field that is **absent or `null`** is "not given". A present but invalid value
  is `400 VALIDATION_FAILED`.
- **Unknown fields are dropped** ([conventions/validation.md](../conventions/validation.md)),
  including `id`, `organizationId` and timestamps: no endpoint changes them through a body
  field.
- Validation failures answer `400 VALIDATION_FAILED` with one `details` entry per failed
  rule, all reported at once ([conventions/errors.md](../conventions/errors.md#validation-errors)).
- Field names are `camelCase`; dates are ISO 8601 UTC with milliseconds
  ([conventions/format.md](../conventions/format.md#content-type)).
- **Lists** are ordered by `id` ascending and are **not paginated** in v1: they are small and
  organization-scoped (see the pagination item in [api/pending.md](../pending.md)) — except
  `POST /integration-request-logs/search.json`
  ([request-logs.md](pidgey-admin/request-logs.md)), which is paginated and ordered by
  `created_at` descending (`id` descending as a tiebreaker).

## Operator log

Every **successful** state change writes **one line** to the application (operator) log:

| Action | Route |
| --- | --- |
| `organization-update` | `PATCH /organization.json` |
| `smtp-connection-create` | `POST /integrations/:integrationId/smtp-connections.json` |
| `smtp-connection-update` | `PATCH /smtp-connections/:id.json` |
| `smtp-connection-delete` | `DELETE /smtp-connections/:id.json` |
| `smtp-connection-activate` | `POST /smtp-connections/:id/activate.json` |
| `smtp-connection-deactivate` | `POST /smtp-connections/:id/deactivate.json` |
| `smtp-connection-test` | `POST /smtp-connections/:id/test.json` |
| `integration-create` | `POST /integrations.json` |
| `integration-update` | `PATCH /integrations/:id.json` |
| `integration-delete` | `DELETE /integrations/:id.json` |
| `integration-enable` | `POST /integrations/:id/enable.json` |
| `integration-disable` | `POST /integrations/:id/disable.json` |
| `api-token-create` | `POST /api-tokens.json` |
| `api-token-revoke` | `DELETE /api-tokens/:id.json` |

Each line holds:

- the acting user's `users.id`;
- the organization's `organizations.id`;
- the action (above);
- the resource id (the organization, connection, integration or token id);
- for updates, the **names** of the changed fields (e.g. `host`, `password`), never their
  values.

**Format and destination:** the line is written through the Monolog logger built by
`Pidgey\Infra\LoggerFactory` (see
[architecture/backend.md](../../architecture/backend.md#logging)), at level **`info`**, to the
same destination as `error_log()` (an `ErrorLogHandler`). The log message is the **action
name**; the data is a JSON context:

| Context key | Content |
| --- | --- |
| `userId` | The acting user's id. |
| `organizationId` | The organization's id. |
| `connectionId` | The resource id, under this one key for every action: the SMTP connection, and for the organization, integration and API token actions their own resource's id. |
| `fields` | For updates, the array of changed field **names**; absent otherwise. |

The test email adds its outcome (`sent` or the `SMTP_*` code) to the context. Lines below
`LOG_LEVEL` (see
[architecture/configuration.md](../../architecture/configuration.md#logging)) are dropped.

It **never** includes SMTP passwords, the plain API token or its hash. The test email logs its
outcome (sent, or the `SMTP_*` code), not the recipient's address beyond what the
[send flow](../../email/send-flow.md) already logs. Reads (`GET`) write **no** operator log
line.

`integration-enable` and `integration-disable` are written on **every** successful call,
repeats that change nothing included, like activate and deactivate: the log records the
operator's action. An `integration-update` is written only when the name changed
(`fields: ["name"]`). Deleting an integration writes its single line, none for the connections
removed with it.

The same rule applies to every `500` path of these endpoints: what is logged identifies the
route, the acting user's id, the organization id and the error class or code, never request
body values, passwords or tokens.

## Pending decisions

Each detail file lists its own:

- [organization.md](pidgey-admin/organization.md#pending-decisions);
- [smtp-connections.md](pidgey-admin/smtp-connections.md#pending-decisions) (none left; the
  general API rate limits and the pagination of lists stay in
  [api/pending.md](../pending.md));
- [api-tokens.md](pidgey-admin/api-tokens.md#pending-decisions).
