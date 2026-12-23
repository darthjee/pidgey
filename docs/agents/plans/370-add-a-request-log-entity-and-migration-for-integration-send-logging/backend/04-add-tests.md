# Add schema and repository tests

Extend the generic, data-driven schema test suite (`source/tests/integration/Schema/`, see `docs/agents/persistence/testing.md#schema-test`) — do not create a new per-table schema test file, this project asserts the whole schema through shared data providers:

- `source/tests/support/SchemaTestCase.php` — add `'integration_request_logs'` to the `TABLES` constant (keep it alphabetically sorted).
- `source/tests/integration/Schema/SchemaColumnsTest.php` — add the `integration_request_logs` column expectations (types/nullability/defaults), matching the table doc exactly: `id` (`ID` const), `organization_id`, `integration_id` (nullable), `api_token_id`, `recipient`, `status` (enum values `sent`/`failed`), `created_at` (`CREATED_AT` const or equivalent — note there is **no** `updated_at` row, unlike most other tables).
- `source/tests/integration/Schema/SchemaKeysTest.php` — add `integration_request_logs` to both `indexesProvider()` (the three non-FK-only indexes: `ix_integration_request_logs_organization_id_created_at`, `ix_integration_request_logs_organization_id_integration_id_created_at`, plus the two single-column FK-support indexes) and `foreignKeysProvider()`. For the foreign keys: `fk_integration_request_logs_organization_id` and `fk_integration_request_logs_api_token_id` use `self::ORGANIZATION_FK`-style RESTRICT entries (copy the shape, not the constant — `api_token_id` references `api_tokens`, not `organizations`); `fk_integration_request_logs_integration_id` **must** assert `'delete_rule' => 'SET NULL'` explicitly (it cannot reuse `self::INTEGRATION_FK`, which is `RESTRICT`) — this is the one assertion in this step most likely to be wrong if copied carelessly, so double-check it against the live migration.

Add `source/tests/integration/Repository/IntegrationRequestLogRepositoryTest.php`, inside the transaction-rollback isolation (`Pidgey\Tests\Support\RepositoryTestCase`), covering `create()`:

- a full round trip (every field set, including `integrationId`) reads back correctly through `fromRow()`;
- `integrationId: null` (no selector) is stored and read back as `null`;
- both `IntegrationRequestLogStatus` cases (`Sent`, `Failed`) round-trip;
- `created_at` is populated from the database default (not passed in).

Use `Pidgey\Tests\Support\Fixtures` for the organization/integration/API token rows the test needs (add a `integrationRequestLog()`-style fixture helper only if one is genuinely needed by a later sub-issue's tests too — for this issue's own test, building the row directly through the repository under test is enough, per `docs/agents/persistence/testing.md#fixtures`: fixtures insert with plain SQL precisely so a broken `create()` can't hide behind its own fixture).

## Files to Change

- `source/tests/support/SchemaTestCase.php` — add the table name.
- `source/tests/integration/Schema/SchemaColumnsTest.php` — add column expectations.
- `source/tests/integration/Schema/SchemaKeysTest.php` — add index and foreign-key expectations (note the `SET NULL` delete rule).
- `source/tests/integration/Repository/IntegrationRequestLogRepositoryTest.php` — new repository test.
