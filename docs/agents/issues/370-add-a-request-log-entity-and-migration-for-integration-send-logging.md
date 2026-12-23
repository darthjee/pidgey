# Issue: Add a request-log entity and migration for integration send logging

## Description

Part of the epic #369 ("Log integration requests for web-based visibility into delivery issues"). Adds the persistence layer — migration, entity and repository — for logging `POST /v1/messages` send attempts made through a valid API token, without storing any message content.

## Problem

Today the only record of an integration's send attempts is a single `smtp-send-attempt` monolog line (`docs/agents/email/send-flow.md#attempt-log`), which is not queryable through the web interface. `send-flow.md` also carries a long-standing, explicit **Pending decision** on whether send attempts should be persisted at all ("whether send attempts are persisted (a `messages` log table)"). Operators have no way to browse, per organization, which integration sent to which recipient and with what outcome — which is exactly what #369 sets out to fix.

## Expected Behavior

Once this lands, a new `integration_request_logs` table exists, able to hold one immutable row per send attempt: organization, integration (or `NULL`), API token, recipient, status (`sent`/`failed`) and timestamp. No message content (subject/body) is ever stored. The table is ready for the write-path hook (#371) to populate and the listing endpoint (#372) to query — this issue delivers only the persistence layer, not any behavior change to `POST /v1/messages` itself.

## Solution

### Scope

- New migration creating the table, following the existing schema-migration conventions (`docs/agents/persistence/schema-migrations.md`).
- New `Pidgey\Model\` entity (readonly, `fromRow()`), per `docs/agents/persistence/entities.md`.
- New `Pidgey\Repository\` class delivering **`create()` only** (per `docs/agents/persistence/repositories.md#scope-of-the-first-implementation`: other methods are added by the issues that need them). Sending is synchronous end-to-end in one request (`docs/agents/email/send-flow.md`), so the final status is already known when the row is written — there is no interim state and therefore **no status-update method** anywhere in this epic.
- Repository/schema tests per `docs/agents/persistence/testing.md`.
- Out of scope: the write-path hook that creates entries (#371), the admin listing endpoint and frontend page (#372, #373), retention/purging (explicitly deferred in the parent epic #369).

The original split draft asked this issue to also deliver an "update status" method and a paginated/filterable finder. Per the project's repository convention, those belong to the issues that actually need them:

- The paginated, organization-scoped, integration-filterable finder moves to **#372** (the admin listing endpoint).
- No status-update method is needed at all, anywhere (see above) — dropped entirely, not moved.

### Table design

- **Table:** `integration_request_logs`. **Entity:** `IntegrationRequestLog`. **Repository:** `IntegrationRequestLogRepository`. **Migration file:** `0031_create_integration_request_logs.sql` (next free number after `0030`).
- **Columns:**
  - `id BIGINT NOT NULL AUTO_INCREMENT` — primary key.
  - `organization_id BIGINT NOT NULL` — FK → `organizations(id)`, `ON DELETE RESTRICT` (standard; organizations are never deleted). Kept as its own column (not derived through `integration_id`) because `integration_id` is nullable.
  - `integration_id BIGINT NULL` — FK → `integrations(id)`, **`ON DELETE SET NULL`**: null means either "no selector was used" or "the integration was later deleted"; either way the rest of the row (organization, token, recipient, status, time) stays meaningful. `ON DELETE RESTRICT` (the project's general FK default) was rejected here because it would silently block deleting any integration that ever sent a message — today, deleting an integration only checks that no non-revoked API token is linked to it (`409 INTEGRATION_IN_USE`), not send history, so `RESTRICT` would be a behavior change to an existing feature.
  - `api_token_id BIGINT NOT NULL` — FK → `api_tokens(id)`, `ON DELETE RESTRICT` (tokens are only ever revoked, never deleted, so this never blocks anything).
  - `recipient VARCHAR(255) NOT NULL` — the `to` address only. Named `recipient`, not `to`, matching the field name already used by the existing `smtp-send-attempt` monolog line (`docs/agents/email/send-flow.md#attempt-log`) and sidestepping `to` as a column name. Length matches `MessageRules::MAX_CHARACTERS` (255).
  - `status ENUM('sent', 'failed') NOT NULL` → PHP enum `IntegrationRequestLogStatus` (`Sent`, `Failed`), per `docs/agents/persistence/entities.md#enums`.
  - `created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` — the only timestamp; **no `updated_at`**, since a row is written once and never changed.
- **Indexes:**
  - `ix_integration_request_logs_organization_id_created_at (organization_id, created_at)` — the unfiltered listing (org-scoped, newest first).
  - `ix_integration_request_logs_organization_id_integration_id_created_at (organization_id, integration_id, created_at)` — the integration-filtered listing.
  - `ix_integration_request_logs_integration_id (integration_id)` and `ix_integration_request_logs_api_token_id (api_token_id)` — required for their foreign keys (MySQL needs the FK column to lead some index; neither composite index above has them leading).
- No extra organization-consistency check is added in the repository: by the time this row is written, the token's organization, the resolved integration's organization and the request all already agree (enforced upstream, before this table is ever touched) — repositories hold no business rules (`docs/agents/persistence/repositories.md`).

### Cross-reference

This table is what finally resolves the long-standing **Pending decision** in `docs/agents/email/send-flow.md` ("whether send attempts are persisted (a `messages` log table)"). Resolving that doc line is left to **#371** (the write-path sub-issue), which is the one that actually starts writing to this table.

### Alternative solutions considered

- **Extend `idempotency_keys` instead of a new table** — rejected: that table only exists for requests carrying an `Idempotency-Key` header, expires rows, and is keyed for replay, not for browsing; repurposing it would conflate two unrelated lifecycles.
- **Derive the admin view from the existing `smtp-send-attempt` log line instead of a DB table** — rejected: that's exactly the epic's starting complaint (operators can't browse application logs through the web UI); a DB table is the point.
- **`ON DELETE CASCADE` on `integration_id`** — rejected: would silently delete log history when an integration is deleted, contradicting the epic's "keep entries indefinitely" retention decision.

### Edge cases

- **Integration deleted after logging**: covered by `ON DELETE SET NULL` above — the row survives with `integration_id = NULL`.
- **No selector used**: `integration_id` is `NULL` from the start, same representation as "integration later deleted" (the row still carries the organization, token, recipient and status either way).
- **API token revoked after logging**: unaffected — `api_tokens` rows are never deleted, only `revoked_at` is set, so the FK never breaks.
- **Organization never deleted in v1**: `organization_id`'s `RESTRICT` FK is never exercised in practice.

### Backward compatibility

Purely additive: a new table, no existing table or query is touched. No other sub-issue needs to merge first.

### Testing strategy

Per `docs/agents/persistence/testing.md`: schema tests for the migration (columns, defaults, indexes, FKs — including that `integration_id` survives as `NULL` after its integration is deleted), and repository tests for `create()` (entity round-trip through `fromRow()`, including the nullable `integration_id` and both `status` values), inside the existing transaction-rollback isolation.

### Performance & security

- Indexes are chosen up front to match the two query shapes the epic already specified (org-scoped list, optionally filtered by integration, newest first) — no later `ALTER TABLE` is expected for the listing endpoint (#372).
- `recipient` is personal data even though it is "just an address" — storing it is an explicit, scoped-down decision of the epic (no subject, no body); nothing here widens that.
- Every future query this table supports must filter by `organization_id` (`docs/agents/organizations/scope.md`), same as every other organization-scoped table.

## Benefits

- Unblocks #371 (write-path logging) and #372 (admin listing endpoint), both of which depend on this table existing first.
- Resolves the long-standing Pending decision in `docs/agents/email/send-flow.md` about whether send attempts are persisted.
- Lays down the indexes the listing endpoint needs up front, so #372 needs no further schema change.
