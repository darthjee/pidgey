# Backfill re-run migrations

Add three new migrations that re-run the S1 backfill once, to catch rows the S1 code wrote during its migrate-to-swap window (see the [rollout](../../../specs/integrations/rollout.md#s2--token-links-on-creation)).

- `0020_rerun_backfill_default_integrations.sql`: same SQL as `0017`.
- `0021_rerun_backfill_smtp_connections_integration_id.sql`: same SQL as `0018`, including the `updated_at = updated_at` trick.
- `0022_rerun_backfill_api_token_integrations.sql`: **tightened**. It links to `default` only the tokens that have **no link at all**:

  ```sql
  INSERT INTO api_token_integrations (api_token_id, integration_id)
  SELECT t.id, i.id
  FROM api_tokens t
  JOIN integrations i ON i.organization_id = t.organization_id AND i.slug = 'default'
  WHERE NOT EXISTS (SELECT 1 FROM api_token_integrations l WHERE l.api_token_id = t.id);
  ```

  This way the re-run can never widen a token whose integrations were picked by hand.

Tests: extend `IntegrationsBackfillTest`, or add `IntegrationsBackfillRerunTest` next to it, to execute `0020`–`0022` on top of the migrated test database. Cover:
- an organization, connection and token inserted after the first run are picked up;
- a second run duplicates nothing;
- a token already linked to a non-default integration is **not** linked to `default`.

Follow the existing test's way of executing migration files.

## Files to Change
- `source/migrations/0020_rerun_backfill_default_integrations.sql` — new
- `source/migrations/0021_rerun_backfill_smtp_connections_integration_id.sql` — new
- `source/migrations/0022_rerun_backfill_api_token_integrations.sql` — new, with the tightened condition
- `source/tests/integration/Schema/IntegrationsBackfillTest.php` (or a new sibling) — re-run tests
