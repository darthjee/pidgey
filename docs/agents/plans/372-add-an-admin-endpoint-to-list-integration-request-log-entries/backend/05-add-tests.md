# Add tests

Cover the new repository method, the new handler/route, and the routes table, per the
issue's "Testing strategy".

**Repository** (`source/tests/integration/Repository/IntegrationRequestLogRepositoryTest.php`,
extended): `search()` — organization isolation, the `integrationId` filter (a match, no
match, another org's id, a deleted integration's former id), ordering with the `id`
tiebreaker (two rows forced to the same `created_at`), pagination (`page`/`perPage` slicing,
`totalCount`, a page past the end), and `integrationSlug` being `null` once the integration
is deleted.

**Handler** (`source/tests/integration/Http/Handler/IntegrationRequestLogsHandlerTest.php`,
new): the full `POST /integration-request-logs/search.json` contract — success shape (`201`,
`requestLogs`, `pagination`), validation errors (`400` for a malformed
`integrationId`/`page`/`perPage`), defaults when the body is empty/omitted, the gate's `401`
for an unauthenticated caller, organization isolation, no admin check (an ordinary approved
user succeeds), the origin check's `403` for a cross-site `POST`, and that no operator log
line is written (reuse whatever assertion helper the other read-handler tests use, e.g.
`IntegrationsHandlerTest`'s list case).

**Routes table** (`source/tests/unit/Config/RoutesTest.php`): add one
`'POST /integration-request-logs/search.json' => [...]` entry to `endpoints()`, same shape as
the existing `/integrations.json` entries. `HandlerFactoryRoutesTest` needs no manual
addition — it already iterates every registered route.

## Files to Change

- `source/tests/integration/Repository/IntegrationRequestLogRepositoryTest.php` — extend.
- `source/tests/integration/Http/Handler/IntegrationRequestLogsHandlerTest.php` (new).
- `source/tests/unit/Config/RoutesTest.php` — extend `endpoints()`.
