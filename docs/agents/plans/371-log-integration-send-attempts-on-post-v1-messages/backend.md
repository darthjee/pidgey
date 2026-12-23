# Backend Plan: Log integration send attempts on POST /v1/messages

Main plan: [plan.md](plan.md)

## Context

Depends on #370 (landed): `integration_request_logs` table, `IntegrationRequestLog`/`IntegrationRequestLogStatus` models and `IntegrationRequestLogRepository` already exist and are wired at `Container::integrationRequestLogRepository()`. This plan only wires the write into the send flow.

`SendMessageHandler::deliver()` (`source/lib/Http/Handler/SendMessageHandler.php`) currently: resolves the connection via `connectionFor()`, calls `$this->sendFlow->send(...)` to get a `SendOutcome`, then either throws `SmtpFailureException` (failure) or builds the `200` response (success). The hook point is right after the outcome is known, before either branch.

`SendFlow::send()` (`source/lib/Email/SendFlow.php`) is shared with the SMTP-connection test-delivery flow (`SmtpConnectionTestDeliveryTest`) — the hook must **not** live there, or test-connection sends would also write `integration_request_logs` rows, which they must never do.

## Implementation Steps

### Step 1 — Wire the repository and write the log row in `SendMessageHandler::deliver()`

- Inject `IntegrationRequestLogRepository` and `LoggerInterface` into `SendMessageHandler`'s constructor (new params), and resolve them from the container in `build()`: `$container->integrationRequestLogRepository()` and `$container->logger()` (the same logger instance `SendFlow`, `OperatorLog`, etc. already use).
- In `deliver()`, right after `$outcome = $this->sendFlow->send($connection, $message, SendActor::token($token->id));` and before the `if (!$outcome->isSent())` check, write the log row:
  - `organizationId`: `$connection->organizationId`
  - `integrationId`: `$connection->integrationId` (always set here — selector or not; it only ever becomes `null` later, after the integration row is deleted, via the FK's `ON DELETE SET NULL`)
  - `apiTokenId`: `$token->id`
  - `recipient`: `$message->to`
  - `status`: `IntegrationRequestLogStatus::Sent` when `$outcome->isSent()`, else `IntegrationRequestLogStatus::Failed`
- Wrap the `IntegrationRequestLogRepository::create(...)` call in `try { ... } catch (PDOException $e) { $this->logger->warning(...); }` (or a narrower exception if `create()`'s contract allows only `PDOException`/`LogicException` — catch both). The write must never throw past this point: a logging failure must not turn a successful send into a `500`, nor corrupt the body stored by `IdempotencyKeys::finish()` for a reserved key.
- Do not touch `SendFlow::send()`, `SmtpConnectionTestDeliveryTest`'s code path, or anything under the already-landed #370 data model.

## Files to Change

- `source/lib/Http/Handler/SendMessageHandler.php` — add the `IntegrationRequestLogRepository`/`LoggerInterface` dependencies (constructor + `build()`), and write the log row after the outcome is known, isolated from the response path.

### Step 2 — Tests

Add/extend integration tests in `source/tests/integration/Http/Handler/SendMessageHandlerTest.php` (and a focused unit test only if the mapping logic warrants one in isolation) covering:

- A successful send creates a row with `status=sent` and the right `organization_id`/`integration_id`/`api_token_id`/`recipient`.
- A send-time check failure (e.g. `SMTP_INSECURE_CREDENTIALS`/`SMTP_HOST_NOT_ALLOWED`/`SMTP_PASSWORD_UNREADABLE`) and a real SMTP-conversation failure both create a row with `status=failed`.
- No row is created for: missing/unknown/revoked token (`401`), missing scope (`403`), payload validation errors (`400`), `UNKNOWN_INTEGRATION` (`422`), `NO_SMTP_CONNECTION` (`409`).
- No row is created on an idempotency replay (stored-completed, in-use, or expired-lease-completed-then-replayed) — `deliver()` is never reached on those paths.
- A request using the `integration` selector gets the selected integration's id in the row, not just the lowest-id default; a request without a selector still gets the resolved (lowest-id) integration's id — never `null`.
- No subject or body ever reaches the row.
- Simulating a log-write failure (e.g. a `PDOException` from the repository) still returns the normal success/failure response to the caller — the write failure never surfaces as a `500` or changes the stored idempotent answer.
- The SMTP-connection test-delivery flow (`SmtpConnectionTestDeliveryTest`) still writes no `integration_request_logs` row.

## Files to Change

- `source/tests/integration/Http/Handler/SendMessageHandlerTest.php` — the cases above.

## CI Checks

- `source`: `make tests` (CI jobs: `backend_checks`, `backend_tests`)

## Notes

- `IntegrationRequestLogRepository::create()` re-reads the inserted row (for `created_at`); no change needed there — this plan only calls it.
- Keep the existing `smtp-send-attempt` monolog line and the SMTP-connection test-delivery flow exactly as they are; this issue only adds the new DB-backed log, which is otherwise independent of both.
