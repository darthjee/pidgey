# product-owner Plan: Log one send-request line with client type and version

Main plan: [plan.md](plan.md)

## Shared contracts

Document the behaviour in [plan.md](plan.md#shared-contracts), as built by `backend`.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Area docs

- `api/endpoints/sending.md`: a section describing the line: keys, when it is written, how the `User-Agent` is read and sanitized. State that the header is diagnostic only and never drives behaviour.
- `request-handler/front-controller.md`: describe the `send-request` line as written by `handle()` after the CORS headers. State that it is separate from the planned request-logging step, which is still not built, and that the sanitized `User-Agent` is the one header it logs (an exception to "headers are never logged"). Adjust `request-handler.md` and `middlewares.md` only if they would now be wrong.
- `clients/python.md`: the server logs the library as `python` from its `User-Agent`.

Do not edit the spec, its `Status` or `specs.md` (#403 and #404 own them).

Relies on: [Log line](../../specs/client-version-logging.md#log-line), [Where the line is written](../../specs/client-version-logging.md#where-the-line-is-written), [Reading the User-Agent](../../specs/client-version-logging.md#reading-the-user-agent), [Python library](../../specs/client-version-logging.md#python-library)

### Step 2 — API guide

In `docs/guides/pidgey-api/building-a-client.md`, recommend an optional `name/version` `User-Agent`, which Pidgey logs for diagnostics. It is never required and never changes the answer. Warn not to put secrets in it.

## Files to Change

- `docs/agents/api/endpoints/sending.md` — the log line
- `docs/agents/request-handler/front-controller.md` — the line and its relation to the planned request log
- `docs/agents/clients/python.md` — how the server reads the library's header
- `docs/guides/pidgey-api/building-a-client.md` — the `User-Agent` recommendation
