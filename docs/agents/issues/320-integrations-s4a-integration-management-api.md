# Issue: Integrations S4a: integration management API

## Description

Part of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md).

### Scope

- Integration create, read, rename, delete, enable and disable (`slug` immutable; delete answers `409 INTEGRATION_IN_USE` while a non-revoked token is linked).
- SMTP connection list and create nested under `/integrations/:integrationId/`; the organization-wide `GET`/`POST /smtp-connections.json` are removed.
- Activation and deactivation scoped to the integration, under its row lock.
- Code stops reading **and writing** `smtp_connections.organization_id`, and stops reading `active_organization_id` (see [Decisions](#decisions)).
- Migrations: make `smtp_connections.organization_id` nullable, and drop the organization-level unique index (one statement per file).
- Operator log lines for integration writes.

See [admin-api.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/admin-api.md) and [data-model.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/data-model.md).

### Out of scope

- The integration screens: S4b (#321), shipped in the **same release**.
- The `/v1` request selector (S5) and the contract migrations (S6).

### Order

After S3. **No release between this issue and S4b**: the current screens use the removed routes. Agents: backend.

## Problem

S3 made sending token-scoped, but an organization still has exactly one implicit `default` integration and the admin API still manages SMTP connections per organization (organization-wide routes, activation under the organization lock, the organization-level single-active index). Until integrations can be managed and connections activated per integration, the epic's model cannot be used, and S6 cannot drop the organization columns while code still reads them.

## Expected Behavior

### Decisions

All five open decisions of the spec are settled here; the change set removes the matching **Pending decision** notes from [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md) and [admin-api.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/admin-api.md).

#### 1. `organization_id` while it is still `NOT NULL`: make it nullable, stop writing it

An S4 migration makes `smtp_connections.organization_id` nullable, and S4 code neither writes nor reads it: every organization-scoped connection query joins `integrations` (`i.organization_id`).

- **Compatible with the live S3 code** during the migrate-to-swap window: S3 still writes the column on every insert.
- **Unblocks S6** in the next release: no live code writes the column when S6 drops it. Keeping the writes would cost one extra release (stop writing, then drop).
- `active_organization_id` (generated from `organization_id`) is `NULL` for rows created by S4. That is harmless because its unique index is dropped in the same slice. Run the nullable migration before the index drop.
- Two places that read `organization_id` today must switch to the integration's organization:
  - the password associated data `pidgey:smtp-connection:v1:<organization_id>:<connection_id>`, which must use the integration's organization id (as [data-model.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/data-model.md) already states);
  - the key-rotation listing (`SmtpConnectionRepository` "ids only" query), which must join `integrations`.
- Plan-time check: confirm MySQL accepts `MODIFY` on a base column that a stored generated column references. If it does not, the migration has to rebuild the generated column, still compatible with S3.

#### 2. Rollback from S4 to S3: sending is preserved, managing new rows is degraded

Migrations stay forward-only; there is no down migration. A rollback to S3 must preserve:

- **Sending for every token, unchanged.** S3 resolution is token-scoped and joins `integrations`, so it already handles several integrations and several active connections per organization.
- **All data.** Integrations, token links and connections created by S4 stay in the database. Redeploying S4 restores full management with no repair step.

Accepted, documented limits while S3 is serving again:

- Connections created by S4 have `organization_id = NULL`, so the S3 admin screens do not show them and S3 cannot edit, activate or delete them. Legacy connections, all in `default`, stay manageable.
- S3 per-organization activation deactivates only legacy rows, all in `default`. If an S4-created connection is active in `default`, activating a legacy one hits `uq_smtp_connections_active_integration_id` and answers `500`. Nothing is corrupted.
- **Do not rotate the password key while rolled back.** S3's rotation reads `organization_id` and cannot rebuild the associated data of rows created by S4.

These limits go into rollout.md's Rollback section in place of the pending decision.

#### 3. `"slug": null` on `PATCH`: counts as "not given"

This follows the shared admin rule (absent or `null` = not given): the answer is `200` and nothing changes. Only a non-null `slug` answers `400 VALIDATION_FAILED`. The bundled frontend never sends `slug` on `PATCH`, so the exception would protect nothing.

#### 4. Repeated enable/disable: the log line is written on every call

Every successful `enable` and `disable` writes its line (`integration-enable` / `integration-disable`), repeats included. The closest siblings, `smtp-connection-activate` and `smtp-connection-deactivate`, are idempotent state toggles that already log every call. Detecting "nothing changed" would also need an extra read, or would rely on PDO's `rowCount()`, which on MySQL counts changed rows, not matched ones. The operator log records the operator's action, not the state change.

#### 5. `slug` validation messages

These follow `FieldRules` (lower-case field name first, `details` joined by `"; "`):

| Rule | Message |
| --- | --- |
| Missing / empty | `slug should not be empty` (existing rule) |
| Not a string | `slug must be a string` (existing rule) |
| Over 64 characters | `slug must be shorter than or equal to 64 characters` (existing rule) |
| Format (`a`–`z`, `0`–`9`, `-` only) | `slug must contain only lowercase letters, digits and hyphens` |
| Already used in the organization | `slug is already used in this organization` |
| Present and non-null on `PATCH` | `slug cannot be changed` |

The new messages go into the spec's rule table and the as-built `integrations.md`.

### Edge cases and concurrency

The spec's edge-case list stands. Notes for the implementation:

- **Concurrent creations with one slug:** the existing `uq_integrations_organization_id_slug` index decides the race. The loser's duplicate-key error (MySQL 1062 on that index) maps to the same `400` message, never a `500`.
- **Activation / deactivation:** lock the **integration** row `FOR UPDATE` and deactivate siblings `WHERE integration_id = ?`. `uq_smtp_connections_active_integration_id` (since S1) is the defense in depth that replaces the dropped organization index.
- **Delete racing a token creation:** serialized by `FOR UPDATE` (delete) and `FOR SHARE` (token creation), as specified.

## Solution

### Testing strategy

- Every point of the spec's *Testable rules* list ([admin-api.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/admin-api.md#testable-rules)), plus the decisions above: `"slug": null` on `PATCH` is `200` with no change; a repeated enable/disable logs again; each new slug message.
- Rollout tests in the spirit of rollout.md:
  - after S4's migrations, the S3 queries still work: insert with `organization_id`, list and activate per organization;
  - a connection inserted without `organization_id` is valid;
  - two active connections in two integrations of one organization are accepted once the index is dropped.
- Password round trip on a connection created by S4: the associated data uses the integration's organization id, and the key-rotation listing includes the row.
- Removed routes: `GET` and `POST /smtp-connections.json` answer `404`.

### Performance & security

- **Isolation:** every integration and connection lookup is scoped by the session's organization through `integrations.organization_id`. A foreign `:integrationId` or `:id` answers `404`, which the isolation tests cover.
- **Operator log lines:** ids and changed field names only, as today.
- **No new performance concern:** lists stay unpaginated and ordered by `id`. Indexes `uq_integrations_organization_id_slug` and the `integration_id` index from S1 back the new lookups.

### Done when

- The behaviour above is built and tested.
- The affected docs under `docs/agents/` are updated in the same change set, naming the new rule instead of the retired one (see the spec's fold-in map).

## Benefits

- Organizations can run several integrations, each with its own active sender, managed from the admin API.
- The schema contract (S6) is unblocked for the very next release.
- A rollback to S3 keeps every token sending and loses no data.
