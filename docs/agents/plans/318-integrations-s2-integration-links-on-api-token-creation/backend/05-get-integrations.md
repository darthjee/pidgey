# Read-only `GET /integrations.json`

- Route: `$router->get('/integrations.json', IntegrationsHandler::class, [Gate::class]);` in `config/routes/organization.php`. **GET only**: create and the other integration routes are S4.
- `IntegrationsHandler`: lists the gate's organization's integrations and answers `200 {"integrations": [...]}`.
- `IntegrationRepository::listByOrganization(int $organizationId)`: integrations ordered by `id`, each with `activeSmtpConnectionId`. Use a `LEFT JOIN smtp_connections c ON c.active_integration_id = i.id`; the generated column has a unique index, so there is at most one row.
- `IntegrationPayload` (in `Pidgey\Http`): `id`, `slug`, `name`, `enabled`, `activeSmtpConnectionId`, `createdAt`, `updatedAt` (via `Timestamp::format`). Never `organizationId`.
  - Decide whether `activeSmtpConnectionId` lives on the `Integration` model (nullable) or in a list-row shape. Prefer a separate read shape, so `Integration` stays a pure row model.
- Register the handler in `Container`/`HandlerFactory` the same way as the others.
- `HandlerFactoryRoutesTest` and `RoutesSecurityTest` must cover the new route: gated, and a cross-site check is not needed for `GET`.

Tests (`IntegrationsHandlerTest`):
- an empty list answers `[]`;
- id order;
- another organization's integrations are not listed;
- `activeSmtpConnectionId` is `null` without an active connection and set with one;
- a disabled integration is listed;
- an unauthenticated caller gets `401`.

## Files to Change
- `source/config/routes/organization.php` — the route
- `source/lib/Http/Handler/IntegrationsHandler.php` — new
- `source/lib/Http/IntegrationPayload.php` — new
- `source/lib/Repository/IntegrationRepository.php` — `listByOrganization`
- `source/lib/Container.php` (and the handler factory, if separate) — wiring
- `source/tests/integration/Http/Handler/IntegrationsHandlerTest.php` — new
- `source/tests/integration/Http/HandlerFactoryRoutesTest.php`, `source/tests/integration/Http/RoutesSecurityTest.php` — the new route
