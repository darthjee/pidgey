# Schema, backfill and compatibility tests

**Schema tests.** Add `integrations` and `api_token_integrations` to `SchemaTestCase::TABLES` and provider rows to `SchemaColumnsTest` / `SchemaKeysTest`: the new tables' columns, types, nullability, defaults, collation, primary/unique/foreign keys; `smtp_connections.integration_id` (nullable BIGINT, FK, index) and `active_integration_id` (generated stored, unique). Check `DatabaseCleaner` truncates the new tables (it lists tables from `information_schema`; make sure the FK order or `FOREIGN_KEY_CHECKS` handling covers them).

**Backfill tests** (new, e.g. `source/tests/integration/Schema/IntegrationsBackfillTest.php`). The test database is already migrated, so seed rows the previous-release way — organizations with no `default` integration, connections with `integration_id` NULL, tokens with no link — then read `0017`–`0019` from `source/migrations/` and execute their SQL in order (the migration loader can be reused to read them). Cases:

- several organizations: with and without connections, with an active and inactive connections, with revoked tokens;
- after one run: one `default` / `Default` enabled integration each; every connection in it with `active` and `updated_at` unchanged; every token (revoked included) linked to it;
- after a second run, with new rows seeded in between: the new rows are picked up, nothing is duplicated;
- a password stored before the backfill still decrypts after it.

**Index tests.** `active_integration_id` rejects a second active connection in one integration.

**Previous-release compatibility.** Using the SQL the previous release runs (the current repository statements before this change, inlined in the test): insert a connection without `integration_id`, insert a token without a link, activate and deactivate per organization, list connections and tokens — all succeed on the migrated schema.

## Files to Change

- `source/tests/support/SchemaTestCase.php` — new tables
- `source/tests/integration/Schema/SchemaColumnsTest.php` — new columns
- `source/tests/integration/Schema/SchemaKeysTest.php` — new keys and indexes
- `source/tests/support/DatabaseCleaner.php` — only if the new tables need handling
- `source/tests/integration/Schema/IntegrationsBackfillTest.php` — new
- `source/tests/integration/Schema/PreviousReleaseCompatibilityTest.php` — new
