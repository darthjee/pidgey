## Problem

Under epic #311 an API token can be linked to several integrations of its organization. A request without a selector uses the first candidate by integration id among the token's links. Clients need a way to name a specific integration — by its immutable `slug` — in `POST /v1/messages`, and that wire contract is the only decision the epic left open.

## Questions to settle

- **Carrier.** Body field, dedicated header, or query parameter, and its name.
- **Idempotency.** Whether the selector enters the `Idempotency-Key` payload fingerprint (same key, different selector → `422 IDEMPOTENCY_KEY_REUSED` or not).
- **Unknown / non-permitted selector.** The answer for a slug that is unknown, exists but is not linked to the token, or belongs to another organization. Pinned constraint from the epic: a foreign slug must answer exactly like a non-existent one (no oracle). Whether it is `422`/`400` or the same `409 NO_SMTP_CONNECTION` as the no-candidate case.
- **Linked but not a candidate.** Already pinned by the epic: a selector naming a linked integration that is disabled or has no active connection answers `409 NO_SMTP_CONNECTION` — the selector narrows, it never bypasses the enabled/active filters.
- **OpenAPI and clients.** The OpenAPI change (`/v1` is additive-only; the selector must be optional), the regenerated `pidgey-client` types, and the option name in `pidgey-client` and `pidgey-cli` (flag and env fallback, if any).

## Expected

- A written decision for each question above, folded into the `docs/agents/specs/integrations` spec (sending part).
- Requests without a selector keep behaving exactly as the epic defines (first candidate by id).

## Context

Parent epic: #311. Follows `docs/agents/issue-enhancement.md`. Likely agents: architect, security, nodejs, cli.

## Decisions

### Carrier and name

- The selector is an optional **body field** named `integration`, holding the integration `slug`:

  ```json
  { "to": "user@example.com", "subject": "Hello", "text": "Hi!", "integration": "billing" }
  ```

- It goes through the normal payload validation and appears in the OpenAPI request schema (and so in the generated types).
- `pidgey-client` sends a fixed list of message fields, so `integration` must be added to it.
- **Rejected:** a `Pidgey-Integration` header (own format checks, easy to lose through a proxy or leave out of the fingerprint, not covered by the generated body types); a `?integration=` query parameter (the API only uses query strings on `GET`); the name `integrationSlug` (`integration` is short and not confused with the admin API's numeric `integrationId`).

### Silently ignored selector

A server without selector support (before the slice that ships it, or after a rollback), a misspelled field name and an older `pidgey-client` all drop the selector and send through the lowest-id candidate.

- This is **documented**: the selector requires a server and a client that support it, and the client changelog states the minimum server version.
- The `200` body stays unchanged, as the epic defines.
- **Rejected:** echoing the integration used in the `200` body (it only detects the problem after the email is sent); rejecting unknown fields on this route (breaks callers that send extra fields today, against `/v1` being additive-only).

### Unknown or non-permitted slug

A slug that does not exist, belongs to the organization but is not linked to the token, or belongs to another organization gets one **identical** answer:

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

- A linked integration that is disabled or has no active connection keeps answering `409 NO_SMTP_CONNECTION`, as the epic pins.
- Answered at integration resolution: after authentication, scope, payload validation and the `Idempotency-Key` claim. Nothing is stored and the key is released.
- No fallback to another integration.
- The clients never retry it.
- A successful send stays at one query. Telling `422` from `409` needs at most one extra lookup, on the failure path only and limited to the token's own links.
- No oracle: a token cannot learn which slugs exist outside its own links, even inside its organization.
- **Rejected:** the same `409 NO_SMTP_CONNECTION` (a typo would look like an outage); `400 VALIDATION_FAILED` (the answer depends on database state, not on the payload's shape).

### Idempotency

- The selector **enters the payload fingerprint, only when the request carries it**: `integration` is appended after `to`, `subject`, `text`, `html`. Without it the hashed JSON is exactly today's, so stored hashes stay valid across the deployment and no migration is needed.

| Same key, then | Result |
| --- | --- |
| Same message, same `integration` | Stored answer is replayed |
| Same message, different `integration` | `422 IDEMPOTENCY_KEY_REUSED` |
| Selector added or removed, even if both would pick the same integration | `422 IDEMPOTENCY_KEY_REUSED` |

- **Rejected:** leaving it out (a request for one integration could receive the stored success of a send through another); always adding `integration: null` (changes the hash of every selector-less request).
- **Key scope stays per organization**, which closes the related pending decision in the spec's sending part. Another token of the organization replays only with the same key and identical payload, gets only the stored answer and sends nothing, and retries keep working after a token rotation. **Rejected:** per-token scope (a retry across a rotation would send twice; needs a schema change).

### OpenAPI and clients

The name is `integration` everywhere; no new defaults or environment variables.

- **OpenAPI** (`source/openapi/v1.json`): `SendMessageRequest` gets an optional string property `integration` with pattern `^[a-z0-9-]{1,64}$`; `UNKNOWN_INTEGRATION` is added to the error codes and to the `422` response, next to `IDEMPOTENCY_KEY_REUSED`. Both are additive. The Node types are regenerated.
- **`pidgey-client`:** a field of the message, `send({ to, subject, text, integration: 'billing' })`, added to `MESSAGE_FIELDS`. Omitted, the request is byte-identical to today's. Not validated by the library (the API is the only validator). No constructor default.
- **`pidgey-cli`:** an `--integration <slug>` flag passed through to the message. **No `PIDGEY_INTEGRATION` variable**: the selector chooses the sender of one message, and a leftover variable would silently change it.
- **Releases:** a minor version of both packages; the CLI requires the new library version; both changelogs state the minimum server version.
- **Rejected:** `send(message, { integration })` (the selector is part of the body, unlike `idempotencyKey`); a constructor or environment default (linking a token to a single integration already gives that; can be added later without breaking).

### Edge cases

| `integration` value | Answer |
| --- | --- |
| Absent or `null` | No selector (as every optional field); not part of the fingerprint |
| `""` | `400 VALIDATION_FAILED`, `integration should not be empty` |
| Not a string | `400 VALIDATION_FAILED`, `integration must be a string` |
| Over 64 characters | `400 VALIDATION_FAILED`, `integration must be shorter than or equal to 64 characters` |
| Any character outside `a`–`z`, `0`–`9`, `-` (upper case, spaces and a trailing newline included) | `400 VALIDATION_FAILED`, `integration may contain only a-z, 0-9 and -` |
| Well-formed, not linked to the token | `422 UNKNOWN_INTEGRATION` |

- `""` is rejected, unlike an empty `text`/`html`: treating it as absent would send from another integration when a script passes an unset variable (`--integration "$SLUG"`).
- The value is never trimmed or lowercased.
- Its errors are listed last in `details`, after `text or html is required`.
- A deleted integration's slug answers `422`. If the slug is later reused, old tokens are not linked to the new integration, so they still get `422`.
- A replay under an `Idempotency-Key` still returns the stored answer without resolving.
- After a server rollback, retrying a selector request with the same key finds a different hash and answers `422 IDEMPOTENCY_KEY_REUSED`; nothing is sent twice.

### Scope

- **In:** written decisions in `docs/agents/specs/integrations` (sending part), closing the #313 pending items there, in the spec hub, in the rollout slice S5 and in the `docs/agents/specs.md` row.
- **Out:** implementation (slice S5); a default selector per token or client; a list of fallback integrations; the selector on the SMTP connection test email; system emails; rate limits.

### Testing strategy

Rules the implementation (S5) must cover:

- every row of the edge-case table;
- the selector picks a linked integration that is not the lowest id, and the message carries its `fromAddress` (Mailpit);
- non-existent, unlinked and other-organization slugs answer identically apart from `timestamp`;
- a linked but disabled or connectionless integration answers `409 NO_SMTP_CONNECTION`;
- `422` and `409` store no idempotency answer;
- every row of the idempotency table, and a selector-less request keeps today's hash;
- `401` and `403` are unaffected by the selector;
- the clients send `integration` only when given (otherwise byte-identical requests), do not retry `UNKNOWN_INTEGRATION`, and the CLI forwards `--integration ''` as given;
- the OpenAPI additive-only check passes and the regenerated types include the field.

### Performance and security

- A successful send stays at one query; the extra lookup exists only on the failure path.
- Unknown, unlinked and foreign slugs follow the same code path (lookups limited to the token's own links), so neither the body nor the work done differs.
- The value is format-validated before use and bound as a query parameter. The server check must reject a trailing newline (PCRE `$` alone allows one).
- The error message never echoes the submitted slug.
- No new log line or field: the existing `smtp-send-attempt` line's `connectionId` identifies the integration used.

### Python client

Out of scope here: the Python client is still under development, so adding `integration` to it is a separate follow-up (#315), handled later. It does not block its first release.
