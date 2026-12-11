# Changelog

All notable changes to `pidgey-client` are listed here, in the
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) style, with versions per the
[versioning rules](../../docs/agents/clients.md#versioning). A release
heading is the bare version, without brackets: `## X.Y.Z` or `## X.Y.Z - YYYY-MM-DD`.

## Unreleased

## 0.2.0

### Added

- The `integration` message field of `send`, naming which of the token's integrations sends.
  It requires a Pidgey server with integration-selector support (#322); older servers ignore it
  and send through the token's default candidate. An unknown slug rejects with
  `UNKNOWN_INTEGRATION` (`422`), which is never retried.

### Changed

- `PidgeyError.message` is now enumerable, so `JSON.stringify(error)`, `{ ...error }` and
  enumerating loggers include it (as documented).

## 0.1.0

### Added

- Initial release, for Node.js `>=22.12.0`, with no runtime dependencies.
- `PidgeyClient`, whose `send` sends one email with `POST /v1/messages`.
- `PidgeyError`, with the API and client-local error codes and `possiblySent`.
- Retries of transient failures (`maxRetries`, `retryAmbiguous`, `retryDelayMs`), with the
  caller's `Idempotency-Key` or a generated one.
- A per-attempt timeout (`timeoutMs`) and `AbortSignal` support.
- A guard against cleartext `http://` on non-loopback hosts, lifted by `allowInsecureHttp`.
- TypeScript declarations, with the API types generated from the OpenAPI document.
- The `VERSION` export.
