# Nodejs Plan: Decide possiblySent for a 500 and for non-2xx answers without the error envelope

Main plan: [plan.md](plan.md)

## Shared contracts

Implement the classification table of [plan.md](plan.md#shared-contracts) exactly: a `500` with
the envelope, a `500`–`599` without it and a body over 64 KiB on a `500`–`599` report
`possiblySent: true`; codes, messages and the retry policy do not change. The rule reads the HTTP
status.

## Implementation Steps

### Step 1 — Library and specs

- `lib/response.js`:
  - `isAmbiguousCode(code, status)` (or the call site in `failureError`) also returns `true` when
    `status === 500`, whatever the code. Update its JSDoc list.
  - In `failureError`, the "not a Pidgey error" branch passes
    `possiblySent: status >= 500 && status < 600`. The 3xx branch stays `false` (it is checked
    first, so a redirect is never affected).
  - Update the `mapResponse` JSDoc bullet list (5xx without the envelope possibly sent).
- `lib/request.js`: `tooLargeError(status)` returns `possiblySent` `true` for a 2xx **or** a
  `500`–`599`; update its JSDoc ("possibly sent on a 2xx or a 5xx").
- Specs:
  - `specs/lib/response_map_spec.js`, "possiblySent per code": add `INTERNAL_ERROR` on `500` →
    `true` and an unknown code on `500` → `true`; keep the existing `false` rows.
  - "INVALID_RESPONSE": the body-variant loop runs on `502` today and expects `false`; make it
    expect `true`, and add rows for `500`, `503`, `504` → `true` and `400`, `403`, `404`, `413` →
    `false` (e.g. a status-parameterized loop over the HTML page). Keep the 1xx and 3xx cases
    `false`. Add a case where the body's `statusCode` differs from the HTTP status, showing the
    HTTP status decides.
  - The spec of `tooLargeError` (in `specs/lib/request_spec.js` or wherever it is covered) and the
    client-level oversize spec: a `502` over the cap → `true`, a `404` over the cap → `false`.
  - `specs/lib/RetryPolicy_spec.js`: the `['INTERNAL_SERVER_ERROR', 500, false]` row becomes
    `true`; it must still be sent once with `retryAmbiguous` both off and on. Add: a non-JSON
    `502` page is not retried with `retryAmbiguous: true` and reports `possiblySent: true`; an
    attempt failing with `SMTP_CONNECTION_FAILED` then a final non-JSON `404`... is not needed —
    instead add an earlier retried failure followed by a final `500`, ending with
    `possiblySent: true`, to pin the "any attempt" outcome.
  - Keep coverage at its current threshold (`yarn coverage`).

### Step 2 — Guide and changelog

- `docs/guides/pidgey-nodejs/errors.md`, section `possiblySent`: replace the sentence "An answer
  outside the first row reports `false`, a `500` and an answer without the error envelope
  included…" with the new rule: a `500`, any `5xx` without the error envelope (for example a
  proxy's gateway page) and an oversized `5xx` body report `true`; a `4xx` without the envelope
  and a redirect report `false`. Keep "They are never retried." Update any table in the page
  that lists `INVALID_RESPONSE` or `500` outcomes, and check `sending.md` and `idempotency.md` of
  the same guide for the old wording (grep `possiblySent`, `500`, `envelope`).
- `clients/nodejs/CHANGELOG.md`, under `## Unreleased`, a `### Changed` entry: a `500` (with or
  without the error envelope), any `5xx` answer without the envelope and a `5xx` body over the
  64 KiB cap now report `possiblySent: true`, because the message may have been delivered (the
  server stores a `500` raised after the SMTP transaction started); nothing new is retried
  (#300). Do not bump `package.json`: the release flow does that.

## Files to Change

- `clients/nodejs/lib/response.js` — `500` envelope and `5xx` without envelope are possibly sent.
- `clients/nodejs/lib/request.js` — `tooLargeError` possibly sent on a `5xx`.
- `clients/nodejs/specs/lib/response_map_spec.js` — new and changed classification cases.
- `clients/nodejs/specs/lib/RetryPolicy_spec.js` — `500` now possibly sent and still not retried; outcome case.
- `clients/nodejs/specs/lib/request_spec.js` (or the spec covering `tooLargeError` / oversize) — `5xx` over the cap.
- `docs/guides/pidgey-nodejs/errors.md` — the `possiblySent` rule.
- `clients/nodejs/CHANGELOG.md` — `Changed` entry under `Unreleased`.

## CI Checks

- `clients/`: `clients/scripts/checks.sh` (CI job: `clients_checks`)

## Notes

- No CLI change: the CLI prints `pidgey: the message was possibly sent` from the flag, already
  covered by `clients/cli/specs/cli/ExitCode_spec.js` and `clients/cli/specs/bin/Pidgey_spec.js`;
  the exit code stays `1`.
- The integration suite (`clients/scripts/`) should be unaffected; if a scenario asserts
  `possiblySent: false` on a `500`, update it and tell `infra`.
