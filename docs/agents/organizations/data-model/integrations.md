# Integrations Table

An integration is a named sender of an organization: it groups SMTP connections and is what an
API token is linked to. Conventions are in [conventions.md](conventions.md).

Integrations are managed through the
[integration endpoints](../../api/endpoints/pidgey-admin/integrations.md) (create, read, rename,
delete, enable, disable) and shown on the
[API token item](../../api/endpoints/pidgey-admin/api-tokens.md#api-token-item). Sending reads
them to [resolve the connection](../../api/endpoints/sending.md#connection-resolution) of an API
token. The rest of the feature is specified in
[specs/integrations.md](../../specs/integrations.md).

## `integrations`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | BIGINT | no | auto | PK |
| `organization_id` | BIGINT | no | | FK → `organizations.id`; indexed |
| `slug` | VARCHAR(64) | no | | Stable public name, unique in the organization (disabled ones included); `a`–`z`, `0`–`9`, `-`; never changes |
| `name` | VARCHAR(255) | no | | Display name |
| `enabled` | BOOLEAN | no | `true` | Integration-level on/off; a disabled integration is never used to send. Changed only by the enable and disable routes |
| `created_at` | DATETIME | no | now | |
| `updated_at` | DATETIME | no | now, on update | |

Indexes: `organization_id` (`ix_integrations_organization_id`); unique
`(organization_id, slug)` (`uq_integrations_organization_id_slug`).

## The `default` integration

Every organization starts with one integration with slug `default`, name `Default`, enabled.
It is an ordinary integration afterwards: it can be renamed, disabled and deleted like any
other (deletion rules in
[the endpoint](../../api/endpoints/pidgey-admin/integrations.md#delete-integrationsidjson)), so
an organization may have none.

- **At registration:** it is inserted in the transaction that creates the organization and its
  first user, so a rolled back registration leaves none.
- **Backfill:** a data migration created it for every existing organization, including those
  with no SMTP connection.

It is created automatically **only** at registration and by the backfill migrations: an SMTP
connection is created in the integration named in the request, and creating an API token names
its integrations explicitly.

## Deletion

Foreign keys are `ON DELETE RESTRICT`, so a delete removes, explicitly and in one transaction,
the links of revoked tokens, then the integration's SMTP connections, then the integration. It
is refused while a non-revoked token is linked. A slug is free again once its integration is
deleted; no token gains the new integration.

## Migrations

- `0013_create_integrations.sql` creates the table.
- `0017_backfill_default_integrations.sql` inserts the `default` integration for every
  organization that has none (idempotent).
- `0020_rerun_backfill_default_integrations.sql` runs the same insert again, for organizations
  written by the previous release after `0017` ran.
- `0025_rerun_backfill_default_integrations.sql` inserts it a last time, **only** for an
  organization that has none and holds a row needing it: an SMTP connection with no integration,
  or a non-revoked API token with no link. A `default` deleted on purpose is not brought back.

## Pending decisions

None.
