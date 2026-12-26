# backend Plan: Log one send-request line with client type and version

Main plan: [plan.md](plan.md)

## Shared contracts

Produce the line exactly as [plan.md](plan.md#shared-contracts) describes it. `product-owner` documents that behaviour; report any deviation to `architect`.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Parse the User-Agent and build the line

Add two classes under `Pidgey\Http`, for example `ClientIdentity` and `SendRequestLog`.

- `ClientIdentity`: from the raw header (`?string`), gives `client`, `clientVersion` and the loggable `userAgent`.
  - Split on spaces only and ignore empty tokens. Split each token at its first `/`. A bare known name counts, with version `unknown`. The first occurrence of a name counts.
  - Validate the version with `\A[0-9]+\.[0-9]+\.[0-9]+[A-Za-z0-9.+\-]*\z` and `strlen <= 32`.
  - Parse the raw value; only the logged copy is sanitized (byte-wise, no `u` flag: `/[^\x20-\x7E]/` to `?`) and then cut to 200.
- `SendRequestLog`: from the request, the final response and the optional `AuthenticatedApiToken`, writes the record to a `LoggerInterface`. `code` is `error.code` of the decoded body when the status is 400 or higher and the value is a string, else `null`.
  - The whole body of the method, building included, is inside `try { } catch (Throwable) { }`, swallowing silently.

Unit tests: each client type, precedence, both CLI products, missing, empty, bare name, repeated spaces and names, invalid and oversized versions, trailing newline, control and non-ASCII bytes, truncation, a known product past character 200, and a throwing logger.

Relies on: [Log line](../../specs/client-version-logging.md#log-line), [Reading the User-Agent](../../specs/client-version-logging.md#reading-the-user-agent)

### Step 2 — Write the line from the front controller

In `FrontController::handle()`, keep a small per-call holder (local variable, never an instance property) that `dispatch()` fills as it goes: the `RouteMatch`, then the `Container`, then the `ProcessingRequest`. It must be filled before the handler and middlewares are built and run, so it survives a throw.

After `cors->addHeaders()`, when the matched handler is `SendMessageHandler`, write the line with the container's `logger()`, passing `$processing->attached(AuthenticatedApiToken::class)`. Getting the logger must be inside the same no-throw protection. Preflights never reach `dispatch()`, so they leave the holder empty. No new constructor parameter. Update the class docblock ("Request logging is a later step"): the generic request log is still not built.

Integration tests (real token and database, `CapturedLog`): success, send failure, `401`, missing scope `403` (ids present), origin-check `403` (ids null), `409`, unexpected `500`, idempotent replay; `python` header logged with its version; no line for a preflight, `GET /v1/messages`, another path, a trailing slash, or the invalid-configuration `500`; `LOG_LEVEL` above `info` suppresses it; a throwing logger leaves status, headers and body unchanged. Assert with `assertNotLogged()` that the token, recipient, subject and body never appear.

Existing tests that capture the records of a send request may need adjusting for the extra line, and tests with coverage metadata may need the new classes listed.

Relies on: [Where the line is written](../../specs/client-version-logging.md#where-the-line-is-written), [Python library](../../specs/client-version-logging.md#python-library)

## Files to Change

- `source/lib/Http/ClientIdentity.php` — new: header parsing and sanitizing
- `source/lib/Http/SendRequestLog.php` — new: builds and writes the line
- `source/lib/Http/FrontController.php` — keep the dispatch state reachable and write the line
- `source/tests/unit/Http/` — tests of the two new classes
- `source/tests/integration/Http/` — new test of the line's cases; adjust existing tests if needed

## CI Checks

- `source/`: `docker compose run --rm tests composer lint` (CI job: `backend_checks`)
- `source/`: `docker compose run --rm tests composer coverage` (CI job: `backend_tests`)

## Notes

- A PHP fatal error (memory or execution time) produces no line; accepted.
- No change to any response or to the OpenAPI document, so no client types are regenerated.
- Nothing under `clients/` changes: #406 owns the Python format test.
