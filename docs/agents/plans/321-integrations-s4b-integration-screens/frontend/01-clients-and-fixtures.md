# Clients and fixtures

Extend `IntegrationsClient` beyond `list()` with `get`, `create`, `update` (name only), `remove`, `enable` and `disable`, as in the shared contract. Item methods return the parsed body (`{ integration }`), and a `401` that ended the session resolves to `undefined`, like the other clients.

Change `SmtpConnectionsClient.list` and `create` to take an `integrationId` first and call the nested routes. Drop the organization-wide `COLLECTION_PATH`, and reword the JSDoc from "the organization's" to "the integration's" (activate means "the integration's only active connection").

Fixtures go under `frontend/specs/support/fixtures/integrations/`, copied byte for byte from `docs/agents/api/endpoints/pidgey-admin/integrations.md`:
- `item.json`;
- an empty list;
- a disabled item;
- `inUse.json` (`409 INTEGRATION_IN_USE`);
- `validationFailed.json` (slug errors);
- `notFound.json`.

The existing `smtpConnections/*.json` fixtures gain `integrationId`, matching the folded `smtp-connections.md` examples.

Specs: the path, verb and body of each client method, `update` never sending `slug`, and the `undefined` result on an expired session.

## Files to Change
- `frontend/assets/js/client/IntegrationsClient.js` — add the item, create, update, delete, enable and disable methods.
- `frontend/assets/js/client/SmtpConnectionsClient.js` — nested `list(integrationId)` and `create(integrationId, attributes)`.
- `frontend/specs/assets/js/client/IntegrationsClientSpec.js` — new or extended specs.
- `frontend/specs/assets/js/client/SmtpConnectionsClientSpec.js` — nested paths.
- `frontend/specs/support/fixtures/integrations/*.json`, `frontend/specs/support/fixtures/smtpConnections/*.json` — new and updated fixtures.
