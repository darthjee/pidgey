# product-owner Plan: Log integration requests for web-based visibility into delivery issues

Main plan: [plan.md](plan.md)

## Overview
Bring `docs/agents/email/send-flow.md` in line with what is built.

## Context
`send-flow.md` still says it is a **Pending decision** whether send attempts are persisted. They are: `SendMessageHandler::deliver()` records each attempt made through `POST /v1/messages` in `integration_request_logs` (#370, #371).

## Implementation Steps

### Step 1 — Replace the pending decision
Replace the paragraph starting "**Pending decision:** whether send attempts are persisted" with a statement of the current behavior:

- Each send attempted through `POST /v1/messages` is recorded in [`integration_request_logs`](../organizations/data-model/integration-request-logs.md), with status `sent` or `failed` and no message content.
- Send-time check failures count as `failed`; requests rejected before connection resolution, and idempotency replays or conflicts, are not recorded.
- A failure to write the row is logged as a `warning` and does not change the response.
- The test email is not recorded.
- Keep the remaining point: idempotency rows hold answers, not messages.

Confirm these against `source/` before writing.

### Step 2 — Keep the numbered flow consistent
Mention the record next to step 8 ("Log the attempt"). The doc says the test email runs steps 5–8, so state that the record applies to `POST /v1/messages` only.

## Files to Change
- `docs/agents/email/send-flow.md` — replace the pending decision and mention the record in the flow.

## Notes
- No code, schema, API or frontend change.
- Merging the resulting PR completes the epic.
