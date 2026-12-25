# Issue: Log integration requests for web-based visibility into delivery issues

## Description
Epic: a per-organization log of send attempts made through `POST /v1/messages`, browsable in the web interface, so that delivery issues can be investigated without digging through server logs (for example, "this email was sent to this destination and failed").

The log records who sent, through which integration, to which recipient and with what outcome. It never records message content.

It was split (Flow C, no spec) into four sub-issues, all closed and merged into `main`:

1. #370: data model and migration (`integration_request_logs`).
2. #371: write-path logging on `POST /v1/messages`.
3. #372: admin listing endpoint, `POST /integration-request-logs/search.json`.
4. #373: frontend Request log page, `#/request-logs`.

## Problem
When an integration failed, the only way to investigate was to dig through application logs. The four sub-issues address this.

One documentation item is left over: `docs/agents/email/send-flow.md` still says it is a **Pending decision** whether send attempts are persisted (a `messages` log table). #370 and #371 both state that this epic resolves it, with #371 responsible for updating the line, but the line was not updated.

## Expected Behavior

### Trigger scope
- A log entry is created only for `POST /v1/messages`, not for every authenticated `/v1` request, and not for the SMTP connection test email.
- An entry is created only once connection resolution succeeds. Requests rejected earlier (auth, scope, payload validation, `UNKNOWN_INTEGRATION`, `NO_SMTP_CONNECTION`) and idempotency replays or conflicts are not logged.

### Status values
- `sent`: the send succeeded.
- `failed`: any other outcome of a resolved connection, including send-time checks and SMTP failures.

### Stored fields
- Organization, integration, API token, recipient (the `to` address only) and timestamp, plus the status.
- The integration is always the one actually resolved, with or without a selector. It becomes null only if that integration is later deleted.
- No subject or body.

### Listing page
- Under the organization's admin area, not under each integration.
- Paginated, newest first.
- Filtered by integration only. A status filter can be added later if needed.
- Shows integration, recipient, status and date. The API token is stored but not shown.

### Retention
- Entries are kept indefinitely. Purging is a separate concern for later, if needed.

### Documentation
- `send-flow.md` no longer presents send-attempt persistence as undecided.

## Solution
The feature work is done through #370 to #373. What remains for this epic:

- In `docs/agents/email/send-flow.md`, replace the **Pending decision** paragraph about persisting send attempts with a statement of the current behavior: each attempt made through `POST /v1/messages` is recorded in [`integration_request_logs`](../organizations/data-model/integration-request-logs.md), without message content; the test email is not recorded.
- Check the send flow's numbered steps mention that record where appropriate, then close the epic.

## Benefits
- Organizations can see delivery history without server access, and without any message content being stored.
- The documentation matches the behavior.
