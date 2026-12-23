# Add the handler and register the route

Add `IntegrationRequestLogsHandler`, a single-action `POST`-only `RequestHandler` (no
`GET`/`PATCH` branch needed, unlike `IntegrationsHandler`): validate the body (step 02's
rules), call the repository's `search()` (step 01), and answer `201` with
`{ "requestLogs": [...], "pagination": {...} }` (exact shape in the issue). No admin check, no
operator log line (it's a read) — just `$request->require(AuthenticatedUser::class)` for the
organization id, same as every other `pidgey-admin` handler.

Register the route in `source/config/routes/organization.php`, next to the other
organization-scoped resources:
`$router->post('/integration-request-logs/search.json', IntegrationRequestLogsHandler::class, [Gate::class]);`
— `Gate::class` only (no admin check), matching every other line in that file. `OriginCheck`
is already global (`config/routes.php`), so nothing else changes there.

## Files to Change

- `source/lib/Http/Handler/IntegrationRequestLogsHandler.php` (new) — follows
  `RequestHandler`'s `build()`/`process()` shape (`IntegrationsHandler` is the closest
  existing example, minus its `GET`/`POST` dispatch).
- `source/config/routes/organization.php` — add the one `$router->post(...)` line.
