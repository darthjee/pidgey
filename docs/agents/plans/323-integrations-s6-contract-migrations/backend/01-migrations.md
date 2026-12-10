# Add the migrations

Add six files under `source/migrations/`, one statement each, in this order. Never edit merged migrations.

1. `0025_rerun_backfill_default_integrations.sql`: create `default` only where an orphan row needs it:

   ```sql
   INSERT INTO integrations (organization_id, slug, name, enabled)
   SELECT o.id, 'default', 'Default', TRUE
   FROM organizations o
   WHERE NOT EXISTS (
       SELECT 1 FROM integrations i WHERE i.organization_id = o.id AND i.slug = 'default'
   )
   AND (
       EXISTS (
           SELECT 1 FROM smtp_connections c
           WHERE c.organization_id = o.id AND c.integration_id IS NULL
       )
       OR EXISTS (
           SELECT 1 FROM api_tokens t
           WHERE t.organization_id = o.id AND t.revoked_at IS NULL
           AND NOT EXISTS (SELECT 1 FROM api_token_integrations l WHERE l.api_token_id = t.id)
       )
   );
   ```

2. `0026_rerun_backfill_smtp_connections_integration_id.sql`: the same statement as `0021` (keep the `updated_at = updated_at` comment and assignment).
3. `0027_rerun_backfill_api_token_integrations.sql`: as `0022`, plus `AND t.revoked_at IS NULL` in the `WHERE`.
4. `0028_make_smtp_connections_integration_id_not_null.sql`: `ALTER TABLE smtp_connections MODIFY integration_id BIGINT NOT NULL;`. The foreign key `fk_smtp_connections_integration_id` and index stay.
5. `0029_drop_smtp_connections_active_organization_id.sql`: `ALTER TABLE smtp_connections DROP COLUMN active_organization_id;`. It must go before `organization_id`, because the generated column depends on it.
6. `0030_drop_smtp_connections_organization_id.sql`:

   ```sql
   ALTER TABLE smtp_connections
       DROP FOREIGN KEY fk_smtp_connections_organization_id,
       DROP INDEX ix_smtp_connections_organization_id,
       DROP COLUMN organization_id;
   ```

Run `composer db:prepare` on a fresh database and on a database already at `0024` to check that both migrate cleanly.

## Files to Change

- `source/migrations/0025_rerun_backfill_default_integrations.sql` (new)
- `source/migrations/0026_rerun_backfill_smtp_connections_integration_id.sql` (new)
- `source/migrations/0027_rerun_backfill_api_token_integrations.sql` (new)
- `source/migrations/0028_make_smtp_connections_integration_id_not_null.sql` (new)
- `source/migrations/0029_drop_smtp_connections_active_organization_id.sql` (new)
- `source/migrations/0030_drop_smtp_connections_organization_id.sql` (new)
