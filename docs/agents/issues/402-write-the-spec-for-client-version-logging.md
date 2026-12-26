# Issue: Write the spec for client version logging

**Spec hub:** [docs/agents/specs/client-version-logging.md](docs/agents/specs/client-version-logging.md)

## Description

The server cannot tell which client, or which version, made a `POST /v1/messages` request, so failures in the production logs cannot be diagnosed. Epic #401 adds one application log line per send request with the client type, version, status and error code, and has the clients send their version in `User-Agent`.

The design decisions are recorded in #401. The spec also settles the exact log line format and the Node.js library option the CLI uses to identify itself.

This issue generates the spec for #401. The spec hub is the path in this issue's `**Spec hub:**` pointer.

## Solution

- Create the hub at the path in this issue's pointer. The spec is a single file, so it has no `## Parts`.
- Start the hub's `## Fold map`: map every part or section to a destination under `docs/agents`, or to `drop`. Later issues refine it.
- Set the hub `Status` to `Drafting`, then to `Ready` before closing, because this split has no enhancement issues.
- Set the hub's fields `**Status:**`, `**Origin:** #401` and `**Folded by:** #404`, as `docs/agents/specs.md` requires.
- Add the row for the hub to `docs/agents/specs.md`.

### Acceptance criteria

- The hub exists at the pointer path and records every decision below.
- The hub has `Status: Ready`, a `## Fold map`, an `**Origin:** #401` line and a `**Folded by:** #404` line.
- `docs/agents/specs.md` has the row for the hub.

### Dependencies

None. This is the first sub-issue of #401.

## Decisions for the spec

### Log line

- One `info` record per `POST /v1/messages`, with the message `send-request` and this context, in this order: `client`, `clientVersion`, `userAgent`, `status`, `code`, `organizationId`, `apiTokenId`. It uses the existing application logger format, for example:

  ```text
  pidgey.INFO: send-request {"client":"node","clientVersion":"0.3.0","userAgent":"pidgey-client-node/0.3.0","status":409,"code":"NO_SMTP_CONNECTION","organizationId":1,"apiTokenId":2} []
  ```

- Every key is always present. A value that does not apply is `null`: `code` on success, the two ids when authentication failed, `userAgent` when the header is missing. `clientVersion` is the string `unknown` when it cannot be read.
- `code` is the `error.code` of the response body, so a replayed idempotent answer is covered too.

### Where it is written

- The line is written where the final response is known, outside the middleware chain, so that rejected authentication and unexpected errors are included. `FrontController::handle()` catches errors today, and the authenticated ids have to be made available to that point.
- CORS preflights, other methods, other paths and the invalid-configuration `500` produce no line.
- A `LOG_LEVEL` above `info` suppresses the line.
- A failure to write it never changes the response.

### Reading the `User-Agent`

- The header is split on spaces into `name/version` products. Names are case-sensitive.
- Type precedence: `pidgey-cli` (`cli`), `pidgey-client-node` (`node`), `pidgey-client-python` (`python`), otherwise `other`. The version is that of the product that decided the type; for `other` it is `unknown`.
- A version is valid when it starts with `N.N.N`, uses only letters, digits, `.`, `+` and `-`, and has at most 32 characters. Otherwise it is `unknown`.
- Before logging `userAgent`, every byte outside printable ASCII is replaced with `?` and the value is cut to 200 characters.

### Node.js library and CLI

- The library always sends `User-Agent: pidgey-client-node/<VERSION>`.
- It gains an optional client option `application`, a single `name/version` product of at most 100 characters, placed before the library's own product. An invalid value throws `CLIENT_CONFIGURATION`.
- The CLI passes `application: 'pidgey-cli/<version>'`.
- The library option is a generic one, so that other applications can use it. A CLI-specific flag was rejected for that reason.

### Python library

- No behaviour change: it already sends `pidgey-client-python/<version>`.

### Releases and compatibility

- The Node.js library gets a minor release first; the CLI then gets a minor release that depends on it. The Python library needs no release for this.
- The server change does not depend on any client release and can ship first. No request is rejected or changed.

### Testing

- PHPUnit: header parsing and sanitizing, and the line on success, send failure, rejected authentication and an idempotent replay.
- Jasmine: the library's `User-Agent`, the `application` option (valid and invalid), and the CLI's value.
- pytest: the Python header matches the format above.

### Fold map

| Section | Destination |
| --- | --- |
| Goal, scope, testing, releases | `drop` |
| Log line, where it is written, reading the `User-Agent` | `docs/agents/api/endpoints/sending.md` |
| Node.js library | `docs/agents/clients/nodejs.md` |
| CLI | `docs/agents/clients/cli.md` |
| Python library | `docs/agents/clients/python.md` |
