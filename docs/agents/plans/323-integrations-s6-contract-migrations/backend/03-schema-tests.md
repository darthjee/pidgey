# Update the schema and previous-release tests

- `SchemaColumnsTest`: in `smtp_connections`, remove `organization_id` and `active_organization_id`, and change `integration_id` to `self::BIGINT` (non-nullable). Remove the `'per organization'` row from `activeColumnsProvider`, leaving only `'per integration'`. Simplify to a single test if the provider no longer pays off.
- `SchemaKeysTest`: remove `ix_smtp_connections_organization_id` from the `smtp_connections` indexes, and `fk_smtp_connections_organization_id` from its foreign keys (keep the `integration_id` ones).
- `PreviousReleaseCompatibilityTest`: the previous release is now the S4/S5 code. Replace the inlined S3 statements with the S4 ones, taken from `SmtpConnectionRepository`: insert with `integration_id` only, activate per integration (deactivate siblings in the same integration), and list through `JOIN integrations … WHERE i.organization_id = …`. Keep the case of two integrations of one organization, each with an active connection. Drop `testAConnectionIsValidWithoutAnOrganizationId`, since the column no longer exists. Update the class docblock.

## Files to Change

- `source/tests/integration/Schema/SchemaColumnsTest.php`
- `source/tests/integration/Schema/SchemaKeysTest.php`
- `source/tests/integration/Schema/PreviousReleaseCompatibilityTest.php`
