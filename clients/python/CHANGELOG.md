# Changelog

All notable changes to `pidgey-client` are listed here, in the
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) style, with versions per the
[versioning rules](../../docs/agents/specs/python-client/packaging.md#versioning-and-breaking-changes).
A release heading is the bare version, without brackets: `## X.Y.Z` or `## X.Y.Z - YYYY-MM-DD`.

## Unreleased

## 0.1.0 - 2026-12-24

- First real release: `PidgeyClient`, a synchronous client for `POST /v1/messages` with zero
  runtime dependencies, built on the standard library's `http.client`.
- `send(to, subject, text, html, integration, idempotency_key)`, keyword-only, returning the API's
  success body plus `replayed`; every call carries an `Idempotency-Key`.
- The `integration` selector, an argument of `send` and a keyword of the Django backend (there is
  no setting), chooses which of the token's linked integrations sends. It requires Pidgey 0.7.0
  or later; older servers ignore it. `422 UNKNOWN_INTEGRATION` is never retried.
- `PidgeyError`, with `code`, `message`, `status_code`, `possibly_sent`, `details`, `smtp`,
  `body` and `body_truncated`.
- Options `token`, `base_url`, `allow_insecure_http`, `max_retries`, `retry_delay`,
  `retry_ambiguous`, `timeout` and `total_timeout`.
- A retry policy for safe-to-repeat failures, with an opt-in for ambiguous ones
  (`retry_ambiguous`), exponential backoff and the idempotency key shared across attempts.
- TLS verification always on, no redirect following, no proxy support, token redaction in
  `repr()`, errors and response text, and a response body cap of 64 KiB.
- A small pool of reused, thread-safe connections per client, dropped after `fork()`.
- `pidgey_client.django.EmailBackend`, a Django (5.2 or later) email backend, installed with the
  `django` extra: message mapping (one request per recipient, no `Cc:`, display names dropped,
  attachments and extra headers refused), `fail_silently` support with per-failure logging, and a
  shared, process-wide `PidgeyClient` cache keyed by settings.

## 0.0.0 - 2026-12-12

- Name-reservation placeholder (#348), yanked on PyPI, with no code.
