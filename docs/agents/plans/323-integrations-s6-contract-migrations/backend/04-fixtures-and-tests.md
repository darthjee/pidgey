# Remove the legacy column from fixtures and other tests

- `Fixtures::smtpConnection`: remove the legacy mode (`integrationId: null` → `organization_id` set, no integration) and stop writing `organization_id`. Narrow `$integrationId` to `int|false` (or `?int` meaning "default"), and update the docblock.
- `SmtpConnectionRepositorySendableTest::testNeverReturnsAConnectionHeldByNoIntegration`: delete it, since the schema now rules that state out.
- `SmtpConnectionRepositoryTest`: remove the assertions that read `smtp_connections.organization_id` (around line 149: assert only `integration_id`), and the `columnOrganizationId` helper together with its callers.
- `SmtpConnectionsHandlerTest`: remove the `assertNull($row['organization_id'])` lines (around 126 and 179).
- Grep `source/tests` for `smtp_connections` together with `organization_id`, and for `active_organization_id`, and fix anything left. `i.organization_id` (through the join) is fine.
- Update the `SmtpConnectionRepository` class docblock: replace "The `organization_id` column of `smtp_connections` is neither read nor written" with the fact that the table has no organization column. This is a comment-only change.

## Files to Change

- `source/tests/support/Fixtures.php`
- `source/tests/integration/Repository/SmtpConnectionRepositorySendableTest.php`
- `source/tests/integration/Repository/SmtpConnectionRepositoryTest.php`
- `source/tests/integration/Http/Handler/SmtpConnectionsHandlerTest.php`
- `source/lib/Repository/SmtpConnectionRepository.php` (docblock only)
