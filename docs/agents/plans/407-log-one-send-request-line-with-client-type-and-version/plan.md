# Plan: Log one send-request line with client type and version

Issue: [407-log-one-send-request-line-with-client-type-and-version.md](../../issues/407-log-one-send-request-line-with-client-type-and-version.md)

## Overview

The server writes one `send-request` `info` line per `POST /v1/messages`, with the client type and version parsed from `User-Agent`. `backend` builds and tests it; `product-owner` documents it in the area docs and the API guide, in the same PR.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Agents involved

- [backend](backend.md)
- [product-owner](product-owner.md)

## Shared contracts

Line, at `info`, message `send-request`, context keys in this order, all always present:

```text
pidgey.INFO: send-request {"client":"node","clientVersion":"0.3.0","userAgent":"pidgey-client-node/0.3.0","status":409,"code":"NO_SMTP_CONNECTION","organizationId":1,"apiTokenId":2} []
```

| Key | Value | `null` when |
| --- | --- | --- |
| `client` | `cli`, `node`, `python`, `other` | never |
| `clientVersion` | version, or the string `unknown` | never |
| `userAgent` | header, bytes outside printable ASCII replaced by `?`, cut to 200 characters | header missing (`""` when sent empty) |
| `status` | response status | never |
| `code` | `error.code` of the body | status below 400 |
| `organizationId` | organization of the API token | no token authenticated |
| `apiTokenId` | id of the API token | no token authenticated |

- Type by precedence, whatever the position: `pidgey-cli` (`cli`), `pidgey-client-node` (`node`), `pidgey-client-python` (`python`), else `other` with version `unknown`. Names are case-sensitive.
- A valid version starts with `N.N.N`, uses only letters, digits, `.`, `+`, `-`, and is at most 32 characters; otherwise `unknown`, keeping the type.
- Only requests matching the `POST /v1/messages` route are logged. No line for preflights, other methods, other paths or the invalid-configuration `500`.
