## Description
Every send attempt made through `POST /v1/messages` is now recorded in a per-organization request log (table `integration_request_logs`), browsable in the web interface. The send flow documentation was not updated to match.

## Problem
`docs/agents/email/send-flow.md` still says it is a **Pending decision** whether send attempts are persisted (a `messages` log table). That has been decided and built.

## Expected Behavior
The send flow documentation describes the current behavior and no longer presents send-attempt persistence as undecided.

## Solution
Documentation only, in `docs/agents/email/send-flow.md`. Verify each statement against the code (`SendMessageHandler`) before writing it.

- Add a step 9 to the numbered send flow, marked as `POST /v1/messages` only: record the attempt in [`integration_request_logs`](../organizations/data-model/integration-request-logs.md). It must not be folded into step 8, because the test email runs steps 5-8 and records nothing there.
- Replace the **Pending decision** paragraph about persisting send attempts with the current behavior:
  - a row is written once the send has an outcome, with status `sent` or `failed`; failures of the send-time checks are included;
  - it holds no subject or body;
  - no row is written for requests rejected before or at connection resolution, for idempotency replays or conflicts, or when the send raises an unexpected error (`500`);
  - a failure to write the row is only logged (`integration-request-log-write-failed`) and does not change the response;
  - the SMTP connection test email is not recorded.
- Keep the fact that idempotency rows hold answers, not messages.
- Keep the "Attempt log" section (the monolog line) as it is; it is a different record.

## Scope
- In scope: `docs/agents/email/send-flow.md` only.
- Out of scope: code changes, the other **Pending decision** in that file (host check gaps), and the other area docs.

## Verification
Check each statement against the code and check that the new relative link resolves. No automated tests apply. There is no compatibility, performance or security impact.

## Benefits
The documentation matches the behavior.
