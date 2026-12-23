# Schema Migrations

File format, runner rules and validation are in
[architecture/database.md](../architecture/database.md#migrations); column definitions in
[organizations/data-model.md](../organizations/data-model.md).

## Rules

These rules govern table-creating files. Later changes to existing tables are one statement per
file too (an `ALTER TABLE` with several clauses is one statement), and data migrations are
set-based and idempotent.

- **One table per file**: each file is a single `CREATE TABLE` statement, with its primary
  key, foreign keys, indexes and unique constraints declared inside it
  ([data-model/conventions.md](../organizations/data-model/conventions.md#keys)).
- File name: `NNNN_create_<table>.sql`.
- A table is created after every table it references, so foreign keys resolve.
- Every `CREATE TABLE` states `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci`
  explicitly, so the schema does not depend on server defaults.
- Columns, types, nullability, defaults and indexes match the table doc exactly. When they
  must differ, the table doc is updated first, in the same change.
- Index and constraint names are explicit, so later migrations can refer to them:
  - unique: `uq_<table>_<column>[_<column>]`;
  - plain index: `ix_<table>_<column>[_<column>]`;
  - foreign key: `fk_<table>_<column>`.
- No `IF NOT EXISTS`: the runner's version tracking makes the file run once, and a
  pre-existing table should fail loudly.
- Migrations run in a strict SQL session (`STRICT_TRANS_TABLES` added on top of the server's
  `sql_mode`, see [connection.md](connection.md#strict-sql-mode)), whatever the server is
  configured with.
- Once merged, a migration file is never edited (the runner's checksum check rejects it); a
  change is a new file.

## Initial files

| File | Table | References |
| --- | --- | --- |
| `0001_create_organizations.sql` | `organizations` | — |
| `0002_create_users.sql` | `users` | `organizations` |
| `0003_create_refresh_tokens.sql` | `refresh_tokens` | `users` |
| `0004_create_password_reset_tokens.sql` | `password_reset_tokens` | `users` |
| `0005_create_authorization_requests.sql` | `authorization_requests` | `users` (twice) |
| `0006_create_account_edit_lockouts.sql` | `account_edit_lockouts` | `users` |
| `0007_create_api_tokens.sql` | `api_tokens` | `organizations` |
| `0008_create_smtp_connections.sql` | `smtp_connections` | `organizations` |

The numbers are assigned in this order. If the tables are implemented in a different order,
the numbers follow the merge order instead (only ordering matters to the runner), as long as
every referenced table comes first.

## Integrations files

Expand and backfill, compatible with the previous release's queries (only additions).

| File | Change |
| --- | --- |
| `0013_create_integrations.sql` | Creates `integrations`. |
| `0014_create_api_token_integrations.sql` | Creates `api_token_integrations`. |
| `0015_add_smtp_connections_integration_id.sql` | Adds `smtp_connections.integration_id`. |
| `0016_add_smtp_connections_active_integration_unique.sql` | Adds `active_integration_id` and its unique index. |
| `0017_backfill_default_integrations.sql` | Data: a `default` integration per organization. |
| `0018_backfill_smtp_connections_integration_id.sql` | Data: connections into it. |
| `0019_backfill_api_token_integrations.sql` | Data: tokens linked to it. |
| `0020_rerun_backfill_default_integrations.sql` | Data: `0017` again. |
| `0021_rerun_backfill_smtp_connections_integration_id.sql` | Data: `0018` again. |
| `0022_rerun_backfill_api_token_integrations.sql` | Data: `0019` again, only for tokens with no link at all. |

`0020`–`0022` catch the rows the previous release wrote after `0017`–`0019` ran and before it
was swapped out. They are new files because a merged migration never runs twice.

Integration management, compatible with the previous release's queries (which still write
`organization_id`):

| File | Change |
| --- | --- |
| `0023_make_smtp_connections_organization_id_nullable.sql` | `smtp_connections.organization_id` becomes nullable. |
| `0024_drop_smtp_connections_active_organization_unique.sql` | Drops the one-active-connection-per-organization unique index. |

Contract, shipped in a release after the one with integration management, so the previous
release's queries neither read nor write the dropped columns:

| File | Change |
| --- | --- |
| `0025_rerun_backfill_default_integrations.sql` | Data: a `default` integration for the organizations that have none and hold a row needing it. |
| `0026_rerun_backfill_smtp_connections_integration_id.sql` | Data: `0021` again. |
| `0027_rerun_backfill_api_token_integrations.sql` | Data: `0022` again, only for non-revoked tokens. |
| `0028_make_smtp_connections_integration_id_not_null.sql` | `smtp_connections.integration_id` becomes `NOT NULL`. |
| `0029_drop_smtp_connections_active_organization_id.sql` | Drops the generated column `active_organization_id`. |
| `0030_drop_smtp_connections_organization_id.sql` | Drops `smtp_connections.organization_id`, its foreign key and index. |

`0025`–`0027` catch the rows a release older than integrations wrote after the earlier
backfills ran. `0025` is narrower than `0020` because a `default` integration can be deleted:
inserting it for every organization without one would bring it back. It therefore looks for the
rows that would otherwise stay orphaned: a connection with no integration, or a non-revoked
token with no link.

Table definitions are in [organizations/data-model.md](../organizations/data-model.md).

## Example

Illustrative only.

```sql
-- 0002_create_users.sql
CREATE TABLE users (
    id BIGINT NOT NULL AUTO_INCREMENT,
    organization_id BIGINT NOT NULL,
    username VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password_digest VARCHAR(255) NOT NULL,
    is_admin BOOLEAN NOT NULL DEFAULT FALSE,
    status ENUM('pending', 'approved', 'denied') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY ix_users_organization_id (organization_id),
    CONSTRAINT fk_users_organization_id FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
```

## Pending decisions

None. The database-level "at most one active SMTP connection" constraint is a later
migration (`0010`, re-scoped to the integration by `0016` and `0024`, see
[organizations/data-model/smtp-connections.md](../organizations/data-model/smtp-connections.md#migrations)),
not a change to `0008`; `smtp_test_limits` is created by `0011` (see
[organizations/data-model/smtp-test-limits.md](../organizations/data-model/smtp-test-limits.md));
`idempotency_keys` is created by `0012_create_idempotency_keys.sql` (see
[organizations/data-model/idempotency-keys.md](../organizations/data-model/idempotency-keys.md));
`integration_request_logs` is created by `0031_create_integration_request_logs.sql` (see
[organizations/data-model/integration-request-logs.md](../organizations/data-model/integration-request-logs.md)).
