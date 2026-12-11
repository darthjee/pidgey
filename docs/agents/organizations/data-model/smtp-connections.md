# SMTP Connections Table

Field meanings and security rules are defined in
[email/smtp-connections.md](../../email/smtp-connections.md). Conventions are in
[conventions.md](conventions.md).

## `smtp_connections`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | BIGINT | no | auto | PK |
| `integration_id` | BIGINT | no | | FK → `integrations.id`; indexed, not unique; the integration holding the connection (see [Integration](#integration)); never changes; exposed as `integrationId` |
| `name` | VARCHAR(255) | no | | Label shown in the UI |
| `host` | VARCHAR(255) | no | | SMTP server hostname |
| `port` | INT | no | | SMTP port |
| `encryption` | ENUM(`none`,`tls`,`ssl`) | no | | Transport encryption |
| `username` | VARCHAR(255) | yes | null | SMTP auth username |
| `password` | VARBINARY(2048) | yes | null | Encrypted at rest, see [email/password-encryption.md](../../email/password-encryption.md); never returned by the API |
| `from_address` | VARCHAR(255) | no | | Envelope sender and `From:` header |
| `active` | BOOLEAN | no | `false` | At most one active connection per integration |
| `active_integration_id` | BIGINT | yes | generated | Generated **stored** column `IF(active, integration_id, NULL)`; never written by the application, never exposed by the API |
| `created_at` | DATETIME | no | now | |
| `updated_at` | DATETIME | no | now, on update | |

Indexes: `integration_id` (`ix_smtp_connections_integration_id`); unique
`active_integration_id` (`uq_smtp_connections_active_integration_id`).

## Integration

- A connection belongs to the organization of its integration: every organization-scoped query
  on this table joins [`integrations`](integrations.md) and filters on its `organization_id`,
  and the same organization id is the one in the password's
  [associated data](../../email/password-encryption.md#associated-data).
- A connection is created inside the integration named in the request path and never moves:
  an update never writes `integration_id`.
- `integration_id` is `NOT NULL`: the schema allows no connection without an integration, and
  the table has no organization column of its own.
- Deleting an integration deletes its connections in the same transaction.

## At most one active connection

The unique index on `active_integration_id` enforces **at most one active connection per
integration** in the database: an active row carries its `integration_id` there, an inactive
row `NULL`, and a unique index allows any number of `NULL`s. An organization can therefore
have one active connection in each of its integrations.

- The index is **defense in depth**. The [activate endpoint](../../api/endpoints/pidgey-admin/smtp-connections.md#post-smtp-connectionsidactivatejson)
  locks the integration row and deactivates every other connection of the integration
  **before** activating the target, so the index is never hit in normal operation; a violation
  is a bug and answers `500 INTERNAL_ERROR`.
- Deactivate, create (always inactive) and update (never writes `active`) cannot violate it.
- [Sending](../../api/endpoints/sending.md#connection-resolution) relies on it.

## Migrations

- `0008_create_smtp_connections.sql` creates the table (with `password VARBINARY(1024)`).
- `0009_widen_smtp_connections_password.sql` runs
  `ALTER TABLE smtp_connections MODIFY password VARBINARY(2048) NULL`, so the largest
  encrypted password (1069 bytes, see
  [email/password-encryption.md](../../email/password-encryption.md#byte-layout)) fits with
  margin for future format changes. Merged migrations are never edited (see
  [persistence/schema-migrations.md](../../persistence/schema-migrations.md)). No SMTP rows
  exist in production yet, so the `ALTER` is immediate.
- `0010_add_smtp_connections_active_unique.sql` adds the generated stored column
  `active_organization_id BIGINT GENERATED ALWAYS AS (IF(active, organization_id, NULL)) STORED`
  and the unique index `uq_smtp_connections_active_organization_id` on it. No SMTP rows exist
  in production, so there is no backfill or duplicate-active concern.
- `0015_add_smtp_connections_integration_id.sql` adds the nullable `integration_id`, its index
  and foreign key.
- `0016_add_smtp_connections_active_integration_unique.sql` adds the generated stored column
  `active_integration_id` and its unique index.
- `0018_backfill_smtp_connections_integration_id.sql` moves every connection without an
  integration into its organization's `default` one, keeping `active` and `updated_at`
  (idempotent). Stored passwords are not touched.
- `0021_rerun_backfill_smtp_connections_integration_id.sql` runs the same update again, for
  rows written by the previous release after `0018` ran.
- `0023_make_smtp_connections_organization_id_nullable.sql` makes `organization_id` nullable, so
  the application can stop writing it while the previous release still does.
- `0024_drop_smtp_connections_active_organization_unique.sql` drops
  `uq_smtp_connections_active_organization_id`, since several connections of one organization
  can now be active.
- `0026_rerun_backfill_smtp_connections_integration_id.sql` runs the `0021` update a last time,
  after `0025` created any
  [`default` integration](integrations.md#migrations) it needs.
- `0028_make_smtp_connections_integration_id_not_null.sql` makes `integration_id` `NOT NULL`. A
  row still without an integration makes it fail
  ([recovery](../../deployment/operations.md#a-connection-without-an-integration-blocks-0028)).
- `0029_drop_smtp_connections_active_organization_id.sql` drops the generated column
  `active_organization_id`, before the column it depends on.
- `0030_drop_smtp_connections_organization_id.sql` drops `organization_id`, with its foreign key
  and index.

## Pending decisions

None.
