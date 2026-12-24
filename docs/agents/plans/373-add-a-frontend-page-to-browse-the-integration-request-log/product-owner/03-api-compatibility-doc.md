# api-compatibility.md: the new endpoint/client row

Update [api-compatibility.md](../../frontend/api-compatibility.md).

- In the "## Pidgey admin" table (after the `ApiTokensClient.revoke` row), add:

  ```markdown
  | `POST /integration-request-logs/search.json` | `RequestLogsClient.search` | [request-logs.md](../api/endpoints/pidgey-admin/request-logs.md#post-integration-request-logssearchjson) | `201` | ✅ (`integrationId`, `page`, `perPage` sent only when defined; `requestLogs` and `pagination` read; no admin check) |
  ```

- Update the narrative paragraph that name-drops each client/screen pair to mention
  `RequestLogsClient` and the Request log screen, in the same style as the existing
  sentence(s) for `IntegrationsClient`/`ApiTokensClient`.

## Files to Change

- `docs/agents/frontend/api-compatibility.md` — new table row, narrative paragraph update.
