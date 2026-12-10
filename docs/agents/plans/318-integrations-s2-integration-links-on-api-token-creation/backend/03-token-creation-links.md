# Token creation links the requested integrations

`ApiTokens::create(int $organizationId, string $name, array $scopes, array $integrationIds)` replaces the default lookup. Inside the existing transaction it does the following:

1. Lock and read the requested integrations of the organization:
   `IntegrationRepository::lockIdsInOrganization(int $organizationId, array $ids): list<int>`. It runs `SELECT id FROM integrations WHERE organization_id = ? AND id IN (…) FOR SHARE`, with the ids bound as parameters (one placeholder per id) and never interpolated.
2. If the count found differs from `count($integrationIds)` (already de-duplicated), or the list is empty, throw `ValidationFailedException([ApiTokenRules::INTEGRATION_IDS_INVALID])`. Throwing inside the transaction rolls it back, so no token is created.
3. Create the token, then call `linkIntegration` once per id, in ascending id order.

- `ApiTokensHandler::create` passes `$fields['integrationIds']` through.
- The operator log line is unchanged: `api-token-create`, with the token id only.
- Make sure `Transaction::run` rethrows the `ValidationFailedException` unchanged, so the handler answers `400` and not `500`. Check how `Transaction` treats exceptions; if it wraps them, map the exception back explicitly.

Tests:
- `ApiTokensTest`, `ApiTokensHandlerTest`:
  - links stored for `[3, 7]`;
  - `[7, 3, 7]` is stored once each;
  - an unknown id, another organization's id, `0` and a negative id each answer `400` with exactly the shared message and leave no token row (count before and after);
  - a disabled integration, and one with no active connection, are accepted;
  - the gate still answers `401` before validation.
- Rewrite `ApiTokensConcurrencyTest` for the new world. The get-or-create race no longer exists, so test instead that a token creation and a concurrent `FOR UPDATE` lock on the integration serialize; if that is not meaningful before S4 adds deletion, delete the test. Delete `tests/fixtures/scripts/default-integration-holder.php` if nothing uses it any more.

## Files to Change
- `source/lib/Auth/ApiTokens.php` — new signature, lock-check-link flow, docblock
- `source/lib/Repository/IntegrationRepository.php` — `lockIdsInOrganization`
- `source/lib/Http/Handler/ApiTokensHandler.php` — pass `integrationIds`
- `source/tests/integration/Auth/ApiTokensTest.php`, `source/tests/integration/Http/Handler/ApiTokensHandlerTest.php` — new cases; existing creates send `integrationIds`
- `source/tests/integration/Auth/ApiTokensConcurrencyTest.php`, `source/tests/fixtures/scripts/default-integration-holder.php` — rewrite or delete
- `source/tests/integration/Repository/IntegrationRepositoryTest.php` — `lockIdsInOrganization` scoped to the organization
