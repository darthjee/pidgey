# Tests

Cover the spec's *Testable rules* ([admin-api.md](../../../specs/integrations/admin-api.md#testable-rules)) and the issue's decisions, extending the existing suites under `source/tests/`:

- **Handlers / routes** (`tests/integration/Http/Handler/`, `HandlerFactoryRoutesTest`, `RoutesSecurityTest`):
  - every new route answers the gate's `401` first and goes through the origin check;
  - success codes and body shapes;
  - `404` for foreign or unknown integration and connection;
  - `GET`/`POST /smtp-connections.json` answer `404`.
- **Integration rules:**
  - upper case, 64 and 65 characters, the format message;
  - a duplicate in the organization (also through a simulated race, i.e. the 1062 path) is `400` with the slug message, while the same slug in another organization is accepted;
  - on `PATCH`: `"slug": null` gives `200` and no change, and a non-null `slug` gives `400 slug cannot be changed` with nothing changed;
  - `enabled` is dropped.
- **Delete:**
  - `409 INTEGRATION_IN_USE` with a non-revoked token linked, and nothing changes;
  - with only revoked tokens: their links, the connections and the integration are removed in one transaction;
  - delete racing a token creation (use `LockHookPdo` as the existing race tests do) ends in one of the two serialized outcomes.
- **Enable/disable:** idempotent; they keep the active connection and touch no other integration; **a log line on every call, including a repeat**.
- **Connections:**
  - the nested list is limited to one integration;
  - create is inactive, sits in the right integration and is accepted on a disabled integration;
  - `integrationId` in the item;
  - activate and deactivate touch only the same integration;
  - concurrent activations in one integration leave exactly one active;
  - activations in two integrations both end active;
  - the test email works on a disabled integration's connection.
- **Repository:**
  - joined scoping;
  - `listIdsWithPassword` returns the integration's organization for a row with `organization_id = NULL`;
  - password encrypt/decrypt round trip for a connection created by S4.
- **Schema / rollout:**
  - `SchemaColumnsTest`/`SchemaKeysTest`: `organization_id` is nullable and the organization unique index is gone;
  - extend `PreviousReleaseCompatibilityTest`: after `0023`/`0024`, the S3 queries (insert with `organization_id`, per-organization list and activate) still work, an insert without `organization_id` is valid, and two active connections in two integrations of one organization are accepted.
- **Operator log:** the five new actions carry ids only (plus `fields` on update).

## Files to Change
- `source/tests/integration/Http/Handler/`: new integration handler tests; nested connection and activation tests updated.
- `source/tests/integration/Http/HandlerFactoryRoutesTest.php`, `RoutesSecurityTest.php`: routes.
- `source/tests/integration/Repository/IntegrationRepositoryTest.php`, `SmtpConnectionRepositoryTest.php`, `ApiTokenRepositoryTest.php`.
- `source/tests/integration/Schema/SchemaColumnsTest.php`, `SchemaKeysTest.php`, `PreviousReleaseCompatibilityTest.php`.
- `source/tests/unit/Http/`: `IntegrationRules` unit tests.
- `source/tests/support/Fixtures.php`: helpers for an integration with connections, if missing.
