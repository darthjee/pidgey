# Frontend Testing and Linting

## Specs

- Jasmine specs live in `frontend/specs/assets/js/`, mirroring `assets/js/` (one spec per source
  file), named `*Spec.js`. Jasmine picks them up with the glob `specs/**/*[sS]pec.js`.
- Shared test helpers live in `frontend/specs/support/` (e.g. `jsx-loader.mjs`, `fakeWindow`,
  `fetchSequence`).
- Coverage: `test` runs under nyc; `coverage` runs under c8 with an lcov report
  (`coverage/lcov.info`).

## API response fixtures

- Specs that need API responses load **shared JSON fixtures** instead of building response
  objects inline.
- SMTP connections: `frontend/specs/support/fixtures/smtpConnections/`, one file per
  response shape of
  [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md):
  - `item.json` — an SMTP connection item (with its `integrationId`), wrapped as `{ "smtpConnection": … }`;
  - `list.json` — the list (`{ "smtpConnections": [ … ] }`);
  - `testSent.json` — the test-email success (`{ "status": "sent", "smtp": … }`);
  - `validationFailed.json` — `400 VALIDATION_FAILED`, with `error.details`;
  - `smtpFailure.json` — an `SMTP_*` failure with `error.smtp` (`502 SMTP_AUTH_FAILED`);
  - `sendTimeFailure.json` — a `409` send-time failure (`SMTP_INSECURE_CREDENTIALS`);
  - `tooManyRequests.json` — `429 TOO_MANY_REQUESTS`;
  - `notFound.json` — `404 NOT_FOUND`.
- **Loader:** `loadFixture(name)` in `frontend/specs/support/loadFixture.js` reads
  `frontend/specs/support/fixtures/<name>.json` (e.g. `loadFixture('smtpConnections/list')`)
  and returns a fresh parsed copy on every call, so a spec can change it freely. Specs that
  need an `ApiError` build it from an error fixture's `statusCode` and `error` fields.
- **Source:** the fixtures are **hand-maintained copies of the API docs' example
  responses**, matching them exactly. They are not captured from the backend: the backend
  endpoint tests already assert the same shapes, and capturing would couple the `source/`
  tests to `frontend/`.
- **Sync rule:** a PR that changes an example response in the API docs updates the matching
  fixture in the same PR.
- The check against the real backend is the manual end-to-end check below.

- Integrations and API tokens, copied from
  [integrations.md](../api/endpoints/pidgey-admin/integrations.md) and
  [api-tokens.md](../api/endpoints/pidgey-admin/api-tokens.md):
  - `integrations/item.json` — an integration item, wrapped as `{ "integration": … }`;
  - `integrations/list.json` — the list (`{ "integrations": [ … ] }`), including one with no
    active connection;
  - `integrations/emptyList.json` — the empty list;
  - `integrations/created.json` — the create answer (no active connection yet);
  - `integrations/disabled.json` — the answer after disabling;
  - `integrations/inUse.json` — `409 INTEGRATION_IN_USE`;
  - `integrations/notFound.json` — `404 NOT_FOUND`;
  - `integrations/validationFailed.json` — `400 VALIDATION_FAILED` for a slug already used;
  - `apiTokens/list.json` — the token list (`{ "apiTokens": [ … ] }`);
  - `apiTokens/created.json` — the create answer, with the plain `token` placeholder;
  - `apiTokens/validationFailed.json` — `400 VALIDATION_FAILED` for `integrationIds`.
  - `requestLogs/list.json` — a page of request log entries (`{ "requestLogs": [...],
    "pagination": {...} }`), including one entry with a deleted integration
    (`integrationId`/`integrationSlug` both `null`);
  - `requestLogs/emptyList.json` — the empty page.

  Where the API docs give an error only in a table (`notFound.json`,
  `integrations/validationFailed.json`), the fixture follows the documented status, code and
  message in the standard [error body](../api/conventions/errors.md).

## Integrations definition of done

On top of the [definition of done](../contributing.md#definition-of-done-for-prs), the
integration screens ([screens.md](screens.md#integrations-screens)) are done when:

- their Jasmine specs use the [shared fixtures](#api-response-fixtures);
- [api-compatibility.md](api-compatibility.md#pidgey-admin) is accurate;
- a **manual end-to-end check** in `make dev-up` passes: create an integration, add two
  connections, activate one then the other, disable and enable the integration, try to delete
  it with a linked API token (`409`), then revoke the token and delete it.

## SMTP connections definition of done

On top of the [definition of done](../contributing.md#definition-of-done-for-prs), the SMTP connection
screens ([screens.md](screens.md#smtp-connections-of-an-integration)) are done when:

- their Jasmine specs use the [shared fixtures](#api-response-fixtures);
- [api-compatibility.md](api-compatibility.md#pidgey-admin) is accurate: the deactivate row,
  `429` noted, and ✅ only where the call matches the API docs;
- a **manual end-to-end check** in `make dev-up`, against the development `mailpit`, passes:
  create, edit, activate, deactivate, send a test email (delivered and seen in the Mailpit
  UI), a `400` path, a `502` path (a bad host), and delete.

## Request log definition of done

On top of the [definition of done](../contributing.md#definition-of-done-for-prs), the request
log screen ([screens.md](screens.md#request-log-screen)) is done when:

- its Jasmine specs use the [shared fixtures](#api-response-fixtures);
- [api-compatibility.md](api-compatibility.md#pidgey-admin) is accurate for the
  `/integration-request-logs/search.json` row;
- a **manual end-to-end check** in `make dev-up` passes: send a couple of test emails through
  an integration (one that succeeds, one that fails), open the Request log page, confirm both
  rows appear with the right status, filter by that integration, and page through the results
  (if there are enough entries to span a page).

## Linting

ESLint 9 flat config (`eslint.config.mjs`) with plugins complexity, jsdoc, react, react-hooks,
jasmine; it lints `assets` and `specs`.

## `package.json` scripts

| Script | Action |
| --- | --- |
| `build` | `vite build` (see [build.md](build.md)) |
| `server` | `vite dev` on port 8080 inside the container (host 8030; see [development.md](development.md)) |
| `test` | Run Jasmine under nyc |
| `coverage` | Run Jasmine under c8, lcov report → `coverage/lcov.info` |
| `lint` | `eslint assets specs` |
| `lint_fix` | `eslint assets specs --fix` |

## How checks run

- Locally: `make tests` runs `yarn lint` and `yarn coverage` in `frontend_dev`
  (see [docker/makefile.md](../docker/makefile.md)).
- CI: the `frontend_checks` job runs lint and coverage
  (see [deployment/pipeline.md](../deployment/pipeline.md#check-jobs)).

See [testing](../contributing/testing.md).
