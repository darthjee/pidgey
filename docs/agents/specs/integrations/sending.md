# Integrations: Sending (spec)

Part of the [integrations spec](../integrations.md) (**not built yet**, epic #311). It
describes only what changes on `POST /v1/messages`; everything else is as in
[api/endpoints/sending.md](../../api/endpoints/sending.md) and
[email/send-flow.md](../../email/send-flow.md).

The route, request payload, success status and body, status codes and error codes are
**unchanged**, so the change is additive on `/v1`
([openapi.md](../../api/endpoints/openapi.md#v1-is-additive-only)). The question the endpoint
answers changes from "which connection is the organization's active one?" to "which integration
does this token send through?".

## Order of checks

1. Origin check.
2. Token authentication → uniform `401`.
3. Scope `send` → `403`.
4. Payload validation.
5. The `Idempotency-Key` step, only when the header is present.
6. **Integration resolution** (below), replacing the lookup of the organization's active
   connection → `409 NO_SMTP_CONNECTION` when there is no candidate.
7. Send-time checks and SMTP transaction through the resolved connection.
8. Answer and log.

Only step 6 changes. Authentication and scopes keep their order and meaning, so resolution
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
| The selector names an unknown, unlinked or other-organization slug | **Pending decision** (#313), see [Request selector](#request-selector) |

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
  [email/send-flow.md](../../email/send-flow.md),
  [frontend/screens.md](../../frontend/screens.md), [clients.md](../../clients.md),
  [clients/nodejs.md](../../clients/nodejs.md), and the Python client spec under
  [specs/python-client/](../python-client.md);
- the public guides under `docs/guides/` (`pidgey-api/errors.md`, `pidgey-nodejs/errors.md`);
- the OpenAPI document `source/openapi/v1.json`, whose `409` description and example carry the
  organization-centric wording, and the Node types generated from it. The error-code enum and
  the type shapes do not change;
- specs and fixtures of the backend and of both clients that assert the old text.

## Send path

Unchanged. The send flow receives the resolved connection and treats it as it treats the
organization's active connection today. Every send-time check and failure applies identically,
with the same codes and messages: `SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED`,
`SMTP_PASSWORD_UNREADABLE` and the `SMTP_*` session failures
([email/failures.md](../../email/failures.md)). A send-time failure does **not** make the
endpoint try the next candidate: the pick is made once, from the integrations' state, not from
the SMTP outcome.

The SMTP connection test email is a separate, unchanged route by connection id
([admin-api.md](admin-api.md#post-smtp-connectionsidtestjson)): it needs no token link.

## Idempotency-Key

The [`Idempotency-Key` rules](../../api/endpoints/sending.md#idempotency-key) are unchanged.

- A **replay never re-resolves**: the stored answer belongs to the request that produced it and
  is returned as is, even if links, `enabled` flags or active connections changed since.
- A released key (any outcome that is not stored) leaves nothing behind, so the retry resolves
  again against the current state, as today.
- Whether the selector enters the payload fingerprint is a **Pending decision** (#313).
- The key stays scoped **per organization**. Two tokens of one organization may have different
  links, so a replay with another token returns the stored answer even if that token is not
  linked to the integration that sent the message.
  **Pending decision:** whether the key scope has to change because of this; it is unchanged
  until decided.

## Request selector

**Pending decision** (#313): how a client names the integration to send through.

Open:

- the carrier: a body field, a dedicated header or a query parameter, and its name;
- whether the selector enters the `Idempotency-Key` fingerprint;
- the status and code for a slug that is unknown, not linked to the token, or of another
  organization (it may differ from the no-candidate failure, e.g. `422`);
- the OpenAPI document and generated types, and the option names of `pidgey-client` and
  `pidgey-cli`.

Pinned:

- it names an integration by its **`slug`**;
- it **narrows** the candidates and never bypasses the enabled and active-connection filters: a
  linked integration that is not a candidate gives the
  [no-candidate failure](#no-candidate-failure);
- a slug of **another organization** answers exactly like a **non-existent** one;
- it is **optional** and additive on `/v1`: a request without it behaves as described above.

No implementation that depends on the selector starts before #313 is closed.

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
- **Integration created after the token:** never a candidate for it.
- **`Idempotency-Key` replay after the state changed:** the stored answer, without resolving.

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
  requests to today's.
