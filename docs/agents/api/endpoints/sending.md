# Sending Endpoints

## Relation to the conventions

The public sending API keeps its **own `/v1` contract**. These are documented exceptions to
[conventions.md](../conventions.md):

| Convention | `POST /v1/messages` |
| --- | --- |
| Root-relative `*.json` path, no prefix | `/v1` prefix, **no `.json` suffix** ([format.md](../conventions/format.md#paths)); the only `/v1` path with the suffix is the public [`/v1/openapi.json`](openapi.md) |
| Cookie session through the gate | **Bearer API token** with scope `send` ([authentication/api-tokens.md](../authentication/api-tokens.md)); no gate, no admin check |
| `201` default for `POST` | Success **`200`** |

The contract of this endpoint is also published as the OpenAPI document served at
[`GET /v1/openapi.json`](openapi.md). `/v1` is **additive-only** (see
[openapi.md](openapi.md#v1-is-additive-only)): a change here is made in the same change set
as the document, and a breaking change needs a `/v2`.

What it shares with every other endpoint:

- the **error envelope** and codes of [conventions/errors.md](../conventions/errors.md),
  including `400 VALIDATION_FAILED` with `details` and the `SMTP_*` codes with `error.smtp`;
- **`camelCase`** field names (the payload fields `to`, `subject`, `text`, `html` and
  `integration` already are);
- the **origin check** ([conventions/origin-check.md](../conventions/origin-check.md)): server
  callers send no `Origin` and pass it; browser callers from another origin are rejected by
  design.

## `POST /v1/messages`

Auth: `Authorization: Bearer <token>`, scope `send`.

Request:

```json
{ "to": "user@example.com", "subject": "Hello", "text": "Hi!", "html": "<p>Hi!</p>", "integration": "billing" }
```

Payload rules (fields, required ones, multipart building) are in
[email/message-scope.md](../../email/message-scope.md). An empty-string `text` or `html`
counts as **not sent**; when neither is sent the answer is `400 VALIDATION_FAILED` with the
detail `text or html is required`. The `From:` header and envelope sender
are the `fromAddress` of the connection picked by
[connection resolution](#connection-resolution), never taken from the request. The optional
`integration` field is the [request selector](#request-selector).

### Request selector

`integration` is an optional body field holding the
[slug](../../organizations/data-model/integrations.md) of the integration to send through. It
lets one token with several links choose the sender of each message. It is never required: a
request without it behaves as in [connection resolution](#connection-resolution).

| Property | Type | Required | Rule |
| --- | --- | --- | --- |
| `integration` | string | no | `^[a-z0-9-]{1,64}$`; never trimmed or lowercased |

| `integration` value | Answer |
| --- | --- |
| Absent or `null` | No selector; not part of the [idempotency fingerprint](#idempotency-key) |
| `""` | `400 VALIDATION_FAILED`, `integration should not be empty` |
| Not a string | `400 VALIDATION_FAILED`, `integration must be a string` |
| Over 64 characters | `400 VALIDATION_FAILED`, `integration must be shorter than or equal to 64 characters` |
| Any character outside `a`-`z`, `0`-`9`, `-` (upper case, spaces and a trailing newline included) | `400 VALIDATION_FAILED`, `integration must contain only lowercase letters, digits and hyphens` |
| Well-formed, not linked to the token (it does not exist, is not linked, or belongs to another organization) | `422 UNKNOWN_INTEGRATION` |
| Linked, but disabled or without an active connection | `409 NO_SMTP_CONNECTION` |

- These validation errors come **last** in `details`, after `text or html is required`.
- `""` is rejected, unlike an empty `text` or `html`: treating it as absent would send through
  another integration when a script passes an unset variable.

The `422` body is:

```json
{
  "error": {
    "code": "UNKNOWN_INTEGRATION",
    "message": "No integration with this slug is available to this API token"
  },
  "statusCode": 422,
  "timestamp": "2026-12-08T12:00:00.000Z"
}
```

- **Order of checks:** answered at connection resolution, so after authentication, the scope
  check, payload validation and the `Idempotency-Key` claim. It **stores nothing**: the key is
  released.
- **No oracle:** the three causes (unknown, unlinked, other organization) share the same body
  and the same work, so a token cannot learn which slugs exist outside its own links, even
  inside its organization. Only the token's own links are looked up, and the submitted slug is
  never echoed.
- **No fallback:** the message is never sent through another integration.
- A disabled or connectionless **linked** integration answers `409` rather than `422`, so a
  typo is not mistaken for an outage, nor an outage for a typo. `400` was not used for an
  unknown slug because the answer depends on stored state, not on the payload's shape.

**Silently ignored selector.** A server without selector support (older than this field, or
after a rollback), a misspelled field name and an older `pidgey-client` all drop the selector
and send through the lowest-id candidate, with the usual `200`. The selector needs a server and
a client that support it. Unknown fields are not rejected (`/v1` is additive-only), and the
`200` body does not name the integration used.

### Size limits

- **Body:** at most **1 MiB** for the whole request, a limit shared by every route and
  enforced by the body parser
  ([request-handler/request-response/request.md](../../request-handler/request-response/request.md#json-body)).
  A larger body answers `413 HTTP_413` (`Content Too Large`) when the body is read (after the guards, before validation).
- **`subject`:** at most **255 characters** (UTF-8 characters, not bytes); a longer subject
  answers `400 VALIDATION_FAILED` with `subject must be shorter than or equal to 255 characters`.
- **`text` / `html`:** no field-level cap; they are bounded only by the 1 MiB body limit. A
  message that fits the body limit but is too large for the SMTP server still fails at the
  server (`552`, answered as `502 SMTP_REJECTED`, see [email/failures.md](../../email/failures.md)).

Why: the `subject` cap keeps the header well inside RFC 5322's line limits (see
[email/message-scope.md](../../email/message-scope.md#headers)); the body limit is the single
bound on the rest of the payload.

Steps: the synchronous [send flow](../../email/send-flow.md) — origin check, token
authentication (below), scope check, payload validation, the
[`Idempotency-Key` step](#idempotency-key) (only when the header is present),
[connection resolution](#connection-resolution), SMTP transaction, answer, log.

Success **`200`**:

```json
{ "status": "sent", "smtp": { "code": 250, "message": "OK: queued as ..." } }
```

`smtp` is the SMTP server's final reply. The test email of an SMTP connection answers the
same shape (with `201`, see
[pidgey-admin/smtp-connections.md](pidgey-admin/smtp-connections.md#post-smtp-connectionsidtestjson)).

### Connection resolution

The **API token** decides which sender a request reaches. A candidate is an
[integration](../../organizations/data-model/integrations.md) that is:

- linked to the token
  ([`api_token_integrations`](../../organizations/data-model/api-token-integrations.md));
- of the token's organization, as read from the token's database row, never from the request;
- **enabled**;
- holding an **active** SMTP connection;
- named by the [request selector](#request-selector), when the request carries one. The
  selector only narrows the candidates: it never bypasses the other conditions.

The message goes through the active connection of the candidate with the **lowest integration
id**, picked by one query. With no candidate the answer is `409 NO_SMTP_CONNECTION` with
`No SMTP connection is available for this API token`, except that a selector naming a slug that
is not linked to the token answers [`422 UNKNOWN_INTEGRATION`](#request-selector). Telling the
two apart takes one extra lookup, made only when a request with a selector found no candidate:
a successful send stays at one query.

- **No fallback and no default integration:** an integration the token is not linked to is
  never used, even when it is the only usable one of the organization. A token with no link has
  no candidate. A fallback would send from a sender the token was not granted; and since links
  are [immutable](pidgey-admin/api-tokens.md#immutable-links) and there is no default, granting
  access can never redirect a client's selector-less traffic.
- **No detail:** the `409` body is the same for every cause and never lists integrations or why each
  was excluded.
- **Picked once:** a send-time or SMTP failure does not make the endpoint try the next
  candidate.
- Resolution runs after authentication and the scope check, so it never produces or changes a
  `401` or a `403`.

The organization filter is applied even though links are only created within one organization,
so a corrupt link can never send through another organization's connection.

An organization that never added to its
[`default` integration](../../organizations/data-model/integrations.md#the-default-integration)
has a single candidate at most, so each of its tokens sends through that integration's active
connection.

### Idempotency-Key

Optional request header that lets a caller retry after losing the response without sending
the message twice. Without the header the endpoint behaves as before and touches no
idempotency storage.

- **Format:** 1 to 255 characters, each printable ASCII (`0x21`-`0x7E`); a UUID fits. A
  present but empty, over-long or otherwise invalid value answers `400 VALIDATION_FAILED`
  with `details: ["Idempotency-Key must be 1 to 255 printable ASCII characters"]`.
- **Scope:** per **organization**, not per token: a retry with another token of the same
  organization finds the stored answer, and organizations never see each other's keys.
- **TTL:** **24 hours** (`86400` seconds) from the first request; an expired row is treated
  as absent. Expired rows are cleaned lazily (see [email/send-flow.md](../../email/send-flow.md#idempotency-key-step)).
- **Replay:** the response of a replay carries **`Idempotent-Replayed: true`** (never sent on
  a non-replayed answer). The stored `response_status` and `response_body` are replayed
  **verbatim**, including the original `timestamp` of an error envelope.

Flow, after payload validation and only when the header is present:

1. Invalid key: `400 VALIDATION_FAILED`.
2. Look up the key of the organization, ignoring an expired row:
   - different payload hash (any state): `422 IDEMPOTENCY_KEY_REUSED`;
   - `completed`: replay the stored answer with `Idempotent-Replayed: true`; no send and no
     `smtp-send-attempt` log line (a replay never resolves a connection again, so it is
     independent of the current links, integrations and connections);
   - `in_flight` with the lease (**5 minutes**) in the future:
     `409 IDEMPOTENCY_KEY_IN_USE`;
   - `in_flight` with the lease passed: completed as the stored `504 SMTP_TIMEOUT` envelope
     (delivery unknown), then replayed;
   - absent or expired: reserved as `in_flight` (deleting at most **100** expired rows of the
     organization), and the request continues.
3. Connection resolution, send-time checks and SMTP transaction as without a key. A replay
   or conflict of step 2 never evaluates the selector against the token's links.
4. **Store** (the row becomes `completed`) when the answer is `200`, `504 SMTP_TIMEOUT`,
   `502 SMTP_PROTOCOL_ERROR`, or a `500 INTERNAL_ERROR` raised after the SMTP transaction
   started. **Release** (the row is deleted, so a retry with the same key really sends) on
   every other answer: `422 UNKNOWN_INTEGRATION`, the connection `409`s (`NO_SMTP_CONNECTION`,
   `SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED`, `SMTP_PASSWORD_UNREADABLE`) and
   `SMTP_CONNECTION_FAILED`, `SMTP_TEMPORARY_FAILURE`, `SMTP_REJECTED`, `SMTP_AUTH_FAILED`,
   `SMTP_TLS_FAILED`.

A concurrent request that wins the reservation race makes the loser re-read the row and
apply step 2.

What counts as "the SMTP transaction started": the send flow was entered and the answer is not
a send-time check refusal. So a send-time `409` (`SMTP_INSECURE_CREDENTIALS`,
`SMTP_HOST_NOT_ALLOWED`, `SMTP_PASSWORD_UNREADABLE`) is released, while an unexpected exception
raised inside the send flow is answered and stored as `500 INTERNAL_ERROR`, because delivery
cannot be ruled out. The error answers of a reserved key are rendered by the handler itself,
so the stored body is exactly the body sent.

**Payload fingerprint.** "Different payload" compares a hash of `to`, `subject`, `text` and
`html`, plus `integration` **only when the request carries a selector**. A request without one
hashes as it did before the selector existed, so keys stored earlier still replay.

| Same key, then | Result |
| --- | --- |
| Same message, same `integration` | The stored answer is replayed |
| Same message, another `integration` | `422 IDEMPOTENCY_KEY_REUSED` |
| Selector added or removed, even if both would pick the same integration | `422 IDEMPOTENCY_KEY_REUSED` |

The scope stays per organization: another token replaying the same key and payload gets the
stored answer even if it is not linked to the integration that sent, and nothing is sent.

Errors answered before the key step (`400` for the payload, `401`, `403`, `413`, `415`) never
touch the stored keys.

**Limit:** the key removes duplicates caused between the caller and Pidgey only. A
`504 SMTP_TIMEOUT` or `502 SMTP_PROTOCOL_ERROR` leaves Pidgey itself unsure of delivery; SMTP
has no idempotency, so such a stored result is replayed, never re-sent.

Why per organization, and why the message content is never stored (only a hash of the
normalized payload, to detect a reused key): see
[email/send-flow.md](../../email/send-flow.md#idempotency-key-step).

### Token authentication

The token is accepted only when all of these hold (see
[authentication/api-tokens.md](../authentication/api-tokens.md#checks)):

1. the `Authorization` header carries a well-formed Bearer token;
2. its SHA-256 matches a row of `api_tokens`;
3. the token is not revoked (`revoked_at IS NULL`);
4. the token's organization has **at least one `approved` user**.

Any failure answers the **same** `401 UNAUTHORIZED` (same status, code and message as a
revoked token), so a caller cannot tell why the token was refused.

- **Organization without an approved user:** when every user of the token's organization is
  `pending` or `denied`, its tokens are refused. **No data changes** (`revoked_at` stays
  unset), so the tokens work again as soon as a user of the organization is approved (or a
  future reinstatement happens). This settles the "denied user vs API tokens" decision of
  [organizations/entities.md](../../organizations/entities.md#user-status-lifecycle).
- `last_used_at` is updated on a successful authentication, including when the scope check
  then answers `403`; it is never updated for a `401`.
- An `access_token` cookie is ignored on `/v1`.

Then a valid token lacking scope `send` answers `403 FORBIDDEN`.

### Errors

| Case | Answer |
| --- | --- |
| Cross-site browser request | `403 FORBIDDEN` — `Cross-site request rejected` |
| Missing, malformed, unknown or revoked token, or organization with no approved user | `401 UNAUTHORIZED` |
| Token without scope `send` | `403 FORBIDDEN` |
| Malformed JSON or a body that is not a JSON object | `400 BAD_REQUEST` — `Bad Request` |
| Body over 1 MiB | `413 HTTP_413` — `Content Too Large` |
| `Content-Type` is not `application/json` | `415 HTTP_415` — `Unsupported Media Type` |
| Invalid payload (including a `subject` over 255 characters) | `400 VALIDATION_FAILED` |
| Invalid `Idempotency-Key` (empty, over 255 characters or a non-printable-ASCII character) | `400 VALIDATION_FAILED` — `details: ["Idempotency-Key must be 1 to 255 printable ASCII characters"]` |
| `Idempotency-Key` already used with a different payload | `422 IDEMPOTENCY_KEY_REUSED` — `Idempotency-Key was already used with a different payload` |
| `Idempotency-Key` of a request still in progress | `409 IDEMPOTENCY_KEY_IN_USE` — `A request with this Idempotency-Key is still in progress` |
| [`integration`](#request-selector) names a slug not linked to the token | `422 UNKNOWN_INTEGRATION` — `No integration with this slug is available to this API token` |
| No [candidate integration](#connection-resolution) for the token, or for the linked integration the selector names | `409 NO_SMTP_CONNECTION` — `No SMTP connection is available for this API token` |
| Active connection with credentials and `encryption: none` | `409 SMTP_INSECURE_CREDENTIALS` |
| Active connection's `host` resolves to a denied address (`SMTP_ALLOW_PRIVATE_HOSTS=false`) | `409 SMTP_HOST_NOT_ALLOWED` — `The SMTP host resolves to an address that is not allowed` ([email/send-flow.md](../../email/send-flow.md#host-check)) |
| Stored password cannot be decrypted | `409 SMTP_PASSWORD_UNREADABLE` |
| SMTP failure | `502` / `503` / `504` with the `SMTP_*` code and, when available, `error.smtp` ([email/failures.md](../../email/failures.md)) |
| Unexpected error | `500 INTERNAL_ERROR` |

### Send-request log line

Every `POST /v1/messages` request, successful or not, writes one `info` record with the message
`send-request`, so that a failure in the logs can be tied to a client type and version:

```text
pidgey.INFO: send-request {"client":"node","clientVersion":"0.3.0","userAgent":"pidgey-client-node/0.3.0","status":409,"code":"NO_SMTP_CONNECTION","organizationId":1,"apiTokenId":2} []
```

The context holds these keys, in this order, all of them always present:

| Key | Value | `null` when |
| --- | --- | --- |
| `client` | `cli`, `node`, `python` or `other` | never |
| `clientVersion` | The version, or the string `unknown` | never |
| `userAgent` | The `User-Agent`, [sanitized and cut](#reading-the-user-agent); `""` when sent empty | the header is missing |
| `status` | The HTTP status of the response | never |
| `code` | The `error.code` of the response body | the status is below `400` |
| `organizationId` | The organization of the API token | no token was authenticated |
| `apiTokenId` | The id of the API token | no token was authenticated |

**When it is written.** Only for requests that match the `POST /v1/messages` route, once the
response is final
([front-controller.md](../../request-handler/front-controller.md#send-request-line)).

- Included: send failures, rejected authentication, unexpected errors and
  [idempotent replays](#idempotency-key) (`code` is read from the response body, so a replayed
  error is covered).
- Both ids are `null` for a `401` and for the origin-check `403`, which is answered before
  authentication. A missing-scope `403` has both, since authentication succeeded.
- No line for CORS preflights, other methods, other paths (a path the router does not match, such
  as one with a trailing slash, included) or the invalid-configuration `500`.
- A PHP fatal error (memory or execution-time limit) produces no line.
- A `LOG_LEVEL` above `info` suppresses the line.
- A failure to build or write the line is swallowed and never changes the response.

The line never carries the token, the recipient or any message content taken from the request
by the server. A secret that a caller puts in `User-Agent` is logged, as in the web server's
access log. It costs one log line per request, unauthenticated ones included, and no extra
database query.

#### Reading the `User-Agent`

The header is **diagnostic information only**: the caller controls it, so it never drives
behaviour and no request is rejected or changed because of it.

It is read as received, split on spaces into `name/version` products (each split at its first
`/`; empty parts from repeated spaces are ignored). Names are case-sensitive. The first name of
this list that is present decides the type, whatever its position in the header:

| Precedence | Product name | `client` |
| --- | --- | --- |
| 1 | `pidgey-cli` | `cli` |
| 2 | `pidgey-client-node` | `node` |
| 3 | `pidgey-client-python` | `python` |
| 4 | none of the above | `other` |

- `clientVersion` is the version of the product that decided the type; for `other` it is
  `unknown`. If a name repeats, its first occurrence counts.
- A version is valid when it starts with `N.N.N`, uses only letters, digits, `.`, `+` and `-`,
  and has at most 32 characters. Otherwise, or for a bare name, it is `unknown` and the type is
  kept.
- A missing or empty header is `other` with version `unknown`.
- With both `pidgey-cli` and `pidgey-client-node`, the type is `cli` and the version is the
  CLI's; the logged `userAgent` still shows the library version.
- The logged `userAgent` has every byte outside printable ASCII replaced with `?` and is cut to
  200 characters. Parsing happens before the cut, so a known product past it still counts.

> Folded from spec `docs/agents/specs/client-version-logging.md` by #404.

## Edge cases

- The organization's only user is `pending` or `denied` → `401` with a token that is not
  revoked; approving the user makes the same token work again.
- No linked integration of the token's organization is usable (each one is disabled or has no
  active connection, for example after the active connection was
  [deleted](pidgey-admin/smtp-connections.md#delete-smtp-connectionsidjson) or deactivated), or
  the token has no link → `409 NO_SMTP_CONNECTION`. The token is not revoked: it sends again
  as soon as a linked integration is enabled and has an active connection.
- An integration disabled, or its connection deactivated or deleted, **during** a send → the
  send uses the connection read at resolution and completes; the next request sees the new
  state.
- A selector naming a deleted integration → `422 UNKNOWN_INTEGRATION`. If the slug is later
  reused, older tokens are not linked to the new integration, so they still get `422`.
- A server rolled back to a version without the selector ignores the field, so a retry of a
  selector request with the same `Idempotency-Key` finds a different hash and answers
  `422 IDEMPOTENCY_KEY_REUSED`; nothing is sent twice.

## Testable rules

The implementation must cover at least:

- `200` with the `{ status, smtp }` body on success;
- `401` for missing, unknown and revoked tokens and for tokens of an organization without an
  approved user, all with the same body; no `revoked_at` change in the last case;
- `403` for a token without scope `send`;
- a `subject` of exactly 255 characters is accepted and one of 256 characters answers
  `400 VALIDATION_FAILED`; a body over 1 MiB answers `413 HTTP_413`;
- the [send-request log line](#send-request-log-line): success, send failure, rejected
  authentication, missing scope, origin-check `403`, unexpected `500` and idempotent replay; no
  line for a preflight, another method or another path; a failing logger leaves the response
  unchanged; every row of the client type table, invalid versions, sanitizing and truncation;
- the error envelope on every failure, including `409 NO_SMTP_CONNECTION` and the `SMTP_*`
  codes;
- [connection resolution](#connection-resolution): only linked, same-organization, enabled
  integrations with an active connection are used, the lowest id wins, there is no fallback to
  an unlinked integration, and every no-candidate cause answers the same
  `409 NO_SMTP_CONNECTION`;
- the [request selector](#request-selector): every row of its value table; it picks a linked
  integration that is not the lowest id; unknown, unlinked and other-organization slugs answer
  identically apart from `timestamp`; a linked disabled or connectionless integration answers
  `409`; `422` and `409` store nothing; every row of the fingerprint table, and a request
  without a selector keeps its hash;
- idempotency (see [Idempotency-Key](#idempotency-key)):
  - no header: no stored row;
  - store and replay: the repeat answers the stored answer with `Idempotent-Replayed: true`
    and makes no SMTP call;
  - the same key with a different payload answers `422 IDEMPOTENCY_KEY_REUSED`;
  - `in_flight` within the lease answers `409 IDEMPOTENCY_KEY_IN_USE`; past the lease it is
    completed as the stored `504 SMTP_TIMEOUT` and replayed;
  - a releasing outcome (e.g. `503 SMTP_TEMPORARY_FAILURE`) deletes the row, so the retry
    sends;
  - `SMTP_TIMEOUT` and `SMTP_PROTOCOL_ERROR` are stored and replayed;
  - invalid keys (empty, 256 characters, a non-printable character) answer
    `400 VALIDATION_FAILED`;
  - the same key in two organizations sends twice;
  - an expired key sends again;
  - the lazy cleanup deletes at most the bounded batch (100 rows);
  - a `409 NO_SMTP_CONNECTION` answered before the SMTP transaction stores nothing;
  - a replay still answers, without resolving again, after the links, the integration state or
    the active connection changed;
  - `bin/check-config` rejects `SMTP_TOTAL_TIMEOUT=300`.

## Pending decisions

Rate limits and CORS for browser clients are tracked in
[api/pending.md](../pending.md). Idempotency is decided: see
[Idempotency-Key](#idempotency-key).
