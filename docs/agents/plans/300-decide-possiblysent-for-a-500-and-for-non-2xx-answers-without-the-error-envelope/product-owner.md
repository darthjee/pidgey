# Product-owner Plan: Decide possiblySent for a 500 and for non-2xx answers without the error envelope

Main plan: [plan.md](plan.md)

## Shared contracts

Document the classification table of [plan.md](plan.md#shared-contracts) exactly, with its
rationale; the retry policy text stays as it is.

## Implementation Steps

### Step 1 — Node client area doc and Python client spec

- `docs/agents/clients/nodejs.md`, [Failure classification](../../clients/nodejs.md#failure-classification):
  - Envelope row: add "and any code on a `500`" to the `true` list.
  - Split "Non-2xx without the envelope" into a `500`–`599` row (`true`) and an "any other
    status" row (`false`); keep the 3xx row `false`.
  - "Body over 64 KiB, on a 2xx" becomes "on a 2xx or a 5xx" (`true`); the other-status row
    stays `false`.
  - The paragraph "A failure is ambiguous (`possiblySent: true`) when…": add a `500` (the server
    stores one raised after the SMTP transaction started, and the client cannot tell it from one
    raised before) and a `5xx` without the envelope (a gateway page from a proxy that gave up
    while Pidgey was still sending). Add one sentence on why a `4xx` without the envelope stays
    `false`, and a **Rejected** line: `true` for every response without the envelope (it would
    flag a wrong `baseUrl` as possibly sent).
  - Check the `PidgeyError` client-local codes table (`INVALID_RESPONSE` row) and the retry
    policy text for wording that implies these failures are never possibly sent.
- `docs/agents/specs/python-client/errors-and-retry.md`, "Failure classification": change the
  same rows (envelope on a `500` → `True`; non-2xx without the envelope split by `5xx`/other;
  body over the cap on a 2xx or a 5xx → `True`), keeping "`possibly_sent` follows Node's table".

### Step 2 — API guide

- `docs/guides/pidgey-api/building-a-client.md`: in "Decide by error code", the rows for `500`
  and for "A response without the error envelope…" stay "never" retried; state that a client
  should flag a `500` and a `5xx` without the envelope (or with an oversized body) as possibly
  delivered, and a `4xx` without the envelope as not. Check the "any attempt was ambiguous"
  algorithm and the summary table for consistency.
- `docs/guides/pidgey-api/errors.md` (the `500` row already says delivery cannot be ruled out)
  and `idempotency.md`: check only; change nothing unless they contradict the rule.

## Files to Change

- `docs/agents/clients/nodejs.md` — failure classification table and ambiguity paragraph.
- `docs/agents/specs/python-client/errors-and-retry.md` — the copied classification table.
- `docs/guides/pidgey-api/building-a-client.md` — possibly-sent guidance for `500` and envelope-less answers.

## Notes

- `docs/agents/clients/cli.md` needs no change: it already says the notice follows the flag.
- Server docs (`docs/agents/api/…`) need no change.
