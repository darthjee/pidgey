# Create the migration and its table doc

Add `source/migrations/0031_create_integration_request_logs.sql`, one `CREATE TABLE` statement, following `docs/agents/persistence/schema-migrations.md#rules` (explicit `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci`, named indexes/constraints). Per the table design already decided in the issue:

```sql
CREATE TABLE integration_request_logs (
    id BIGINT NOT NULL AUTO_INCREMENT,
    organization_id BIGINT NOT NULL,
    integration_id BIGINT NULL,
    api_token_id BIGINT NOT NULL,
    recipient VARCHAR(255) NOT NULL,
    status ENUM('sent', 'failed') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_integration_request_logs_organization_id_created_at (organization_id, created_at),
    KEY ix_integration_request_logs_organization_id_integration_id_created_at
        (organization_id, integration_id, created_at),
    KEY ix_integration_request_logs_integration_id (integration_id),
    KEY ix_integration_request_logs_api_token_id (api_token_id),
    CONSTRAINT fk_integration_request_logs_organization_id FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_integration_request_logs_integration_id FOREIGN KEY (integration_id)
        REFERENCES integrations (id) ON DELETE SET NULL,
    CONSTRAINT fk_integration_request_logs_api_token_id FOREIGN KEY (api_token_id)
        REFERENCES api_tokens (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
```

`integration_id`'s `ON DELETE SET NULL` is deliberate (see the issue) — do not change it to `RESTRICT` even though every other FK here uses `RESTRICT`.

Then write the table doc **before/alongside** the migration (the project updates the table doc in the same change as a schema change):

- New file `docs/agents/organizations/data-model/integration-request-logs.md`, modeled on `docs/agents/organizations/data-model/idempotency-keys.md`'s shape (intro paragraph, a `##` with the column table, a "Keys" list, "What is never stored", "## Migrations", "## Pending decisions: None"). Cover:
  - the column table above (type/null/default/notes, noting `integration_id`'s `ON DELETE SET NULL` explicitly in its Notes cell);
  - a "What is never stored" section: no subject, no body — only `recipient` (an address), never message content;
  - "## Migrations": `0031_create_integration_request_logs.sql` creates the table.
- Add a row for it to the index table in `docs/agents/organizations/data-model.md` (alongside `idempotency-keys.md`'s row).
- Add one line to `docs/agents/persistence/schema-migrations.md`'s trailing note (where `0011`/`0012` are mentioned) pointing at `0031_create_integration_request_logs.sql` and the new table doc.

## Files to Change

- `source/migrations/0031_create_integration_request_logs.sql` — new migration.
- `docs/agents/organizations/data-model/integration-request-logs.md` — new table doc.
- `docs/agents/organizations/data-model.md` — add the index row.
- `docs/agents/persistence/schema-migrations.md` — mention `0031` in the trailing note.
