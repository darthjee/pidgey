# Nested connection routes and per-integration activation

- **Routes:** remove `GET`/`POST /smtp-connections.json` (they now hit the unknown-route `404`). Add `GET`/`POST /integrations/:integrationId/smtp-connections.json`, served by `SmtpConnectionsHandler`. Check whether `Router`/`PathId` support a second path parameter name (`:integrationId`). If only `:id` is supported, extend `Router`/`RouteMatch`/`PathId` to read a named parameter. A malformed value answers `400 BAD_REQUEST` — `Validation failed (numeric string is expected)`.
- **`SmtpConnectionsHandler`:**
  - **list:** resolve the integration in the organization (`404 Integration not found`), then `listByIntegration`.
  - **create:** in the transaction, lock the integration `FOR UPDATE` (or `FOR SHARE`). If it is unknown or was deleted in flight, answer `404 Integration not found`. Then `create($integrationId, ...)`, encrypt the password with the organization id from the session (equal to the integration's), and read back. `integrationId` and `active` in the body are dropped, and the connection starts inactive. A disabled integration accepts it. Log `smtp-connection-create`.
  - Remove the use of `requireDefault`.
- **`SmtpConnectionStateHandler`** (activate/deactivate): replace the organization row lock with these steps:
  1. find the connection in the organization (`404`);
  2. lock its **integration** row `FOR UPDATE`;
  3. re-read the connection;
  4. `apply($integrationId, $id)`.

  `OrganizationRepository` is no longer needed here. Activation stays allowed on a disabled integration.
- **`SmtpConnectionHandler`** (`GET`/`PATCH`/`DELETE`) and **`SmtpConnectionTestHandler`**: switch to the joined repository methods. Their behaviour is unchanged, and `PATCH` drops `integrationId`/`active`. Deleting the active connection leaves its integration with none.
- Check that `IntegrationRepository::requireDefault`/`createDefault` are still used (registration creates `default`). Remove only code that is now dead.

## Files to Change
- `source/config/routes/organization.php`: nested routes; organization-wide list and create removed.
- `source/lib/Http/Router.php`, `RouteMatch.php`, `PathId.php`: named path parameter, if needed.
- `source/lib/Http/Handler/SmtpConnectionsHandler.php`: nested list and create.
- `source/lib/Http/Handler/SmtpConnectionStateHandler.php`: integration lock.
- `source/lib/Http/Handler/SmtpConnectionActivateHandler.php`, `SmtpConnectionDeactivateHandler.php`: `apply` signature.
- `source/lib/Http/Handler/SmtpConnectionHandler.php`, `SmtpConnectionTestHandler.php`: repository signature changes.
- `source/lib/Http/SmtpConnectionRules.php`: confirm that `integrationId` and `active` are dropped.
