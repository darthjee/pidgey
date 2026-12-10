# `integrations` on the token item

Each token item lists its linked integrations as `{id, slug, name}`, ordered by integration id, for both list and create.

- Add `ApiTokenRepository::integrationsByToken(int $organizationId, array $tokenIds): array<int, list<array{id:int, slug:string, name:string}>>`. It runs one query for the whole list (no N+1): `api_token_integrations` joined with `integrations`, filtered by `integrations.organization_id`, ordered by `api_token_id, integration_id`.
- Carry the links to `ApiTokenPayload`, either as a new constructor argument (`list<array{...}> $integrations`) or as a small `TokenIntegration` value object. Keep `ApiToken` a pure row model.
- `ApiTokens::list` returns the tokens together with their links, through a small result shape or by building the payloads in the handler. Choose whichever keeps the handler thin.
- On create, return the just-linked integrations: read them back in the same transaction, or reuse the rows locked in step 03.
- `ApiTokenHandler` (singular, the delete route) answers `204` and has no item, so it is unchanged.

Tests:
- the list shows the links of active and revoked tokens, in id order;
- the create response carries `integrations`;
- one query for the list (optional; skip if impractical).

The response bodies must match the examples in `specs/integrations/admin-api.md` byte for byte, apart from ids and timestamps where the tests seed differently.

## Files to Change
- `source/lib/Repository/ApiTokenRepository.php` — `integrationsByToken`
- `source/lib/Http/ApiTokenPayload.php` — `integrations` field
- `source/lib/Auth/ApiTokens.php`, `source/lib/Auth/CreatedApiToken.php` — carry the links
- `source/lib/Http/Handler/ApiTokensHandler.php` — build items with links
- `source/tests/integration/Http/Handler/ApiTokensHandlerTest.php`, `source/tests/integration/Repository/ApiTokenRepositoryTest.php` — new cases
