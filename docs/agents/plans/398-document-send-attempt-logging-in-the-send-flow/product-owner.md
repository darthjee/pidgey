# Plan: Document send-attempt logging in the send flow

Issue: [398-document-send-attempt-logging-in-the-send-flow.md](../../issues/398-document-send-attempt-logging-in-the-send-flow.md)

## Overview
Describe in the send flow that `POST /v1/messages` attempts are recorded in
`integration_request_logs`.

## Context
The file still has a **Pending decision** about a `messages` log table. The behavior is built:
`SendMessageHandler::deliver()` calls `SendFlow::send()` and then `recordAttempt()`. The test
email handler records nothing.

## Implementation Steps

### Step 1 — Update the send flow
In `docs/agents/email/send-flow.md`:

- Add step 9 after "Log the attempt": `POST /v1/messages` only, record the attempt in
  [`integration_request_logs`](../organizations/data-model/integration-request-logs.md)
  (the link as written from `send-flow.md`). Leave "The test email runs steps 5–8" unchanged.
- In the "Idempotency key step" list, change "Steps 4–8 run as without a key" to "Steps 4–9".
- Replace the persistence **Pending decision** paragraph with the current behavior:
  - a row is written once the send flow returns an outcome, with status `sent` or `failed`,
    including send-time check failures;
  - it holds the recipient, never the subject or body;
  - no row for requests rejected before or at connection resolution, idempotency replays or
    conflicts, or a send that raises an unexpected error (`500`);
  - a failed write is only logged (`integration-request-log-write-failed`) and does not change
    the response;
  - the test email is not recorded;
  - idempotency rows hold answers, not messages.
- Leave the "Attempt log" section and the host check **Pending decision** as they are.

## Files to Change
- `docs/agents/email/send-flow.md` — step 9, step range, replace the persistence paragraph.

## Notes
- Check each statement against `source/lib/Http/Handler/SendMessageHandler.php` and check that
  the relative link resolves. No automated tests apply.
- `integration-request-logs.md` says every attempted send is recorded, which does not mention
  the unexpected-error and failed-write cases. It is out of scope for this issue.
