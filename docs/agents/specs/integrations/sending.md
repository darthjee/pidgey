# Integrations: Sending (spec)

Part of the [integrations spec](../integrations.md) (epic #311). **Built** (S3, #319):
[resolution](#resolution) and the [no-candidate failure](#no-candidate-failure), described as
built in [api/endpoints/sending.md](../../api/endpoints/sending.md#connection-resolution). Also
**built** (S5, #322): the [request selector](#request-selector), described as built in
[api/endpoints/sending.md](../../api/endpoints/sending.md#request-selector). It
describes only what changes on `POST /v1/messages`; everything else is as in
[api/endpoints/sending.md](../../api/endpoints/sending.md) and
[email/send-flow.md](../../email/send-flow.md).

The route, success status and body, and existing status and error codes are **unchanged**; the
request payload gains one optional field (`integration`) and the error codes gain
`UNKNOWN_INTEGRATION`, so the change is additive on `/v1`
([openapi.md](../../api/endpoints/openapi.md#v1-is-additive-only)). The question the endpoint
answers changes from "which connection is the organization's active one?" to "which integration
does this token send through?".

## Order of checks

1. Origin check.
2. Token authentication → uniform `401`.
3. Scope `send` → `403`.
4. Payload validation, including the optional [`integration` selector](#request-selector).
5. The `Idempotency-Key` step, only when the header is present.
6. **Integration resolution** (below), replacing the lookup of the organization's active
   connection → `409 NO_SMTP_CONNECTION` when there is no candidate.
7. Send-time checks and SMTP transaction through the resolved connection.
8. Answer and log.

Only step 6 changes (and the payload gains one optional field). Authentication and scopes keep their order and meaning, so resolution
happens after both: it can never widen access, and it never produces or alters a `401` or a
`403`. The [token authentication](../../api/endpoints/sending.md#token-authentication) checks
(including "the organization has at least one approved user") are unchanged.

## Resolution

```text
token -> organization                      (existing, from the token's database row)
token -> linked integrations
  keep: same organization as the token
  keep: integration enabled
  keep: integration has an active SMTP connection
  keep: the integration named by the selector, when the request carries one
        (validated at step 4, applied here)
  pick: lowest integration id
send through that integration's active SMTP connection
```

- The organization **always** comes from the token's database row, never from the request.
- The organization filter is applied even though links are only created within one
  organization, so a corrupt link can never send through another organization's connection.
- With exactly one candidate the send is unambiguous and needs no selector.
- With several candidates and no selector, the **lowest integration id** wins. The choice is
  deterministic and never depends on the row order the database happens to return.
- There is **no default integration**, per token or per organization. A token's links are fixed
  at creation, so granting access can never redirect a client's selector-less traffic.
- The resolution is **one query** over indexed joins
  ([performance and security](../integrations.md#performance-and-security)), with no extra
  round-trip.

The success body is the same. The `From:` header and the envelope sender are the
`fromAddress` of the resolved integration's active connection.

## No-candidate failure

```json
{
  "error": {
    "code": "NO_SMTP_CONNECTION",
    "message": "No SMTP connection is available for this API token"
  },
  "statusCode": 409,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

| Cause | Answer |
| --- | --- |
| Every linked integration is disabled | `409 NO_SMTP_CONNECTION` |
| No linked integration has an active SMTP connection | `409 NO_SMTP_CONNECTION` |
| Any mix of the two | `409 NO_SMTP_CONNECTION` |
| The selector names a linked integration that is disabled or has no active connection | `409 NO_SMTP_CONNECTION` |
| The selector names an unknown, unlinked or other-organization slug | `422 UNKNOWN_INTEGRATION`, see [Request selector](#request-selector) |

- **Code and status unchanged**, only the message: from
  `The organization has no active SMTP connection` to the token-centric text above. Callers
  match on the code, which stays accurate; the clients' retry policy is untouched (`409` is
  never retried).
- **`409`, not `403` or `422`:** the request is valid and the token is authorized; the current
  state prevents the send and an administrator can fix it. `403` stays reserved for a missing
  scope.
- **One code for every cause, no detail.** The body never lists the integrations considered or
  why each was excluded: no "which reason wins" rule, and no description of the
  organization's configuration. The admin UI shows integration state to the people who can fix
  it.
- **No fallback.** The send never uses an integration the token is not linked to, nor another
  connection of any kind.
- **Same place in the flow:** answered after the `Idempotency-Key` claim and before the SMTP
  transaction. It **stores nothing** (the key is released, as today).
- The token is not revoked: it sends again as soon as a linked integration is enabled and has
  an active connection.

### Where the message text changes

The slice that ships this updates the text wherever the old one appears:

- as-built docs: [api/endpoints/sending.md](../../api/endpoints/sending.md),
  [email/failures.md](../../email/failures.md),
  [api/conventions/errors.md](../../api/conventions/errors.md),
  [email/send-flow.md](../../email/send-flow.md), [clients.md](../../clients.md) and
  [clients/nodejs.md](../../clients/nodejs.md);
- the public guides under `docs/guides/` (`pidgey-api/errors.md`, `pidgey-nodejs/errors.md`);
- the OpenAPI document `source/openapi/v1.json`, whose `409` description and example carry the
  organization-centric wording, and the Node types generated from it. The error-code enum and
  the type shapes do not change;
- the backend code and tests that carry the old text. The client specs and fixtures assert only
  the code, so the generated Node types are the only client change. The
  [Python client spec](../python-client.md) mentions only the code, and
  [frontend/screens.md](../../frontend/screens.md) is reworded by S4
  ([frontend.md](frontend.md#wording-to-replace)).

## Send path

Unchanged. The send flow receives the resolved connection and treats it as it treats the
organization's active connection before this feature. Every send-time check and failure applies identically,
with the same codes and messages: `SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED`,
`SMTP_PASSWORD_UNREADABLE` and the `SMTP_*` session failures
([email/failures.md](../../email/failures.md)). A send-time failure does **not** make the
endpoint try the next candidate: the pick is made once, from the integrations' state, not from
the SMTP outcome.

The SMTP connection test email is a separate, unchanged route by connection id
([admin-api.md](admin-api.md#post-smtp-connectionsidtestjson)): it needs no token link.

## Idempotency-Key

The [`Idempotency-Key` rules](../../api/endpoints/sending.md#idempotency-key) are unchanged,
except for the selector in the fingerprint (below).

- A **replay never re-resolves**: the stored answer belongs to the request that produced it and
  is returned as is, even if links, `enabled` flags or active connections changed since.
- A released key (any outcome that is not stored) leaves nothing behind, so the retry resolves
  again against the current state, as today.
- The selector **enters the payload fingerprint, only when the request carries it**: `integration`
  is appended after `to`, `subject`, `text`, `html`. Without it the hashed JSON is exactly
  today's, so stored hashes stay valid across the deployment and no migration is needed.

  | Same key, then | Result |
  | --- | --- |
  | Same message, same `integration` | Stored answer is replayed |
  | Same message, different `integration` | `422 IDEMPOTENCY_KEY_REUSED` |
  | Selector added or removed, even if both would pick the same integration | `422 IDEMPOTENCY_KEY_REUSED` |

  **Alternatives rejected:** leaving it out of the fingerprint (a request for one integration
  could receive the stored success of a send through another); always adding
  `integration: null` (changes the hash of every selector-less request).
- The key stays scoped **per organization**. Two tokens of one organization may have different
  links, so a replay with another token returns the stored answer even if that token is not
  linked to the integration that sent the message. That is harmless: another token replays only
  with the same key and an identical payload, gets only the stored answer and sends nothing, and
  retries keep working after a token rotation. **Alternative rejected:** per-token scope (a retry
  across a rotation would send twice, and it needs a schema change).

## Request selector

How a client names the integration to send through. Decided in #313. **Built** (S5, #322).

### Carrier and name

The selector is an optional **body field** named `integration`, holding the integration `slug`:

```json
{ "to": "user@example.com", "subject": "Hello", "text": "Hi!", "integration": "billing" }
```

- It goes through the normal payload validation and appears in the OpenAPI request schema (and so
  in the generated types).
- It **narrows** the candidates and never bypasses the enabled and active-connection filters: a
  linked integration that is not a candidate gives the
  [no-candidate failure](#no-candidate-failure).
- It is **optional** and additive on `/v1`: a request without it behaves as described above.
- **Alternatives rejected:** a `Pidgey-Integration` header (own format checks, easy to lose
  through a proxy or leave out of the fingerprint, not covered by the generated body types); a
  `?integration=` query parameter (the API only uses query strings on `GET`); the name
  `integrationSlug` (`integration` is short and not confused with the admin API's numeric
  `integrationId`).

### Unknown or non-permitted slug

A slug that does not exist, belongs to the organization but is not linked to the token, or
belongs to another organization gets one **identical** answer:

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

- A linked integration that is disabled or has no active connection keeps answering
  `409 NO_SMTP_CONNECTION`.
- Answered at integration resolution: after authentication, scope, payload validation and the
  `Idempotency-Key` claim. It **stores nothing** and the key is released.
- **No fallback** to another integration, and the clients never retry it.
- A successful send stays at **one query**. Telling `422` from `409` needs at most one extra
  lookup, on the failure path only and limited to the token's own links.
- **No oracle:** a token cannot learn which slugs exist outside its own links, even inside its
  organization. The three causes follow the same code path, so neither the body nor the work done
  differs.
- **Alternatives rejected:** the same `409 NO_SMTP_CONNECTION` (a typo would look like an outage);
  `400 VALIDATION_FAILED` (the answer depends on database state, not on the payload's shape).

### Edge cases of the value

| `integration` value | Answer |
| --- | --- |
| Absent or `null` | No selector (as every optional field); not part of the fingerprint |
| `""` | `400 VALIDATION_FAILED`, `integration should not be empty` |
| Not a string | `400 VALIDATION_FAILED`, `integration must be a string` |
| Over 64 characters | `400 VALIDATION_FAILED`, `integration must be shorter than or equal to 64 characters` |
| Any character outside `a`-`z`, `0`-`9`, `-` (upper case, spaces and a trailing newline included) | `400 VALIDATION_FAILED`, `integration must contain only lowercase letters, digits and hyphens` |
| Well-formed, not linked to the token | `422 UNKNOWN_INTEGRATION` |

- `""` is rejected, unlike an empty `text`/`html`: treating it as absent would send from another
  integration when a script passes an unset variable (`--integration "$SLUG"`).
- The value is never trimmed or lowercased.
- Its errors are listed last in `details`, after `text or html is required`.
- The format message is the one of the admin API's slug rule, so the two are consistent.
- The error message never echoes the submitted slug.
- The server check must reject a trailing newline (PCRE `$` alone allows one).

### Silently ignored selector

A server without selector support (before the slice that ships it, or after a rollback), a
misspelled field name and an older `pidgey-client` all drop the selector and send through the
lowest-id candidate.

- This is **documented**: the selector requires a server and a client that support it, and the
  client changelog states the minimum server version.
- The `200` body stays unchanged, as the epic defines.
- **Alternatives rejected:** echoing the integration used in the `200` body (it only detects the
  problem after the email is sent); rejecting unknown fields on this route (breaks callers that
  send extra fields today, against `/v1` being additive-only).

### OpenAPI and clients

The name is `integration` everywhere; no new defaults or environment variables.

- **OpenAPI** (`source/openapi/v1.json`): `SendMessageRequest` gets an optional string property
  `integration` with pattern `^[a-z0-9-]{1,64}$`; `UNKNOWN_INTEGRATION` is added to the error
  codes and to the `422` response, next to `IDEMPOTENCY_KEY_REUSED`. Both are additive. The Node
  types are regenerated.
- **`pidgey-client`:** a field of the message, `send({ to, subject, text, integration: 'billing' })`,
  added to `MESSAGE_FIELDS`. Omitted, the request is byte-identical to today's. Not validated by
  the library (the API is the only validator). No constructor default.
- **`pidgey-cli`:** an `--integration <slug>` flag passed through to the message. **No
  `PIDGEY_INTEGRATION` variable**: the selector chooses the sender of one message, and a leftover
  variable would silently change it.
- **Releases:** a patch-level change of both packages, released later (a new field or flag is not
  breaking on `0.x`); the CLI requires the new library version; both changelogs state the server
  floor by feature (#322).
- **Alternatives rejected:** `send(message, { integration })` (the selector is part of the body,
  unlike `idempotencyKey`); a constructor or environment default (linking a token to a single
  integration already gives that; it can be added later without breaking).
- The Python client is out of scope here (#315); it does not block its first release.

### Where the text changes

The slice that shipped the selector (S5) updated, alongside the code:

- as-built docs: [api/endpoints/sending.md](../../api/endpoints/sending.md) (field, `422`),
  [api/conventions/errors.md](../../api/conventions/errors.md) (`UNKNOWN_INTEGRATION`),
  [api/endpoints/openapi.md](../../api/endpoints/openapi.md),
  [email/send-flow.md](../../email/send-flow.md), [clients/nodejs.md](../../clients/nodejs.md)
  and [clients/cli.md](../../clients/cli.md);
- the public guides under `docs/guides/`;
- the OpenAPI document `source/openapi/v1.json` and the Node types generated from it.

## System emails

The password recovery email, specified in
[api/endpoints/auth/recovery.md](../../api/endpoints/auth/recovery.md#recovery-email), is sent
through "the active SMTP connection of the system organization". Once the single-active rule is
per integration, an organization can have several active connections, so that sentence no
longer names one. It is not sent on behalf of an API token, so the resolution above does not
apply to it.

**Pending decision:** which connection sends system emails. It is related to the pending setup
flow of [organizations/bootstrap.md](../../organizations/bootstrap.md#pending-decisions), which
defines the system organization.

## Edge cases

- **Two candidates, no selector:** the lowest id, always; never random, never last used, never
  the most recently created.
- **Token linked to integrations `2` and `5`, with `2` disabled or without an active
  connection:** selector-less sends go through `5` meanwhile and return to `2` once it is a
  candidate again. This is intended: the token returns to its first choice and no new
  permission is involved.
- **Integration disabled, or its connection deactivated or deleted, during a send:** the send
  uses the connection snapshot read at resolution and completes, as with a connection deleted
  mid-send today; the next request sees the new state.
- **Every linked integration unusable:** the no-candidate failure; the token is not revoked.
- **Organization has other usable integrations the token is not linked to:** irrelevant; the
  answer is still the no-candidate failure.
- **`Idempotency-Key` replay after the state changed:** the stored answer, without resolving.
- **Selector naming a slug that was deleted:** `422 UNKNOWN_INTEGRATION`. If the slug is later
  reused, old tokens are not linked to the new integration, so they still get `422`.
- **Server rollback, then a retry of a selector request with the same key:** the hash differs, so
  `422 IDEMPOTENCY_KEY_REUSED`; nothing is sent twice.
- **Selector on a server or client without support:** silently ignored, see
  [Silently ignored selector](#silently-ignored-selector).

## Testable rules

The implementation must cover at least:

- resolution keeps only linked, same-organization, enabled integrations with an active
  connection, and picks the lowest id;
- determinism: repeated resolution over shuffled rows picks the same integration;
- a link row pointing at another organization's integration (inserted directly in the test
  database) is never used;
- a send through a linked integration that is not the lowest-id one of the organization uses
  that integration's `fromAddress`, observed against Mailpit;
- every no-candidate cause answers `409 NO_SMTP_CONNECTION` with the new message and stores no
  idempotency answer;
- no fallback to an unlinked integration;
- `401` and `403` behaviour is unchanged by resolution, including a token whose organization
  loses its last approved user;
- `SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED` and `SMTP_PASSWORD_UNREADABLE` are
  unchanged on an integration other than `default`;
- an idempotency replay returns the stored answer without resolving again;
- for a token with a single candidate, `pidgey-client` and `pidgey-cli` send byte-identical
  requests to today's;
- every row of the [edge cases of the value](#edge-cases-of-the-value) table;
- the selector picks a linked integration that is not the lowest id, and the message carries its
  `fromAddress` (Mailpit);
- non-existent, unlinked and other-organization slugs answer identically apart from `timestamp`;
- a linked but disabled or connectionless integration answers `409 NO_SMTP_CONNECTION`;
- `422 UNKNOWN_INTEGRATION` and `409` store no idempotency answer;
- every row of the idempotency table, and a selector-less request keeps today's hash;
- `401` and `403` are unaffected by the selector;
- the clients send `integration` only when given (otherwise byte-identical requests), do not
  retry `UNKNOWN_INTEGRATION`, and the CLI forwards `--integration ''` as given;
- the OpenAPI additive-only check passes and the regenerated types include the field.
