# Issue: Log integration send attempts on POST /v1/messages

## Description
Part of the epic #369. Depends on the data-model sub-issue (#370, landed): the `integration_request_logs` table, `IntegrationRequestLog`/`IntegrationRequestLogStatus` models and `IntegrationRequestLogRepository` already exist and are wired in `Container::integrationRequestLogRepository()`.

Hook the `POST /v1/messages` send flow so that every request that gets past connection resolution (i.e. an actual send is attempted) creates a log entry, with a status reflecting the outcome.

## Problem
Today a send attempted through `POST /v1/messages` leaves no durable record beyond the `smtp-send-attempt` monolog line: an organization has no way to later see which integrations and tokens sent to which recipients, or whether a given send succeeded, once the response and the log stream are gone.

## Expected Behavior
- A log entry is created once connection resolution succeeds (`SendMessageHandler::connectionFor()` returned a connection) — not for requests rejected earlier (auth, scope, payload validation, `UNKNOWN_INTEGRATION`, `NO_SMTP_CONNECTION`, etc.), since no attempt was ever made.
- Status reflects the actual outcome of the send: `sent` when `SendOutcome::isSent()` is true, `failed` for every other outcome, including a send-time check failure (`SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED`, `SMTP_PASSWORD_UNREADABLE`) as well as a real SMTP-conversation failure — both are still an attempted send through a resolved connection, so both get a row.
- Fields recorded: the organization (`connection->organizationId`), the integration id actually resolved (`connection->integrationId` — **always** set, selector or not; it only ever goes `null` later, when that integration row is deleted, per the FK's `ON DELETE SET NULL`), the API token that made the request (`token->id`), the recipient (`message->to`, the address only), and the timestamp (`created_at` default).
- No message content (subject/body) is ever stored.
- Idempotency replay/short-circuit paths (stored-completed replay, in-use conflict, expired-lease-completed-then-replayed) never call `deliver()`, so none of them resolves a connection or writes a log row — consistent with how the existing `smtp-send-attempt` monolog line already skips the same cases (see `api/endpoints/sending.md`'s Idempotency-Key section).

## Solution
- **Hook point:** in `SendMessageHandler::deliver()`, right after `$outcome = $this->sendFlow->send(...)` and before the `!$outcome->isSent()` branch throws `SmtpFailureException` — so a row is written for both outcomes before either the success response is built or the failure propagates.
- **Not hooked inside `SendFlow::send()`:** that method is shared with the SMTP-connection test-delivery flow (`SmtpConnectionTestDeliveryTest`), which must never write an `integration_request_logs` row — it is not a `POST /v1/messages` send, has no API token in this sense, and sends to an operator-supplied test address. Keeping the hook in the handler keeps the two flows cleanly separated and matches the data-model doc's "every send attempted through `POST /v1/messages`" framing.
- **Failure isolation:** writing the log row must never change the response the caller gets. Wrap the write so a `PDOException` (or other failure) from `IntegrationRequestLogRepository::create()` is caught, reported through the existing logger (`warning`, not thrown), and otherwise ignored. Rationale: this table is for visibility/audit, not a delivery guarantee; letting a logging failure turn an already-successful send into a `500 INTERNAL_ERROR` (and, worse, have that wrong answer stored as the completed idempotency result) would be strictly worse than a missing audit row.

### Out of scope
- The data model itself (#370, already landed).
- The admin listing endpoint and frontend page (separate sub-issues).
- Any change to the SMTP-connection test-delivery flow — it keeps writing only its existing `smtp-send-attempt` / `smtp-connection-test` monolog lines, no DB row.

### Testable rules
- A log row is created with `status=sent` on a successful send, and with `status=failed` on every failure outcome of a resolved connection (send-time check and real SMTP failure alike).
- No row is created for: auth/scope/payload-validation errors, `UNKNOWN_INTEGRATION`, `NO_SMTP_CONNECTION`, or any idempotency replay/short-circuit (stored-completed, in-use, expired-lease-then-replayed).
- `organization_id`, `integration_id`, `api_token_id` and `recipient` match the resolved connection/token/message; `integration_id` is populated whether or not the request used a selector.
- No subject or body ever reaches the row.
- A failure writing the row does not change the HTTP response or the idempotency-stored outcome; it is surfaced as a `warning` log line instead.
- The SMTP-connection test-delivery flow writes no `integration_request_logs` row.

See `docs/agents/api/endpoints/sending.md` and `docs/agents/email.md` for the existing send flow this hooks into.

## Benefits
Gives organizations a durable, queryable record of every send attempt (who, through which integration, to which recipient, and whether it succeeded) without ever storing message content — the foundation the admin listing endpoint and frontend page (separate sub-issues) will read from.
