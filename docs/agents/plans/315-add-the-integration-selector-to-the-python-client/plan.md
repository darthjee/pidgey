# Plan: Add the integration selector to the Python client

Issue: [315-add-the-integration-selector-to-the-python-client.md](../../issues/315-add-the-integration-selector-to-the-python-client.md)

## Overview
`PidgeyClient.send` gets an optional `integration` keyword, sent as the request body field of the same name, and `pidgey_client.django.EmailBackend` takes it as a constructor keyword. Without it, requests are byte-identical to today's. No server, OpenAPI or generated-type change.

## Agents involved

- [python](python.md)
- [product-owner](product-owner.md)

## Shared contracts

- `send(*, to, subject, text=None, html=None, integration: str | None = None, idempotency_key=None)`. `None` omits the field. A non-`str` raises `PidgeyError` with `CLIENT_CONFIGURATION`, nothing sent. The value is never trimmed, lowercased or dropped (`""` is sent).
- `EmailBackend(..., integration: str | None = None)`: keyword only, no `PIDGEY_INTEGRATION` setting. A non-`str` raises `ImproperlyConfigured` at construction, also with `fail_silently=True`. It is passed to every `send` and is not part of the client cache key.
- `422 UNKNOWN_INTEGRATION`: `possibly_sent=False`, never retried.
- Minimum server version for the selector: Pidgey 0.7.0. Older servers ignore the field silently.
