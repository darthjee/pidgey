# Integration Request Logs Table

Every send attempted through `POST /v1/messages` is recorded once its outcome is known, so an
organization can later see which integrations and tokens sent to which recipients, and whether
the send succeeded. Conventions are in [conventions.md](conventions.md).

## `integration_request_logs`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | BIGINT | no | auto | PK |
| `organization_id` | BIGINT | no | | FK → `organizations.id`, `ON DELETE RESTRICT` |
| `integration_id` | BIGINT | yes | null | FK → `integrations.id`, `ON DELETE SET NULL` (deliberately not `RESTRICT`, so deleting an integration never breaks once it has sent) |
| `api_token_id` | BIGINT | no | | FK → `api_tokens.id`, `ON DELETE RESTRICT` |
| `recipient` | VARCHAR(255) | no | | The `to` address of the attempt |
| `status` | ENUM('sent', 'failed') | no | | Outcome of the send |
| `created_at` | DATETIME | no | now | No companion `updated_at`: a row is written once and never updated |

Keys:

- index (`organization_id`, `created_at`) (`ix_integration_request_logs_organization_id_created_at`);
- index (`organization_id`, `integration_id`, `created_at`)
  (`ix_integration_request_logs_organization_id_integration_id` — the name omits `created_at`
  to stay within MySQL's 64-character identifier limit; the index itself covers all three
  columns);
- index (`integration_id`) (`ix_integration_request_logs_integration_id`);
- index (`api_token_id`) (`ix_integration_request_logs_api_token_id`);
- foreign keys `fk_integration_request_logs_organization_id`,
  `fk_integration_request_logs_integration_id`, `fk_integration_request_logs_api_token_id`.

## What is never stored

- No subject, no body — only `recipient` (an address), never message content.

## Migrations

- `0031_create_integration_request_logs.sql` creates the table (one `CREATE TABLE`, see
  [persistence/schema-migrations.md](../../persistence/schema-migrations.md#rules)).

## Pending decisions

None.
