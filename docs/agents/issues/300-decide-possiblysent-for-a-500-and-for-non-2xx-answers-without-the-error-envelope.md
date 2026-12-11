# Issue: Decide possiblySent for a 500 and for non-2xx answers without the error envelope

## Description

Open question found while resolving #295 (PR #297).

### Findings

- **The server already says a `500` is ambiguous.** [api/endpoints/sending.md](../api/endpoints/sending.md)
  stores a `500 INTERNAL_ERROR` raised after the SMTP transaction started "because delivery cannot
  be ruled out", and the API guide says the same ([pidgey-api/errors.md](../../guides/pidgey-api/errors.md),
  [pidgey-api/idempotency.md](../../guides/pidgey-api/idempotency.md)). For a response without the
  envelope, [building-a-client.md](../../guides/pidgey-api/building-a-client.md) says "you cannot tell
  what happened". The client's `possiblySent: false` contradicts the server and its own API guide.
- **The client cannot tell a `500` before the send from one after it.** Every unexpected exception
  (a database error in the gate, an invalid configuration, a bug in the send flow) answers the
  same `500 INTERNAL_ERROR` envelope.
- **The retry policy does not depend on the flag here.** `INVALID_RESPONSE` is never retried (step 1)
  and `INTERNAL_ERROR` falls to step 6 (not retried). `retryAmbiguous` only gates; it never adds a
  retry. Changing the flag changes the "any attempt was ambiguous" outcome, the CLI's
  possibly-sent notice and the caller's next step, nothing else.

## Problem

`pidgey-client` reports `possiblySent: false` for a `500` and for a non-2xx answer without the Pidgey error envelope (for example a proxy error page), although such an answer does not prove that the message was not delivered. A caller who trusts the flag and sends again may deliver the message twice. These failures are never retried by the library itself.

This is the behaviour specified in "Failure classification" of `docs/agents/clients/nodejs.md`, implemented in `clients/nodejs/lib/response.js`, and stated in `docs/guides/pidgey-nodejs/errors.md`.

## Expected Behavior

`possiblySent` is `true` whenever the message may have been delivered, in line with the server:
a `500` (with or without the envelope) and any `5xx` without the envelope report
`possiblySent: true`. A `4xx` without the envelope and any 3xx keep `false`. The codes and the
retry policy do not change. The library, its specs, the area doc, the Node guide, the Python
client spec, the API guide and the changelog all state the new rule.

## Solution

### Decision

Report `possiblySent: true` when the message may have been delivered, in line with the server:

| Outcome | Before | After |
| --- | --- | --- |
| Envelope on a `500` (any code, `INTERNAL_ERROR` today) | `false` | `true` |
| Non-2xx `5xx` without the envelope (proxy or PHP error page) | `false` | `true` |
| Body over 64 KiB on a `5xx` | `false` | `true` (same rule as a body without the envelope: it is not parsed) |
| Non-2xx `4xx` without the envelope, or over 64 KiB | `false` | `false` (unchanged, see [4xx without the envelope](#4xx-without-the-envelope)) |
| Any 3xx | `false` | `false` (unchanged: Pidgey never redirects, so a 3xx comes from a proxy or a wrong `baseUrl` before the request reaches Pidgey) |
| Envelope on any other status | unchanged | unchanged (`SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, any `SMTP_*` on a `504`) |

The code stays the same (`INTERNAL_ERROR` or `INVALID_RESPONSE`); only `possiblySent` changes.

**Why a `5xx` without the envelope is ambiguous:** a gateway `502`/`503`/`504` page can come from a
proxy that timed out or lost the upstream connection while Pidgey was still sending, and a PHP
fatal error page on a `500` can be raised after the SMTP transaction. This follows the project's
"errs on the safe side" rule already used for `NETWORK_ERROR` and `ABORTED`.

**Rejected:**

- *Keep `false` and record why:* it contradicts the server, which stores the post-send `500`
  precisely because delivery is unknown, and a caller who trusts the flag and sends again under a
  new key may deliver twice.
- *`true` only for the `500` envelope, `false` for every response without the envelope:* a gateway
  timeout page in front of Pidgey is the most likely case of a message sent without a readable
  answer.
- *A server-side hint* (a `possiblySent` field or a separate code for a `500` raised before the
  send): the client must handle servers without it anyway, and the client-side rule already gives
  the safe answer. Not pursued here; it can be its own issue if a false "possibly sent" on
  pre-send `500`s turns out to matter.

### 4xx without the envelope

A non-2xx **`4xx`** response without the envelope (for example a `404` from a wrong `baseUrl`, a
`413` from a proxy's body limit, a `403` from a WAF), or a `4xx` with a body over 64 KiB, keeps
`possiblySent: false`. Such an answer almost always comes from something in front of Pidgey that
refused the request before forwarding it, so the message was not handed to Pidgey.

**Rejected:** `true` for every response without the envelope. It is the strictest safe-side
reading, but it would flag configuration mistakes (a typo in the URL) as "the message was
possibly sent", in the error and in the CLI's output.

### Retry interaction

No change: these failures stay **never retried**, with or without `retryAmbiguous`.

- Retrying a `500` with the same key either replays the stored `500` (post-send) or most likely
  hits the same persistent fault (pre-send database or configuration error): no gain.
- Retrying a response without the envelope stays excluded (`INVALID_RESPONSE`, step 1): the
  client cannot tell what the server did.
- Retrying more cases would be a breaking change ([clients.md](../clients.md#what-is-breaking)).

The only effect on the retry loop is the outcome: a final error after an earlier ambiguous `500`
reports `possiblySent: true`, through the existing "any attempt was ambiguous" rule.

### Scope

In scope:

- `clients/nodejs/lib/response.js` (`failureError`, and the too-large path that builds
  `INVALID_RESPONSE`) and its specs.
- `docs/agents/clients/nodejs.md`: the [Failure classification](../clients/nodejs.md#failure-classification)
  table and the "A failure is ambiguous when" paragraph.
- `docs/guides/pidgey-nodejs/errors.md`: the `possiblySent` section (line "An answer outside the
  first row reports `false`, a `500` and an answer without the error envelope included…").
- `docs/agents/specs/python-client/errors-and-retry.md`: its failure classification table copies
  Node's, so it changes the same way (spec only, no Python code exists yet).
- `docs/guides/pidgey-api/building-a-client.md`: say that a `500` and a `5xx` without the envelope
  are flagged as possibly sent (it already says they are never retried and that delivery is
  unknown).
- `clients/nodejs/CHANGELOG.md`.

Checked and unaffected:

- **CLI:** no code change. It prints `pidgey: the message was possibly sent` from the flag, so
  that line now appears for these failures; the exit code stays `1`. Its doc needs no change.
- **Server:** no change.

Out of scope: a server-side hint (see Decision, Rejected).

### Backward compatibility

Not breaking by [clients.md](../clients.md#what-is-breaking): no field, code, option, default or
retry case changes, only the value of `possiblySent` for some failures. Released as a patch
(`0.x.y` to `0.x.(y+1)`) with a **Changed** entry in the library's changelog explaining that a
`500` and a `5xx` without the error envelope now report `possiblySent: true`, and why. The CLI
gets no version bump of its own beyond its usual dependency range; its failure output gains the
possibly-sent line for these cases, which is not on the CLI's breaking list (only success output
is).

### Edge cases

- `500 INTERNAL_ERROR` from the gate (database error before any send): `true`. A false positive,
  accepted: the guide's advice for `true` (repeat with the same `idempotencyKey`) is safe, since the
  key was never reserved and the retry really sends.
- A replayed stored `500` (same key, post-send failure): `true`, which is correct.
- Envelope on a `500` with a code other than `INTERNAL_ERROR` (unknown future code): `true`; the
  rule keys on the status.
- An envelope whose body `statusCode` differs from the HTTP status: the rule reads the **HTTP**
  status, like the existing `504` rule.
- `ABORTED` during the body read of a `500`: already `true`, unchanged.

### Testing strategy

- `response.js` specs, one per row of the new table: envelope `500` → `true`; `500`, `502`, `503`,
  `504` HTML page → `INVALID_RESPONSE`, `true`; a body over 64 KiB on a `502` → `true`; 3xx → `false`;
  envelope `409`/`422` → `false` (regression); a `404`/`413`/`403` page without the envelope → `INVALID_RESPONSE`, `false`.
- Retry specs: a `500` is not retried with `retryAmbiguous` off or on; an earlier ambiguous attempt
  followed by a final `500` keeps `possiblySent: true`.
- CLI spec: a scripted `500` failure prints the possibly-sent line and exits `1`.
- The contract spec is unaffected (no schema change).

### Performance and security

None: one more status comparison per failure, no new data surfaced, the body handling (cap,
redaction) unchanged.

## Benefits

- A caller who trusts `possiblySent` no longer sends a message twice after a `500` or a gateway error page.
- The client agrees with the server, which already stores a post-send `500` because delivery cannot be ruled out, and with the API guide.
- The Python client inherits the corrected table before it is implemented.
