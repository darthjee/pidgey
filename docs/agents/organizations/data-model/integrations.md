# Integrations Table

An integration is a named sender of an organization: it groups SMTP connections and is what an
API token is linked to. Conventions are in [conventions.md](conventions.md).

No endpoint exposes integrations, and sending does not read them yet: it still resolves the
organization's active connection. The rest of the feature is specified in
[specs/integrations.md](../../specs/integrations.md).

## `integrations`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | BIGINT | no | auto | PK |
| `organization_id` | BIGINT | no | | FK → `organizations.id`; indexed |
| `slug` | VARCHAR(64) | no | | Stable public name, unique in the organization |
| `name` | VARCHAR(255) | no | | Display name |
| `enabled` | BOOLEAN | no | `true` | Integration-level on/off; nothing reads it yet |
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
- **Temporary fallback:** creating an SMTP connection or an API token looks it up and creates it
  if missing, inside the create's transaction (a failed create rolls it back too). It covers
  organizations registered by the previous release between `bin/migrate` and the release swap.
  The unique `(organization_id, slug)` keeps concurrent creations down to one row, and an
  existing row is never changed. The fallback is removed in slice S2
  ([rollout.md](../../specs/integrations/rollout.md#s2--token-links-on-creation)).

An organization registered in that window has no integration until its first SMTP connection or
API token is created.

## Migrations

- `0013_create_integrations.sql` creates the table.
- `0017_backfill_default_integrations.sql` inserts the `default` integration for every
  organization that has none (idempotent).

## Pending decisions

None.
