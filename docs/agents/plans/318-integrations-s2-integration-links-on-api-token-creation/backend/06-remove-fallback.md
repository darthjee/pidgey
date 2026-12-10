# Remove S1's get-or-create fallback

After the re-run migrations every organization has its `default` integration, and registration keeps creating it, so the fallback goes away.

- `SmtpConnectionsHandler` create (the flat route, which lives until S4): use `IntegrationRepository::findDefault($organizationId)`. When it returns `null`, throw a `LogicException` naming the organization; this answers `500`, the "should never happen" path. Add a public `requireDefault()` that wraps `findDefault` with that throw, reusing the existing `readBackDefault` logic.
- `ApiTokens` no longer uses the default at all (step 03).
- Delete `IntegrationRepository::findOrCreateDefault`, and drop the `ON DUPLICATE KEY UPDATE` variant if nothing else uses it.
- Keep `Registration`'s `createDefault` unchanged.

Tests:
- `SmtpConnectionsHandlerTest::testCreatesAMissingDefaultIntegrationOnce` becomes a test that a missing default answers `500` and leaves no row. The existing `testCreatesTheConnectionInTheDefaultIntegration` stays.
- Remove the `testFindOrCreateDefault*` tests from `IntegrationRepositoryTest`, and add `requireDefault` tests (found / throws).

## Files to Change
- `source/lib/Http/Handler/SmtpConnectionsHandler.php` — `requireDefault`
- `source/lib/Repository/IntegrationRepository.php` — delete `findOrCreateDefault`, add `requireDefault`
- `source/tests/integration/Http/Handler/SmtpConnectionsHandlerTest.php` — the missing-default case
- `source/tests/integration/Repository/IntegrationRepositoryTest.php` — tests swapped
