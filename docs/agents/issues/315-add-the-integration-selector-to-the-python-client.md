# Issue: Add the integration selector to the Python client

## Description

Let the Python client name the integration that sends a message, in both the library and its Django email backend.

### Current state

- The server has had the selector since release **0.7.0**.
- The Node.js library and the CLI already support it.
- In the Python client, the generated `SendMessageRequest` type already lists `integration`, and `UNKNOWN_INTEGRATION` is already in the never-retried set (`_retry.py`). `send` has no `integration` argument.
- The first Python release is not published yet (PyPI only has the yanked `0.0.0` placeholder).

## Problem

`POST /v1/messages` accepts an optional `integration` body field holding an integration slug (#313, built by slice S5 of epic #311). The Python client (epic #271) sends only `to`, `subject`, `text` and `html`, so neither the library nor its Django email backend can select an integration.

## Expected Behavior

- The library can send `integration`; without it, requests are unchanged.
- `422 UNKNOWN_INTEGRATION` is handled and never retried.
- The Django email backend exposes the selector as a keyword argument.
- The changelog and README state that the selector requires Pidgey 0.7.0 or later.

## Solution

### Library

- `send` gets an optional keyword argument: `send(to=..., subject=..., text=..., integration="billing")`.
- It goes in the request body as `integration`. When `None`, it is omitted and the request is byte-identical to today's.
- Only the type is checked (`str` or `None`, otherwise `CLIENT_CONFIGURATION`, nothing sent). The API stays the only validator of the value: it is never trimmed, lowercased or dropped, so `""` is sent as is and answers `400 VALIDATION_FAILED`.
- No constructor default and no environment variable, as decided in #313 for the other clients.

### Django email backend

The backend **exposes** the selector, as a keyword argument only:

- `EmailBackend(integration="billing")`, reached through `get_connection(integration="billing")` (passed as `connection=`), or through the `OPTIONS` of a `MAILERS` entry on Django 6.1 (chosen with `using=`).
- There is **no `PIDGEY_INTEGRATION` setting**.
- It applies to every request the backend instance makes, including every recipient of the fan-out.
- `None` means no selector. A value that is not a `str` raises `ImproperlyConfigured` when the backend is built, even with `fail_silently=True`.
- It is an argument of each `send`, not a client option, so it stays out of the shared client cache key: backends that differ only by selector share one client and its connections.

Why it is exposed: `PIDGEY_TOKEN` has no keyword override, so a Django project cannot switch tokens per call. Without the selector it could reach only one sender.

### Errors and retries

- `422 UNKNOWN_INTEGRATION` raises `PidgeyError` with that `code` and `possibly_sent=False`, and is never retried, whatever the options.
- `409 NO_SMTP_CONNECTION` (a linked integration that is disabled or has no active connection) is unchanged.
- Retries repeat the same body, selector included.
- A caller reusing an `idempotency_key` with a different selector, or adding or removing it, gets `422 IDEMPOTENCY_KEY_REUSED`.
- With `fail_silently=True`, the Django backend logs an `UNKNOWN_INTEGRATION` failure like any other. The slug is not logged.

### Compatibility and minimum server version

- The change is additive: callers that do not pass `integration` see no difference.
- A Pidgey older than **0.7.0** (or one rolled back below it) silently ignores the field and sends through the token's lowest-id usable integration. The changelog and README state that the selector requires Pidgey 0.7.0 or later. The client does not detect or refuse older servers.

### Version and changelog

This issue does not block or trigger a release.

- If no `pidgey-client-python-v0.1.0` tag exists when this is implemented, the entry goes in the `0.1.0` section of `clients/python/CHANGELOG.md`.
- Otherwise it is a minor version, `0.2.0`, with the version bump and changelog heading the checks require.

### Testing

- Unit, library: `integration` is sent when given; without it the body is byte-identical to today's; `""` is forwarded; a non-`str` is refused before any request; a `422 UNKNOWN_INTEGRATION` fixture is not retried, including with `retry_ambiguous=True`.
- Unit, Django: the keyword reaches every request of a fan-out; `None` sends no field; a non-`str` raises `ImproperlyConfigured`; backends with different selectors share one client.
- Contract: a request carrying `integration` validates against the OpenAPI document.
- Integration, against a real Pidgey: selecting an integration that is not the lowest id delivers from its `fromAddress`; an unknown slug answers `422 UNKNOWN_INTEGRATION`.

### Documentation

- `clients/python/README.md`: the `send` argument, the backend keyword, the error, the minimum server version.
- `docs/agents/clients/python.md`: replace the note saying `send` has no `integration` argument.
- `docs/agents/specs/python-client/` (`library.md`, `django.md`), if the specs have not been folded yet (#286).
- The consumer guide (#361) covers the selector if it is written after this lands.

### Performance and security

- No new request, connection or log line; no server change.
- The library does not validate or echo the value. The README warns against building it from untrusted input, since it chooses the sender. The token's linked integrations still bound what can be selected.

### Out of scope

- A default selector (constructor, environment variable or Django setting).
- A per-message selector on Django messages (a custom attribute or header).
- Fallback between integrations.
- Publishing a release.

All of the rejected options can be added later without a breaking change.

## Benefits

Python and Django users with a token linked to several integrations can choose the sender, with the same contract as the Node.js library and the CLI.
