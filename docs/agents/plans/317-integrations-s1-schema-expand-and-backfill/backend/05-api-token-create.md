# API tokens linked to the default integration

Add `ApiTokenRepository::linkIntegration(int $organizationId, int $apiTokenId, int $integrationId): void`, inserting into `api_token_integrations` **only when the token and the integration belong to `$organizationId`** (e.g. `INSERT … SELECT t.id, i.id FROM api_tokens t JOIN integrations i ON i.organization_id = t.organization_id WHERE t.id = :token AND i.id = :integration AND t.organization_id = :org`), and throwing a `LogicException` when no row was inserted.

`ApiTokens` gets `Transaction` and `IntegrationRepository` injected; `create` runs in one transaction: `findOrCreateDefault($organizationId)`, insert the token, link it. Update `Container::apiTokens()`.

The token payload and the list endpoint do not change (links are exposed in S2).

Tests: a created token has exactly one link, to its organization's `default` integration; the fallback creates the integration once for an organization that has none; `linkIntegration` with an integration of another organization inserts nothing and throws; a failure while linking rolls back the token insert.

## Files to Change

- `source/lib/Repository/ApiTokenRepository.php` — `linkIntegration`
- `source/lib/Auth/ApiTokens.php` — transaction, default integration, link
- `source/lib/Container.php` — wiring
- `source/tests/integration/Repository/ApiTokenRepositoryTest.php` — link tests
- `source/tests/integration/Auth/` or `source/tests/unit/Auth/` (ApiTokens tests) — create tests and constructor update
