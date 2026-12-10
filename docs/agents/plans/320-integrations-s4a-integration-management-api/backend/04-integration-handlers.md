# Integration routes and handlers

Add the routes to `source/config/routes/organization.php`, all behind `Gate`:

| Route | Handler |
| --- | --- |
| `GET`, `POST /integrations.json` | `IntegrationsHandler` (add `POST`) |
| `GET`, `PATCH`, `DELETE /integrations/:id.json` | new `IntegrationHandler` |
| `POST /integrations/:id/enable.json`, `disable.json` | new `IntegrationEnableHandler` / `IntegrationDisableHandler`, sharing an abstract `IntegrationStateHandler` |

Behaviour (spec: admin-api.md):

- **`POST`**: validate, then `create`. A duplicate slug gives `400 VALIDATION_FAILED` with the slug message. Answer `201 { "integration": <item> }` with `enabled: true` and `activeSmtpConnectionId: null`. Log `integration-create`.
- **`GET :id`**: `PathId::parse` with `NOT_FOUND = 'Integration not found'`. Answer `200 { "integration": <item> }`. Unknown or foreign gives `404`.
- **`PATCH`**: only `name` is written. A body that changes nothing answers `200` with no log line. Otherwise log `integration-update` with `fields: ['name']`.
- **`DELETE`**: in one transaction, in this order:
  1. lock the integration `FOR UPDATE` (unknown gives `404`);
  2. `hasActiveTokenLinked` gives `409 INTEGRATION_IN_USE` — `The integration is linked to active API tokens` (a new `ConflictException` code);
  3. delete the revoked tokens' links;
  4. `deleteByIntegration` on the connections;
  5. delete the integration.

  Answer `204` and log `integration-delete`. Token creation locks the integration `FOR SHARE` (`lockIdsInOrganization`), so the two serialize.
- **`enable` / `disable`**: find the integration in the organization (`404` otherwise), call `setEnabled` (no organization lock), read back the overview, answer `200 { "integration": <item> }`. **Always** log the action, repeats included.
- Register the new `INTEGRATION_IN_USE` code wherever the error-code registry lives in code (if anywhere), besides the docs.

## Files to Change
- `source/config/routes/organization.php`: new routes; remove the organization-wide connection routes (step 05).
- `source/lib/Http/Handler/IntegrationsHandler.php`: `POST`.
- `source/lib/Http/Handler/IntegrationHandler.php`: new (`GET`, `PATCH`, `DELETE`).
- `source/lib/Http/Handler/IntegrationStateHandler.php`, `IntegrationEnableHandler.php`, `IntegrationDisableHandler.php`: new.
- `source/lib/Http/HandlerFactory.php` / `source/lib/Container.php`: wiring, if handlers are registered explicitly.
