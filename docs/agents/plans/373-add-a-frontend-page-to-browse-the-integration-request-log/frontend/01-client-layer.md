# Client layer: RequestLogsClient

Add the HTTP client for the new endpoint, modeled directly on `IntegrationsClient.js` /
`ApiTokensClient.js`: a plain exported object with one method, calling `ApiClient.postJson`
and dropping undefined keys via `pickDefined`.

```js
import ApiClient from './ApiClient.js';
import pickDefined from './pickDefined.js';

const SEARCH_PATH = '/integration-request-logs/search.json';

const RequestLogsClient = {
  async search({ integrationId, page, perPage } = {}) {
    return ApiClient.postJson(SEARCH_PATH, pickDefined({ integrationId, page, perPage }));
  },
};

export default RequestLogsClient;
```

Returning the parsed response as-is keeps the shape `{ requestLogs, pagination }` from
[request-logs.md](../../api/endpoints/pidgey-admin/request-logs.md); `ApiClient.postJson`
already resolves to `undefined` on an expired session, matching every other client.

Add the matching fixtures and spec, mirroring `IntegrationsClientSpec.js` and
`frontend/specs/support/fixtures/integrations/`:

- `frontend/specs/support/fixtures/requestLogs/list.json` — hand-copy the example response from
  [request-logs.md](../../api/endpoints/pidgey-admin/request-logs.md#post-integration-request-logssearchjson),
  plus a second row with `integrationId`/`integrationSlug` both `null` (deleted integration), so
  later specs (Step 03) can reuse one fixture for that case too.
- `frontend/specs/support/fixtures/requestLogs/emptyList.json` — `{ requestLogs: [], pagination:
  { page: 1, perPage: 20, totalCount: 0, totalPages: 0 } }`.
- `frontend/specs/assets/js/client/RequestLogsClientSpec.js` — `spyOn(ApiClient, 'postJson')`,
  assert the exact path and the `pickDefined`-ed body for: no args, `integrationId` only,
  `page`/`perPage` only, and all three; assert the resolved value matches
  `loadFixture('requestLogs/list')`; one "resolves to `undefined` when the session expired"
  block, same as `IntegrationsClientSpec.js`.

## Files to Change

- `frontend/assets/js/client/RequestLogsClient.js` — new client, `search()` method as above.
- `frontend/specs/assets/js/client/RequestLogsClientSpec.js` — new spec.
- `frontend/specs/support/fixtures/requestLogs/list.json` — new fixture (one normal row, one
  deleted-integration row).
- `frontend/specs/support/fixtures/requestLogs/emptyList.json` — new fixture.
