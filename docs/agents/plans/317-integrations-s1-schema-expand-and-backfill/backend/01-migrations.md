# Migrations: schema expand and backfill

Add seven migration files under `source/migrations/`, one statement each, following the conventions of the existing files (`utf8mb4` / `utf8mb4_0900_ai_ci`, InnoDB, named keys `ix_…`, `uq_…`, `fk_…`, `ON DELETE RESTRICT`).

1. `0013_create_integrations.sql`: `id` BIGINT auto PK, `organization_id` BIGINT NOT NULL (FK → `organizations.id`, index `ix_integrations_organization_id`), `slug` VARCHAR(64) NOT NULL, `name` VARCHAR(255) NOT NULL, `enabled` BOOLEAN NOT NULL DEFAULT TRUE, `created_at` / `updated_at` as in the other tables; unique `uq_integrations_organization_id_slug (organization_id, slug)`.
2. `0014_create_api_token_integrations.sql`: `api_token_id` BIGINT NOT NULL (FK → `api_tokens.id`), `integration_id` BIGINT NOT NULL (FK → `integrations.id`, index `ix_api_token_integrations_integration_id`), `PRIMARY KEY (api_token_id, integration_id)`.
3. `0015_add_smtp_connections_integration_id.sql`: one `ALTER TABLE smtp_connections` adding `integration_id BIGINT NULL`, `ix_smtp_connections_integration_id` and `fk_smtp_connections_integration_id` → `integrations.id`.
4. `0016_add_smtp_connections_active_integration_unique.sql`: one `ALTER TABLE` adding `active_integration_id BIGINT GENERATED ALWAYS AS (IF(active, integration_id, NULL)) STORED` and `uq_smtp_connections_active_integration_id`.
5. `0017_backfill_default_integrations.sql`: `INSERT INTO integrations (organization_id, slug, name, enabled) SELECT o.id, 'default', 'Default', TRUE FROM organizations o WHERE NOT EXISTS (SELECT 1 FROM integrations i WHERE i.organization_id = o.id AND i.slug = 'default')`.
6. `0018_backfill_smtp_connections_integration_id.sql`: `UPDATE smtp_connections c JOIN integrations i ON i.organization_id = c.organization_id AND i.slug = 'default' SET c.integration_id = i.id, c.updated_at = c.updated_at WHERE c.integration_id IS NULL` (the `updated_at = updated_at` assignment keeps the visible update time; check that MySQL does not bump it — assigning the column explicitly suppresses `ON UPDATE CURRENT_TIMESTAMP`).
7. `0019_backfill_api_token_integrations.sql`: `INSERT INTO api_token_integrations (api_token_id, integration_id) SELECT t.id, i.id FROM api_tokens t JOIN integrations i ON i.organization_id = t.organization_id AND i.slug = 'default' WHERE NOT EXISTS (SELECT 1 FROM api_token_integrations l WHERE l.api_token_id = t.id AND l.integration_id = i.id)` — revoked tokens included.

Run `composer db:migrate` and `composer db:status` locally against a database that already holds the `0001`–`0012` schema with rows, to check the files apply in order.

## Files to Change

- `source/migrations/0013_create_integrations.sql` — new
- `source/migrations/0014_create_api_token_integrations.sql` — new
- `source/migrations/0015_add_smtp_connections_integration_id.sql` — new
- `source/migrations/0016_add_smtp_connections_active_integration_unique.sql` — new
- `source/migrations/0017_backfill_default_integrations.sql` — new
- `source/migrations/0018_backfill_smtp_connections_integration_id.sql` — new
- `source/migrations/0019_backfill_api_token_integrations.sql` — new
