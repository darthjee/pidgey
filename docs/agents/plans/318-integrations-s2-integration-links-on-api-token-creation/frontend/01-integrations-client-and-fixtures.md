# Integrations client and fixtures

- New `IntegrationsClient` with a single `list()` method for `GET /integrations.json`, returning the `integrations` array. Model it on `SmtpConnectionsClient.list()` and `ApiTokensClient.list()`: same `ApiClient` usage and error handling.
- `ApiTokensClient.create({ name, scopes, integrationIds })` sends `integrationIds`.
- Fixtures under `frontend/specs/support/fixtures/`, copied byte for byte from `specs/integrations/admin-api.md`:
  - `integrations/list.json` (the `GET /integrations.json` example);
  - `apiTokens/list.json` (the `GET /api-tokens.json` example, with `integrations`);
  - `apiTokens/created.json` (the `POST` `201` example);
  - `apiTokens/validationFailed.json`, if the spec has an example for `integrationIds`. Otherwise build it from the decided shared message, following the `smtpConnections/validationFailed.json` shape.

Specs: `IntegrationsClientSpec` (path, method, unwrapping, errors); `ApiTokensClientSpec` (the body includes `integrationIds`).

## Files to Change
- `frontend/assets/js/client/IntegrationsClient.js` — new
- `frontend/assets/js/client/ApiTokensClient.js` — `integrationIds` in `create`
- `frontend/specs/assets/js/client/IntegrationsClientSpec.js` — new
- `frontend/specs/assets/js/client/ApiTokensClientSpec.js` — updated
- `frontend/specs/support/fixtures/integrations/*.json`, `frontend/specs/support/fixtures/apiTokens/*.json` — new
