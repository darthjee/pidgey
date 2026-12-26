# Issue: Log one send-request line with client type and version

**Spec hub:** [docs/agents/specs/client-version-logging.md](docs/agents/specs/client-version-logging.md)

## Description

The server writes one application log line per send request with the client type and version, read from `User-Agent`. This change does not depend on any client release and can ship first.

This issue implements part of the spec for #403. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Log line](docs/agents/specs/client-version-logging.md#log-line), [Where the line is written](docs/agents/specs/client-version-logging.md#where-the-line-is-written), [Reading the User-Agent](docs/agents/specs/client-version-logging.md#reading-the-user-agent), [Python library](docs/agents/specs/client-version-logging.md#python-library)

Dependencies: None.

### Scope boundaries

- In scope: the server log line, its PHPUnit tests, and the docs and guide changes listed below.
- No code or test changes under `clients/`. #406 owns the pytest test for the Python `User-Agent` format; the existing exact-header assertion in `clients/python/tests/unit/test_client.py` covers "pytest still asserts that the library sends it".
- The generic per-request logging step described in `docs/agents/request-handler/front-controller.md` is not built here and stays as planned.
- The spec hub's `Status` and the fold are not touched (#403, #404).

## Problem

The server cannot tell which client, or which version, made a `POST /v1/messages` request, so failures in the production logs cannot be diagnosed.

## Expected Behavior

### Acceptance criteria

- One line per send request, including success, send failure, rejected authentication, unexpected errors and idempotent replays; none for preflights, other methods, other paths or the invalid-configuration `500`.
- A failure to write the line never changes the response, and no request is rejected or changed because of its `User-Agent`.
- The line never carries the token, the recipient or message content.
- PHPUnit covers header parsing (each client type, missing, malformed, oversized, control characters), sanitizing and the line's cases.
- A `pidgey-client-python/<version>` header is logged as `python` with that version, and pytest still asserts that the library sends it.

### Edge cases

- `organizationId` and `apiTokenId` come from the attached `AuthenticatedApiToken`. They are `null` whenever no token was attached, including an origin-check `403`, which is answered before authentication. A missing-scope `403` logs both ids, since authentication succeeded.
- `code` is `error.code` of the response body when the status is `400` or higher, otherwise `null`. This covers replayed idempotent answers.
- The header is parsed as received, before truncation, so a known product past character 200 still counts. Only the logged `userAgent` is sanitized and cut.
- Empty tokens from repeated spaces are ignored. Each token is split at its first `/`. A bare known name (`pidgey-cli`) decides the type with version `unknown`. If a name repeats, its first occurrence counts.
- The version check is anchored at the true end of the string (`\z`), so a trailing newline cannot pass.
- A header sent empty logs `userAgent` as `""`; only a missing header logs `null`.
- A PHP fatal error (memory or execution-time limit) produces no line. This is accepted.

### Backward compatibility

- No change to any status, body, header or the OpenAPI document.
- Existing PHPUnit tests that assert the captured log records of a send request may need updating for the extra line.

## Solution

### What to do

- Write the `send-request` `info` line for every `POST /v1/messages` request, successful or not, with the context keys of the spec.
- Write it where the final response is known, outside the middleware chain, and make the authenticated organization and token ids available there.
- Parse the client type and version from `User-Agent`, and sanitize and truncate the logged header.
- Recognize the header the Python library already sends as `python`. The library's behaviour does not change.
- Update the API and Python client docs, and the guides where they are affected.
- Carry the `**Implements:**` links above to the hub sections this issue implements.

### Design decisions

- **Trigger:** the line is written when the request matched the `POST /v1/messages` route (the route of `SendMessageHandler`), not by comparing the raw path. A path the router does not match (for example with a trailing slash) is a `404` and produces no line.
- **Placement:** `FrontController::handle()` writes it after the response is final (after the error formatting and the CORS headers). The `ProcessingRequest` and the request's container have to stay reachable when the dispatch throws. The request state is local to one `handle()` call, never kept on the instance.
- **Logger:** the request container's `logger()`, which in production is the boot logger. No new constructor parameter, and `LOG_LEVEL` applies as usual.
- **Own class:** parsing the `User-Agent` and building the context live in their own `Pidgey\Http` class(es), unit-testable without a front controller.
- **Alternative rejected:** a middleware or response hook, because error responses skip the response hooks.

### Performance and security

- Building and writing the line are wrapped in one `catch (Throwable)` that swallows the error silently.
- No extra database query.
- No redaction beyond sanitizing and truncating: "never carries the token" means the server adds no token, recipient or content to the line. A caller who puts a secret in `User-Agent` gets it logged, as the Apache access log already does.
- Unauthenticated requests also write one line each. This is accepted, since Apache already logs every request.

### Testing strategy

- Unit tests for parsing and sanitizing: each client type, precedence, both CLI products, missing, empty, bare name, invalid and oversized versions, control and non-ASCII bytes, truncation.
- `FrontController` tests with `CapturedLog`: success, send failure, `401`, missing scope, origin-check `403`, unexpected `500`, idempotent replay; no line for a preflight, another method or another path; a throwing logger leaves the response unchanged.

### Documentation

- `docs/agents/api/endpoints/sending.md`: describe the log line (as built; #404 later folds the spec around it).
- `docs/agents/request-handler/front-controller.md`: describe the `send-request` line, state that it is separate from the planned request-logging step, and that the sanitized `User-Agent` is the one header it logs.
- `docs/agents/clients/python.md`: note that the server logs the library as `python` from its `User-Agent`.
- `docs/guides/pidgey-api/building-a-client.md` (owner `product-owner`): recommend an optional `name/version` `User-Agent`, which Pidgey logs for diagnostics.

## Benefits

Failures in the production logs can be tied to a client type and version, without waiting for any client release.
