# Integrations Table

An integration is a named sender of an organization: it groups SMTP connections and is what an
API token is linked to. Conventions are in [conventions.md](conventions.md).

Integrations are only exposed for reading
([`GET /integrations.json`](../../api/endpoints/pidgey-admin/integrations.md) and the
[API token item](../../api/endpoints/pidgey-admin/api-tokens.md#api-token-item)). Sending reads
them to [resolve the connection](../../api/endpoints/sending.md#connection-resolution) of an API
token. The rest of the
feature is specified in [specs/integrations.md](../../specs/integrations.md).

## `integrations`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | BIGINT | no | auto | PK |
| `organization_id` | BIGINT | no | | FK → `organizations.id`; indexed |
| `slug` | VARCHAR(64) | no | | Stable public name, unique in the organization |
| `name` | VARCHAR(255) | no | | Display name |
| `enabled` | BOOLEAN | no | `true` | Integration-level on/off; a disabled integration is never used to send. Nothing changes it yet |
| `created_at` | DATETIME | no | now | |
| `updated_at` | DATETIME | no | now, on update | |

Indexes: `organization_id` (`ix_integrations_organization_id`); unique
`(organization_id, slug)` (`uq_integrations_organization_id_slug`).

## The `default` integration

Every organization has one integration with slug `default`, name `Default`, enabled. It is the
only integration that exists: nothing creates, renames, disables or deletes another one.

- **At registration:** it is inserted in the transaction that creates the organization and its
  first user, so a rolled back registration leaves none.
- **Backfill:** a data migration created it for every existing organization, including those
  with no SMTP connection.

It is created **only** at registration and by the backfill migrations: creating an SMTP
connection reads it and never creates it, and creating an API token names its integrations
explicitly.

## Migrations

- `0013_create_integrations.sql` creates the table.
- `0017_backfill_default_integrations.sql` inserts the `default` integration for every
  organization that has none (idempotent).
- `0020_rerun_backfill_default_integrations.sql` runs the same insert again, for organizations
  written by the previous release after `0017` ran.

## Pending decisions

None.
