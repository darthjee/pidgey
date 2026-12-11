# Issue: Integrations S6: contract migrations

## Description

Part of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md).

### Scope

- `smtp_connections.integration_id` becomes `NOT NULL`.
- Drop `smtp_connections.active_organization_id`, then `organization_id` (with its foreign key and index).
- Before the contract, re-run the idempotent backfills once more, to catch rows the pre-S1 code (0.6.0) wrote during the migrate-to-swap window of the release that ships S1–S5.

See [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md#s6--contract-migrations). This is the point of no return for rollback to S3 or earlier.

### Out of scope

- Deleting `docs/agents/specs/integrations.md`, `docs/agents/specs/integrations/` and the row in `specs.md`: that is #324, which runs after S6.
- The Python client selector (#315).
- Any application code change: no production code under `source/lib` reads or writes `smtp_connections.organization_id` or `active_organization_id` (S4a already stopped both; inserts write only `integration_id`).

### Order and release gating

- S4a settled the open question: it **stopped writing** `organization_id` and made it nullable (`0023`), so no extra release is needed. S6 can follow in the **next release after the one that ships S4/S5**.
- The latest tag is `0.6.0`, which predates S1. S6 must **not** be in the same release as S1–S5: its migrations run before the swap, while the previous code is still serving, and any code before S4 writes `organization_id`.
- **Gating rule:** merge the S6 PR only after the release containing S4a/S4b/S5 has been tagged **and** deployed live. Merging earlier would put S6 into that tag.

## Problem

Since S4a, the application neither reads nor writes `smtp_connections.organization_id` and no longer reads `active_organization_id`, but both columns (with the organization foreign key and index) are still in the schema, and `integration_id` is still nullable. The schema therefore still allows a connection without an integration and keeps a stale second tenant key that can drift from `integrations.organization_id`. In addition, if S1–S5 ship together from 0.6.0, rows the old code writes during that deploy's migrate-to-swap window are missed by the backfills.

## Expected Behavior

### Edge cases

- **The `default` integration was deleted under S4 and a window row remains** (a connection of that organization with `integration_id` `NULL`): `0025` creates `default` again and `0026` assigns the row to it. An organization with no orphan row keeps its `default` deleted.
- **A `NULL` `integration_id` still there at `0028`** (a backstop, for a row written while the migrations ran): `0028` fails with `Invalid use of NULL value`. The deploy stops before the swap and the live release is untouched. The operator assigns the row to an integration by hand (or deletes it) and reruns. Document this in `deployment/operations.md`.
- **Rows created by S4+ code** always carry `integration_id`, so they're unaffected.
- **Password associated data** (`pidgey:smtp-connection:v1:<organization_id>:<connection_id>`) already uses `integrations.organization_id`. Dropping the column changes no ciphertext, and key rotation keeps working.

### Backward compatibility and rollback

- The **S4/S5 code works** against the S6 schema: it neither reads nor writes the dropped columns, and it always writes `integration_id`.
- Rerunning an **older workflow**, or tagging an **older commit**, does **not** deploy it: `bin/migrate` stops before the swap, because the database has an applied migration that commit has no file for. Going back needs a **new tag** with the old code and **all migration files** (see [operations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/deployment/operations.md#rerun-a-failed-workflow), "Rerun a failed workflow").
- Going back to **S3 or anything earlier** (including 0.6.0) over S6 is **impossible**, even with a new tag: the column is gone. The S3 operator repair in `deployment/operations.md` stops applying and is replaced by this hard limit.

### Done when

- The behaviour above is built and tested.
- The affected docs under `docs/agents/` are updated in the same change set, naming the new rule instead of the retired one (see the spec's fold-in map).

## Solution

### Migrations

Each file holds exactly one statement (enforced by the runner). In order:

| File | Statement | Why |
| --- | --- | --- |
| `0025_rerun_backfill_default_integrations.sql` | Narrower than `0020`: insert a `default` integration only for an organization that has none **and** holds an orphan row (a connection with `integration_id` `NULL`, or a non-revoked token with no link) | Organizations registered by 0.6.0 during the S1–S5 deploy window. A `default` deleted on purpose, with no orphan row, is not brought back |
| `0026_rerun_backfill_smtp_connections_integration_id.sql` | Same as `0021`: set `integration_id` to the organization's `default` integration where it is `NULL` | Connections written by 0.6.0 in that window; must run while `organization_id` still exists |
| `0027_rerun_backfill_api_token_integrations.sql` | Like `0022`, but limited to **non-revoked** tokens with no link at all | Tokens created by 0.6.0 in that window. Since S4a, a non-revoked token can't have zero links (creation needs at least one link, and deleting an integration with live tokens answers `409`), so this widens no real token. Revoked tokens can lose all their links when an integration is deleted, so they are excluded so that `default` isn't attached to them |
| `0028_make_smtp_connections_integration_id_not_null.sql` | `ALTER TABLE smtp_connections MODIFY integration_id BIGINT NOT NULL` | The contract |
| `0029_drop_smtp_connections_active_organization_id.sql` | `ALTER TABLE smtp_connections DROP COLUMN active_organization_id` | The generated column depends on `organization_id`, so it goes first (its unique index is already gone in `0024`) |
| `0030_drop_smtp_connections_organization_id.sql` | `ALTER TABLE smtp_connections DROP FOREIGN KEY fk_smtp_connections_organization_id, DROP INDEX ix_smtp_connections_organization_id, DROP COLUMN organization_id` | One atomic statement: MySQL refuses to drop a column that a foreign key still uses |

### Alternatives considered

- **No re-run; rely on NOT NULL failing loudly.** Rejected as the only safeguard: the S1–S5 release will very likely leave some window rows, and a deploy blocked on them would need a manual fix. The re-runs are idempotent and cheap. NOT NULL failing stays as the **backstop**.
- **One migration for the whole contract.** Rejected: separate files keep each step readable and re-runnable. Each statement is atomic in MySQL 8, and the runner skips applied files.

### Testing strategy

- **`SchemaColumnsTest`:** `smtp_connections` has no `organization_id` or `active_organization_id`, and `integration_id` is non-nullable. Drop the "per organization" generated-column case.
- **`SchemaKeysTest`:** remove `ix_smtp_connections_organization_id` and `fk_smtp_connections_organization_id` from `smtp_connections`.
- **`PreviousReleaseCompatibilityTest`:** replace the inlined S3 statements (insert with `organization_id`, per-organization activation) with the previous release's (S4/S5) statements: insert with `integration_id` only, per-integration activation and list. All of them must work on the S6 schema.
- **Backfill re-run test** (extend `IntegrationsBackfillTest` or add one): seed window-style rows (an organization without `default`, a connection with `integration_id` `NULL`, a non-revoked token with no link, a revoked token with no link). After migrating: the first three are fixed, the revoked token stays unlinked, and nothing is duplicated.
- **NOT NULL backstop:** a connection whose organization has no `default` integration makes `0028` fail and leaves the schema unchanged.
- Clean `Fixtures` and `SchemaTestCase` of any `organization_id` on `smtp_connections`.

### Docs to update in the same change set

- `organizations/data-model/smtp-connections.md`: remove both legacy rows and the "until slice S6" notes, mark `integration_id` non-null, remove `organization_id` from the indexes, and list `0025`–`0030` under migrations.
- `organizations/data-model.md`: remove the "still exists, unused, until it is dropped (S6)" sentence.
- `persistence/schema-migrations.md`: add `0025`–`0030`.
- `deployment/operations.md`: replace the "redeploying #319 over #320" repair section with the S6 limit (only the S4/S5 release or later can be redeployed), and add the `0028` NOT NULL failure recovery.
- `email/password-encryption.md`: keep the wording about `integrations.organization_id`, and drop the mention of a "legacy" column that no longer exists.
- `specs/integrations/rollout.md`: mark S6 **Built**, with the as-built links (the file itself is deleted by #324).

## Benefits

### Performance and security

- `smtp_connections` is small (a handful of rows per organization), so the table rebuilds from `MODIFY … NOT NULL` and the drops are negligible. No online-DDL concerns.
- Dropping the column removes a stale tenant key that could have drifted from `integrations.organization_id`. Tenant isolation now has a single source (the `integrations` join), which the repository already uses everywhere.

- Completes the expand/contract cycle of epic #311, unblocking #324 (spec removal).
