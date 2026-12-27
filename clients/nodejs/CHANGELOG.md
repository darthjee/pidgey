# Changelog

All notable changes to `pidgey-client` are listed here, in the
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) style, with versions per the
[versioning rules](../../docs/agents/clients.md#versioning). A release
heading is the bare version, without brackets: `## X.Y.Z` or `## X.Y.Z - YYYY-MM-DD`.

## Unreleased

## 0.4.0

## 0.3.0

### Added

- Every request sends `User-Agent: pidgey-client-node/<VERSION>`, so that the server can log the
  client and version behind a send.
- The `application` client option, one `name/version` product of at most 100 characters that
  precedes the library's own in `User-Agent`. An invalid value throws `CLIENT_CONFIGURATION`.

### Changed

- A `500` (with or without the error envelope), any `5xx` answer without the error envelope (for
  example a proxy's gateway page) and a `5xx` answer with a body over the 64 KiB cap now report
  `possiblySent: true`, because the message may have been delivered: the server stores a `500`
  raised after the SMTP transaction started, and a gateway page can come from a proxy that gave
  up while Pidgey was still sending. A `4xx` answer without the envelope and a redirect still
  report `false`. Codes are unchanged and nothing new is retried (#300).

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
