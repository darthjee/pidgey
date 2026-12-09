# SMTP connections created in the default integration

`SmtpConnectionRepository::create` gains an `int $integrationId` parameter and writes `integration_id` alongside `organization_id` (still written until S6). `SmtpConnection` does not expose `integration_id` yet (no admin API change in S1); keep its `COLUMNS` / `fromRow` unchanged unless a test needs it — if it is added to the model, it must stay out of the API payload.

In `SmtpConnectionsHandler::create`, inside the existing transaction and before the insert, resolve `$this->integrations->findOrCreateDefault($organizationId)` and pass its id. Inject `IntegrationRepository` in the handler and its `Container` / factory wiring.

Activation, deactivation, update and delete are untouched.

Tests: a connection created through the handler has `integration_id` = the organization's `default` integration; for an organization with no `default` integration (insert one the previous-release way) the handler creates it once; the connection still starts inactive and its password still decrypts.

## Files to Change

- `source/lib/Repository/SmtpConnectionRepository.php` — `integration_id` on create
- `source/lib/Http/Handler/SmtpConnectionsHandler.php` — resolve the `default` integration in the create transaction
- `source/lib/Container.php` — wiring, if the handler is built there
- `source/tests/integration/Repository/SmtpConnectionRepositoryTest.php` — new parameter
- `source/tests/integration/Http/` (SMTP connections handler tests) — new assertions
