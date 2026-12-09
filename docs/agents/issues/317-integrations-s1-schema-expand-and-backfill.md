# Issue: Integrations S1: schema expand and backfill

## Description

First slice (S1) of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); target schema: [data-model.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/data-model.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md).

S1 expands the schema and backfills existing data so every organization has a `default` integration holding its connections and linked to its tokens. **Sending behaviour is unchanged.** Agents: backend.

## Problem

Later slices (token links in S2, token-scoped resolution in S3, integration management in S4) need integrations to exist for every organization, connection and token. The release runs `bin/migrate` while the previous release is still serving, so every migration must work with the previous code: expand first, contract later, forward-only, one statement per file. The schema also has to cover organizations, connections and tokens created after the backfill, including those written by the old code between migrate and swap.

## Expected Behavior

### In scope

- New tables `integrations` and `api_token_integrations`.
- `smtp_connections.integration_id` (**nullable**, foreign key, index) and generated stored `active_integration_id` with its unique index.
- Idempotent backfill: one enabled `default` integration per organization (including those with no connection), holding its connections with `active` (and `updated_at`) preserved; every token of the organization, revoked ones included, linked to it.
- A newly registered organization gets its `default` integration; new SMTP connections and new API tokens are placed in the organization's `default` integration.
- `organization_id`, `active_organization_id` and the organization-level unique index **stay**.

### Out of scope

- No admin API change: `integration_id`, `active_integration_id` and integrations are not exposed by any endpoint (read-only `GET /integrations.json` and `integrationIds` on tokens are S2).
- No frontend change.
- Sending still resolves per organization; nothing reads `integration_id` or `api_token_integrations` yet (S3).
- Activation and deactivation still work per organization; `active_organization_id` and its unique index are untouched (index dropped in S4).
- The S2 re-run of the backfill.

### Tests

The test database is migrated before the suite runs, so backfill tests seed rows the previous-release way (no `integration_id`, no link, no `default` integration) and then execute the backfill migration files' SQL directly.

- The previous release's queries still work after the migrations: inserting a connection and a token without the new columns or links, activating and deactivating per organization, and its selects.
- Backfill on several organizations (with and without connections, with active and inactive connections, with revoked tokens): one `default` integration each, every connection moved with `active` and `updated_at` preserved, every token linked.
- Re-running the backfill catches newer rows without duplicating integrations or links.
- A password stored before the backfill still decrypts after it.
- Schema tests (`SchemaTestCase`) for `integrations`, `api_token_integrations` and the new `smtp_connections` columns and indexes.
- The `active_integration_id` index rejects a second active connection in one integration; the `(organization_id, slug)` unique accepts the same slug in two organizations and rejects it twice in one. (Several active connections across integrations of one organization cannot be tested until S4 drops the organization-level index.)
- Registering an organization creates its `default` integration in the same transaction (rolled back together on failure).
- Storing a connection or token for an organization with no `default` integration creates it once; concurrent creations end with a single integration.
- Token creation writes the token and its link atomically.

### Done when

- The behaviour above is built and tested.
- The affected docs under `docs/agents/` are updated in the same change set, naming the new rule instead of the retired one (see the spec's fold-in map), and the S1 pending decision in `rollout.md` records the decision below.

## Solution

### Decision: when a new organization gets its `default` integration

**At registration, with a get-or-create fallback** where S1 stores rows.

- **Eager, at registration (primary path).** `Registration` already creates the organization and its first user in one transaction; the `default` integration (`name` `Default`, slug `default`, enabled — the same values as the backfill, defined once in code) is inserted in that same transaction.
- **Get-or-create fallback (deploy window).** An organization registered by the old code between migrate and swap misses both the backfill and the new registration path. When S1 code stores a new SMTP connection or API token, it looks up the organization's `default` integration and creates it if missing; the unique `(organization_id, slug)` index makes this race-safe.
- **Fallback lifetime.** Removed in S2, once S2's backfill re-run has caught every window organization.
- **Lazy-only rejected:** in S2 a fresh organization would see an empty read-only `GET /integrations.json` and could not create a token unless reads created integrations.
- **Registration-only rejected:** leaves the migrate-to-swap gap uncovered until S2.

### Approach

- **Backfill as SQL migrations**, not a `bin/` script: the rollout spec runs data migrations through `bin/migrate` before the swap, and a re-run is a new set of migration files (S2). Each backfill statement is set-based and idempotent on its own (`NOT EXISTS` / `WHERE integration_id IS NULL`), so the S2 files can be copies of these.
- **`NOT EXISTS` instead of `INSERT IGNORE`** in the backfill: `INSERT IGNORE` would also swallow unrelated errors (foreign key, truncation).
- **`IntegrationRepository`** (new) holds the `default` integration's values in one place and offers `createDefault(organizationId)` (used by `Registration`, inside its transaction) and `findOrCreateDefault(organizationId)` (the fallback: `INSERT ... ON DUPLICATE KEY UPDATE id = id`, then select by `(organization_id, slug)`).
- **SMTP connection creation** sets `integration_id` to the organization's `default` integration (fallback included) and still writes `organization_id`.
- **API token creation** inserts the token and its link to the `default` integration in **one transaction** (today the insert is not in a transaction); the repository writes the link only for an integration of the token's own organization.

### Migration files

One statement per file (an `ALTER TABLE` with several clauses is one statement, as in `0010`). Numbers continue after `0012`:

1. `0013_create_integrations.sql`: the table, index on `organization_id`, unique `(organization_id, slug)`, FK `ON DELETE RESTRICT`.
2. `0014_create_api_token_integrations.sql`: composite PK `(api_token_id, integration_id)`, index on `integration_id`, both FKs `ON DELETE RESTRICT`.
3. `0015_add_smtp_connections_integration_id.sql`: nullable `integration_id`, its index and FK.
4. `0016_add_smtp_connections_active_integration_unique.sql`: generated stored `active_integration_id` = `IF(active, integration_id, NULL)` and its unique index.
5. `0017_backfill_default_integrations.sql`: one `default` / `Default` enabled integration per organization that has none.
6. `0018_backfill_smtp_connections_integration_id.sql`: `UPDATE ... JOIN integrations ON organization_id AND slug = 'default'` for rows with `integration_id IS NULL`; also sets `updated_at = updated_at` so the move does not bump the connection's visible update time.
7. `0019_backfill_api_token_integrations.sql`: link every token (revoked included) to its organization's `default` integration where the link does not exist.

### Edge cases

- **Rows written by the previous release between migrate and swap** (new organizations, connections with `integration_id` NULL, tokens with no link): harmless in S1, since nothing reads them yet; new organizations are covered by the fallback, the remaining rows by S2's backfill re-run.
- **Connection with `integration_id` NULL:** `active_integration_id` is NULL, so the new unique index does not apply; the organization-level index still does.
- **Moving an active connection:** each organization has at most one active connection and exactly one `default` integration, so the backfill cannot violate the new unique index.
- **Organization with no connection or no token:** still gets its `default` integration.
- **Revoked tokens:** linked like the others.
- **Stored passwords:** not touched; the associated data (organization id, connection id) is unchanged.

### Backward compatibility

Only additions: new tables, a nullable column and a generated column. The previous release's `INSERT` into `smtp_connections` (no `integration_id`) and into `api_tokens` (no link) still succeed; its `SELECT`s list explicit columns; its activation still relies on `active_organization_id`, which is intact. No admin or `/v1` payload change.

### Performance and security

- Tables are small (per-organization configuration rows); the backfill is three set-based statements. Adding a stored generated column rebuilds `smtp_connections`: a short table copy during which the previous release's writes to it wait, acceptable at this volume.
- No new endpoint or input. The same-organization rule holds by construction: the backfill joins on `organization_id`; the fallback and the token link use the authenticated caller's organization id.
- `active_integration_id` is never written by the application.

## Benefits

- Lays the data foundation for the rest of epic #311 without any visible change and without breaking the previous release during the deploy window.
- Every organization, connection and token ends up in a well-defined `default` integration, so S3's token-scoped resolution gives the same result as today's per-organization lookup.
