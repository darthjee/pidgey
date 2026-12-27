# Changelog

All notable changes to `pidgey-cli` are listed here, in the
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) style, with versions per the
[versioning rules](../../docs/agents/clients.md#versioning). A release
heading is the bare version, without brackets: `## X.Y.Z` or `## X.Y.Z - YYYY-MM-DD`.

## Unreleased

## 0.4.0

## 0.3.0

### Added

- Every request sends `User-Agent: pidgey-cli/<version> pidgey-client-node/<version>`, so that
  the server can log the CLI and library versions behind a send. It requires `pidgey-client`
  `^0.3.0`.

### Changed

- Through that library, some `5xx` failures now also print
  `pidgey: the message was possibly sent`; see the
  [library's `0.3.0` changelog](../nodejs/CHANGELOG.md#030) for the exact cases.

## 0.2.0

### Added

- The `--integration <slug>` flag, naming which of the token's linked integrations sends. It
  requires a `pidgey-client` with the `integration` message field and a Pidgey server with
  integration-selector support (#322); older ones silently ignore it. An unknown slug exits `1`
  with `UNKNOWN_INTEGRATION`.

## 0.1.0

### Added

- Initial release of the `pidgey` command, which sends one message through
  `pidgey-client` `^0.1.0`. Requires Node.js `>=22.12.0`.
- Flags: `--to`, `--subject`, `--text`, `--html`, `--token-file`, `--url`, `--idempotency-key`,
  `--retry-ambiguous`, `--allow-insecure-http`, `--verbose`, `--help` and `--version`.
- The token comes from `--token-file`, otherwise from `PIDGEY_TOKEN` (there is no `--token`
  flag); the URL from `--url`, otherwise from `PIDGEY_URL`.
- Without `--text` and `--html`, the plain-text body is read from stdin (at most 1 MiB; a
  terminal stdin is refused).
- Exit codes: `0` sent, `1` send failed, `2` usage error, `130` interrupted by SIGINT.
