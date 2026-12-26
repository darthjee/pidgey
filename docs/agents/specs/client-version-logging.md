# Client version logging

- **Status:** Ready
- **Origin:** #401
- **Folded by:** #404

## Goal

The server cannot tell which client, or which version, made a `POST /v1/messages` request, so a
failure in the production logs cannot be diagnosed: a `409` may or may not come from an outdated
client, and the access log shows only `node` for the Node.js library and the CLI.

The application logger writes one line per send request with the client type and version, and the
clients send their version in `User-Agent`. `User-Agent` was chosen over a custom header such as
`X-Pidgey-Client-Version` because the Python library already sends it and the existing Apache log
line already records it.

## Scope

In scope: the server log line, the Node.js library, the CLI, a check that the Python library's
header is recognized, the releases of the changed clients, and the docs and guides.

Out of scope:

- rejecting or warning outdated clients;
- a minimum supported version;
- storing the version in the database or showing it in the admin UI;
- changing the Apache log format;
- endpoints other than `POST /v1/messages`.

## Log line

One `info` record per [`POST /v1/messages`](../api/endpoints/sending.md), successful or not,
with the message `send-request`. It uses the existing application logger format, for example:

```text
pidgey.INFO: send-request {"client":"node","clientVersion":"0.3.0","userAgent":"pidgey-client-node/0.3.0","status":409,"code":"NO_SMTP_CONNECTION","organizationId":1,"apiTokenId":2} []
```

The context holds these keys, in this order:

| Key | Value | `null` when |
| --- | --- | --- |
| `client` | `cli`, `node`, `python` or `other` | never |
| `clientVersion` | The version, or the string `unknown` when it cannot be read | never |
| `userAgent` | The `User-Agent` as received, [sanitized and truncated](#reading-the-user-agent) | the header is missing |
| `status` | The HTTP status of the response | never |
| `code` | The `error.code` of the response body | the request succeeded |
| `organizationId` | The organization of the API token | authentication failed |
| `apiTokenId` | The id of the API token | authentication failed |

- Every key is always present: a value that does not apply is `null`.
- `code` comes from the response body, so a replayed
  [idempotent answer](../api/endpoints/sending.md#idempotency-key) is covered too.
- The line never carries the token, the recipient or any message content.
- The cost is one log line per send request.

## Where the line is written

- The line is written where the final response is known, outside the middleware chain, so that
  rejected authentication and unexpected errors are included. `FrontController::handle()` catches
  errors today, and the authenticated ids have to be made available to that point.
- CORS preflights, other methods, other paths and the invalid-configuration `500` produce no
  line.
- A `LOG_LEVEL` above `info` suppresses the line.
- A failure to write the line never changes the response.

## Reading the `User-Agent`

The header is split on spaces into `name/version` products. Names are case-sensitive.

The first product name of this list that is present decides the type, whatever its position in
the header:

| Precedence | Product name | `client` |
| --- | --- | --- |
| 1 | `pidgey-cli` | `cli` |
| 2 | `pidgey-client-node` | `node` |
| 3 | `pidgey-client-python` | `python` |
| 4 | none of the above | `other` |

- `clientVersion` is the version of the product that decided the type. For `other` it is
  `unknown`.
- A version is valid when it starts with `N.N.N`, uses only letters, digits, `.`, `+` and `-`,
  and has at most 32 characters. Otherwise it is `unknown`; the type is kept.
- A missing or empty `User-Agent` is `other` with version `unknown`.
- With both `pidgey-cli` and `pidgey-client-node`, the type is `cli` and the version is the
  CLI's. The logged `userAgent` still shows the library version.
- Before logging `userAgent`, every byte outside printable ASCII is replaced with `?` and the
  value is cut to 200 characters.

The header is controlled by the caller, so the values are diagnostic information only and never
drive behaviour.

## Node.js library

The library ([clients/nodejs.md](../clients/nodejs.md)):

- always sends `User-Agent: pidgey-client-node/<VERSION>`;
- gains an optional client option `application`, a single `name/version` product of at most 100
  characters, placed before the library's own product, as in
  `<application> pidgey-client-node/<VERSION>`;
- throws `CLIENT_CONFIGURATION` for an invalid `application` value.

The option is generic, so that other applications can use it. A CLI-specific flag was rejected
for that reason.

## CLI

The CLI ([clients/cli.md](../clients/cli.md)) passes `application: 'pidgey-cli/<version>'`, so it
sends `User-Agent: pidgey-cli/<version> pidgey-client-node/<version>`.

## Python library

No behaviour change: the library ([clients/python.md](../clients/python.md)) already sends
`User-Agent: pidgey-client-python/<version>`.

## Releases and compatibility

- The Node.js library gets a minor release first; the CLI then gets a minor release that depends
  on it. The Python library needs no release for this.
- The server change does not depend on any client release and can ship first.
- Sending a version is never required, and no request is rejected or changed.
- Requests from older clients and from direct callers are logged too, as `other` with version
  `unknown`. An older Node.js library and a direct caller written in Node.js both send `node`,
  so they cannot be told apart.

## Testing

- PHPUnit: header parsing (every client type, missing, malformed, oversized, control
  characters) and sanitizing, and the line on success, send failure, rejected authentication and
  an idempotent replay.
- Jasmine: the library's `User-Agent`, the `application` option (valid and invalid), and the
  CLI's value.
- pytest: the Python library keeps sending its header, which matches the
  `pidgey-client-python/<version>` format [above](#python-library).

## Fold map

| Part / section | Destination |
| --- | --- |
| hub: Goal, Scope, Releases and compatibility, Testing | `drop` (delivery detail of epic #401) |
| hub: Log line, Where the line is written, Reading the `User-Agent` | `docs/agents/api/endpoints/sending.md` |
| hub: Node.js library | `docs/agents/clients/nodejs.md` |
| hub: CLI | `docs/agents/clients/cli.md` |
| hub: Python library | `docs/agents/clients/python.md` |
