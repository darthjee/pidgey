# Idempotency and errors

Write the duplicate guard and the error reference, from transcripts `08`–`13`, `22` (if produced) and the contracts.

- `idempotency.md` per Semantics item 4: key format, per-organization scope (two tokens of one organization share keys), 24 h TTL, 5-minute lease, `Idempotent-Replayed: true` (`09-replay`), `422 IDEMPOTENCY_KEY_REUSED` (`10-key-reused`), `409 IDEMPOTENCY_KEY_IN_USE` (contract shape), stored versus released outcomes, replay after the connection was deleted, and the limit: SMTP itself has no idempotency. Include a section headed `## Replaying a stored answer` (other files link to `#replaying-a-stored-answer`).
- `errors.md` per Semantics item 5: the envelope field by field with a real captured body; the `POST /v1/messages` status table in `| Status | Code | Meaning | What to do |` form with `413` listed before `400 VALIDATION_FAILED`; the `SMTP_*` table (status, fixed message from `failures.md`, ambiguous yes/no, `error.smtp` presence — absent for `SMTP_TIMEOUT` and `SMTP_PROTOCOL_ERROR`); the uniform `401` stated as one indistinguishable answer for missing, malformed, unknown and revoked tokens and for an organization with no approved user (`12`, `13`); `409 NO_SMTP_CONNECTION` (`11`) with the action "an admin activates a connection"; `502 SMTP_REJECTED` (`22` or contract shape).

## Files to Change
- `docs/guides/pidgey-api/idempotency.md` — new.
- `docs/guides/pidgey-api/errors.md` — new.
