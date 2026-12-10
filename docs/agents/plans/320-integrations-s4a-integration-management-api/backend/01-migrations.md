# Migrations: nullable `organization_id`, drop the organization index

S4 is the first code that needs several active connections per organization, and it stops writing `organization_id`. Add two forward-only, single-statement migrations. Both must be compatible with the live S3 code: S3 still writes `organization_id` on every insert and keeps one active connection per organization by itself.

1. `0023_make_smtp_connections_organization_id_nullable.sql`: `ALTER TABLE smtp_connections MODIFY organization_id BIGINT NULL` (keep the exact type and the foreign key as they are today; check `0008`). Verify that MySQL accepts it while `active_organization_id` (`GENERATED ALWAYS AS (IF(active, organization_id, NULL)) STORED`) depends on the column. If it does not, split into: drop the unique index, drop the generated column, modify, re-add the generated column. Each is its own file, and the index is not re-added.
2. `0024_drop_smtp_connections_active_organization_unique.sql`: `ALTER TABLE smtp_connections DROP INDEX uq_smtp_connections_active_organization_id`.

Keep `organization_id` and `active_organization_id` themselves: S6 drops them.

## Files to Change
- `source/migrations/0023_make_smtp_connections_organization_id_nullable.sql`: new.
- `source/migrations/0024_drop_smtp_connections_active_organization_unique.sql`: new.
- `source/tests/fixtures/migrations/` and the schema tests (`SchemaColumnsTest`, `SchemaKeysTest`), if they pin the column nullability or the index list.
