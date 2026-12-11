# Integrations: Rollout (spec)

Part of the [integrations spec](../integrations.md) (epic #311; S1 to S6 are built). This part
is temporary by nature: it is not folded into the as-built docs and is deleted with the spec.
The implementation sub-issues point at it.

## Backward compatibility

- **`/v1`:** route, payload, status codes, error codes and success body are unchanged. The only
  visible change is the `NO_SMTP_CONNECTION` message text, which clients never branch on
  ([sending.md](sending.md#no-candidate-failure)). The selector is the optional `integration`
  body field ([decided in #313](sending.md#request-selector)) and is additive. Every existing
  token keeps sending through the same connection as before, through
  its organization's `default` integration.
- **Admin API:** reshaped without compatibility shims (`GET` and `POST /smtp-connections.json`
  removed, new fields, `integrationIds` required). It is consumed only by the bundled frontend,
  which ships in the same release (backend and frontend are uploaded and swapped together). A
  browser tab still running the old frontend may get a `404` until reloaded, which is
  acceptable.
- **Clients:** `pidgey-client` and `pidgey-cli` need no release for S1–S4: no client spec or
  fixture asserts the message text, and S3 only regenerates the Node types. S5 brings the selector as a field of the message
  (`pidgey-client`) and an `--integration` flag (`pidgey-cli`), a patch release of both: the CLI
  requires the new library version, and both changelogs state the server floor by feature
  (#322). The version bump is left to the release PR. A
  server or client without selector support silently ignores the field
  ([sending.md](sending.md#silently-ignored-selector)).

## Deploy-order constraint

The release runs `bin/migrate` in staging **before** the swap, while the previous release is
still serving ([deployment/pipeline.md](../../deployment/pipeline.md)). So **every migration
must be compatible with the code of the release before it**:

- expand first, contract later;
- migrations are forward-only and hold **one statement per file**
  ([architecture/database.md](../../architecture/database.md#one-statement-per-file)), so each
  change below is several files;
- a merged migration is never edited and does not run twice: running the backfill again means
  new migration files;
- the previous release keeps writing rows between the migration and the swap, so a data
  migration cannot assume it saw every row.

## Slices

The order is forced. Each slice ships on its own without breaking sending, and updates
`docs/agents/` in its own change set.

| # | Content | Ordering constraint | Agents |
| --- | --- | --- | --- |
| S1 | Schema expand and backfill | First. Behaviour unchanged: sending still resolves per organization | backend |
| S2 | Token links on creation | After S1; before S3, so tokens created once S3 is live always have links | backend, frontend |
| S3 | Token-scoped send resolution | After S2. With only `default` integrations the result equals today's | backend, nodejs |
| S4 | Integration management | After S3: once an organization can have several active connections, an organization-wide lookup breaks | backend, frontend |
| S5 | Request selector on `/v1` | After S3 | backend, nodejs, cli, infra |
| S6 | Contract migrations | In a release after S4 is live, because migrations run while the previous code is still serving | backend |

The implementation sub-issues are created with `/arcanum-split-issue 311`. The selector decision
(#313) does not reshape S3, whose resolution already carries the selector filter; S5 owns the
payload validation, the `422 UNKNOWN_INTEGRATION` code, the fingerprint change, the OpenAPI
document and both clients.

### S1 — Expand and backfill

- New tables `integrations` and `api_token_integrations`.
- `smtp_connections.integration_id`, **nullable**, with its foreign key and index.
- `smtp_connections.active_integration_id` (generated) and its unique index.
- The [backfill](data-model.md#backfill): a `default` integration per organization, its
  connections moved into it, its tokens linked to it.
- `organization_id`, `active_organization_id` and the organization-level unique index
  **stay**.
- The code places every new SMTP connection in the organization's `default` integration and
  links every new API token to it, so rows created before S2 are covered.

**Decided** (#317): an organization registered after the backfill gets its `default`
integration **at registration**, in the transaction that creates it. A **get-or-create
fallback** when an SMTP connection or API token is stored covers organizations registered by the
previous release between the migration and the swap; **S2 removes it**. Creating it only when
first needed was rejected (in S2 a fresh organization would see an empty integration list), and
so was registration alone (it leaves the migrate-to-swap gap uncovered). As built:
[integrations.md](../../organizations/data-model/integrations.md#the-default-integration).

### S2 — Token links on creation

**Built** (#318). The backfill re-run is `0020`–`0022`; `0022` is tightened compared with
`0019`: it links only tokens with **no link at all** to `default`, so a token that already has
links is never widened. As built:
[api-token-integrations.md](../../organizations/data-model/api-token-integrations.md#migrations).

- `integrationIds` on [`POST /api-tokens.json`](admin-api.md#post-api-tokensjson) and
  `integrations` on the token item.
- A **read-only** [`GET /integrations.json`](admin-api.md#get-integrationsjson).
- The mandatory multi-select on token creation and the read-only links on the token list
  ([frontend.md](frontend.md#api-token-create)).
- The release **re-runs the idempotent backfill once**, to catch any row the previous code
  wrote during S1's migrate-to-swap window. It runs before any token with hand-picked links
  exists, so it widens no token.
- It **removes S1's get-or-create fallback**, since the re-run has given every organization of
  the deploy window its `default` integration.

### S3 — Token-scoped send resolution

**Built** (#319). The clients only regenerate types (`pidgey-client`); `pidgey-cli` is
untouched. As built:
[sending.md > Connection resolution](../../api/endpoints/sending.md#connection-resolution).

- [Resolution](sending.md#resolution) in the send handler, first candidate by integration id.
- The new `NO_SMTP_CONNECTION` message, with the docs, public guides, OpenAPI document and the
  generated Node types
  ([where the text changes](sending.md#where-the-message-text-changes)).

### S4 — Integration management

**Built.** Split into S4a, the backend (#320), and S4b, the integration screens (#321). **No
release between the two:** the screens before S4b use the routes S4a removes. As built:
[integrations.md](../../api/endpoints/pidgey-admin/integrations.md),
[smtp-connections.md](../../api/endpoints/pidgey-admin/smtp-connections.md) and
[frontend/screens.md](../../frontend/screens.md#integrations-screens).

- Integration create, read, rename, delete, enable and disable; the nested SMTP connection
  routes; activation scoped to the integration; the integration screens.
- The code stops reading **and writing** `smtp_connections.organization_id`, and stops reading
  `active_organization_id`.
- Its migrations make `organization_id` nullable (`0023`) and **drop the organization-level
  unique index** (`0024`), the contract step that ships here: S4 is the first code that needs
  several active connections per organization. Both are safe for the live S3 code, which still
  writes the column on every insert and deactivates siblings per organization, so it keeps at
  most one active connection per organization on its own.

**Decided** (#320): `organization_id` becomes nullable and S4 stops writing it, so S6 can drop
it in the very next release. Keeping the writes was rejected: S6 could not drop the column
while that code was live, costing one more release.

### S5 — Request selector

**Built** (#322). As built:
[sending.md > Request selector](../../api/endpoints/sending.md#request-selector). Both packages
get a patch-level change with an `Unreleased` changelog entry; the version bump is left to the
release PR.

The [request selector](sending.md#request-selector) as decided by #313, all additive:

- **backend:** validation of the optional `integration` field (edge-case table), the
  `422 UNKNOWN_INTEGRATION` answer, the selector filter fed by the field, and the fingerprint
  change (appended only when the request carries it);
- **OpenAPI:** `source/openapi/v1.json` (`integration` property, `UNKNOWN_INTEGRATION` code and
  `422` response) and the regenerated Node types;
- **`pidgey-client`:** `integration` as a message field (`MESSAGE_FIELDS`);
- **`pidgey-cli`:** the `--integration <slug>` flag, no environment variable;
- **docs:** the as-built docs and guides listed in
  [sending.md](sending.md#where-the-text-changes);
- **infra:** the client checks and the additive-only OpenAPI check.

The Python client is not part of S5 (follow-up #315).

### S6 — Contract migrations

**Built** (#323), as `0025`–`0030`. As built:
[smtp-connections.md](../../organizations/data-model/smtp-connections.md#migrations),
[schema-migrations.md](../../persistence/schema-migrations.md#integrations-files) and
[operations.md](../../deployment/operations.md#rerun-a-failed-workflow). **Release gating:** it
is merged only once the release containing S4 and S5 is tagged and live.

- The backfills run a last time (`0025`–`0027`), for rows written by a release older than S1
  during the deploy window. `0025` is **narrowed** compared with `0020`: it creates `default`
  only for an organization that has none and holds an orphan row (a connection with no
  integration, or a non-revoked token with no link), so a `default` deleted under S4 is not
  brought back. `0027` links only non-revoked tokens with no link.
- `smtp_connections.integration_id` becomes `NOT NULL`.
- `smtp_connections.active_organization_id` and `smtp_connections.organization_id` are
  dropped (the generated column first, since it depends on the other).

## Migration sequence

| Slice | Schema change | Compatible with the live code because |
| --- | --- | --- |
| S1 | Add the two tables, the nullable `integration_id`, `active_integration_id` and its unique index; backfill | Only additions; the old columns and index are intact |
| S2 | Backfill again (data only) | Idempotent; no schema change |
| S3 | None | |
| S4 | `organization_id` nullable (`0023`), then drop the unique index on `active_organization_id` (`0024`) | S3 still writes `organization_id` on every insert and keeps one active connection per organization by itself |
| S5 | None | |
| S6 | `integration_id` `NOT NULL`; drop `active_organization_id` and `organization_id` | The code live since S4 neither reads nor writes `organization_id` and does not read `active_organization_id` |

## Rollback

Migrations are forward-only. Up to S5 the schema changes keep the previous release working, so
redeploying it is possible (from S4 to S3, sending also needs the repair below). **S6 is the
point of no return.**

After a rollback to a server without the selector, the `integration` field is ignored and a
retry of a selector request with the same `Idempotency-Key` finds a different hash and answers
`422 IDEMPOTENCY_KEY_REUSED`; nothing is sent twice.

S4 needs care: it drops an index, and once it has been used an organization can hold several
integrations and several active connections, which the S3 admin screens and per-organization
activation do not know about.

**Decided** (#320): a rollback from S4 to S3 preserves **all data**: integrations, token links
and connections created by S4 stay, and redeploying S4 restores full management with no repair
step (one exception: [activations made under S3 after the repair](#side-effect-of-the-repair)).

**Decided** (#320): **sending is only partly preserved**, which is accepted as a rollback limit
with an operator repair. The winning connection of a token is the active connection of its
lowest-id enabled linked integration that has one. When that connection was created by S4 it has
`organization_id = NULL`, which the S3 send path cannot read, so `/v1` sending answers `500` for
that token until the repair is run. Tokens whose winning connection is a legacy row are
unaffected. It fails closed: nothing is sent and no other organization's connection is exposed.

Two alternatives were not taken: fixing the S3 send query and releasing that before S4, and
having S4 keep writing `organization_id`, which costs one extra release before S6.

This decision covers a rollback **to S3 only**. The latest release tag is 0.6.0, which predates
S1 to S3: if S1 to S4 ship in one release, a rollback to 0.6.0 has not been analysed or tested.

### Operator repair

It applies only **before S6**, which drops the column. Run once, **while S3 is serving**:

```sql
UPDATE smtp_connections c JOIN integrations i ON i.id = c.integration_id
SET c.organization_id = i.organization_id WHERE c.organization_id IS NULL;
```

One run is enough for that rollback, since S3 writes the column on every insert.

It was verified once, by hand, against a local MySQL, with the S4 and S3 applications on one
database; **no automated test covers it**:

- before it, S3 sending answered `500` for tokens whose winning connection was created by S4;
- after it, S3 sending answered `200` for those tokens, including with an encrypted SMTP
  password stored by S4, and the S3 connection list showed the rows;
- redeploying S4 afterwards works: S4 ignores the column.

#### Side effect of the repair

After the repair, activating a connection under S3, whose activation is per organization, also
deactivates the active connections of the organization's **other integrations**. Tokens linked
only to such an integration then get `409 NO_SMTP_CONNECTION`. Redeploying S4 does **not**
reactivate those connections: they must be activated again under S4.

### Other limits while S3 is serving again

There is no down migration.

Before the repair:

- connections created by S4 have `organization_id = NULL`, so the S3 admin API does not list
  them and S3 cannot edit, activate or delete them (the S3 screens were not tested); legacy
  connections, all in `default`, stay manageable;
- S3 per-organization activation deactivates only legacy rows: when an S4-created connection is
  active in `default`, activating a legacy one hits
  `uq_smtp_connections_active_integration_id` and answers `500`; nothing is corrupted.

Before and after the repair:

- **do not rotate the password key while rolled back:** S3's rotation reads `organization_id`
  and cannot rebuild the associated data of rows created by S4. Rotation after the repair was
  not tested, so the limit stays.

## Rollout tests

- After S1's migrations, the previous release's queries still work (old columns and index
  intact).
- Running the backfill again catches rows inserted after the first run, without duplicating any
  integration or link.
- After S4's migrations, the S3 queries still work (insert with `organization_id`, list and
  activate per organization), a connection without `organization_id` is valid, and two active
  connections in two integrations of one organization are accepted.
- S6, on a database migrated only up to `0024`: window rows are fixed, a deleted `default` is
  not brought back, a connection without an integration stops `0028`, and stored passwords
  still decrypt after `0030`. The S4 queries still work on the contracted schema.

## Removing the spec

Each slice folds its part into the as-built docs (see the
[fold-in map](../integrations.md#fold-in-map)). Once all slices are merged, delete
`docs/agents/specs/integrations.md`, `docs/agents/specs/integrations/` and the row in
[specs.md](../../specs.md).
