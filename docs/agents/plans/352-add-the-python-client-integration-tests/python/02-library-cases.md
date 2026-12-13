# Library cases

Create `clients/python/tests/integration/test_send.py` with the spec's library cases, mirroring `clients/nodejs/specs/integration/Send_spec.js`. Recipient `integration@example.com` and a unique subject per case.

1. **Send reaches Mailpit:** `result["replayed"] is False`. `wait_for_message` returns exactly one message with that subject, addressed to the recipient.
2. **Replay:** send with `idempotency_key=f"key-{subject}".replace(" ", "-")`, wait for the message, send again with the same key and body. `replayed is True`, and `find_messages` still returns exactly one.
3. **Key reuse with another body:** the same key, a different `text` → `PidgeyError`, `status_code == 422`, `code == "IDEMPOTENCY_KEY_REUSED"`.
4. **No SMTP connection:** the no-connection token → `PidgeyError`, `409`, `NO_SMTP_CONNECTION`, `possibly_sent is False`.
5. **Revoked token:** `PidgeyError`, `401`, `UNAUTHORIZED`.

Use `pytest.raises(PidgeyError)` and assert on `excinfo.value` attributes only. Never assert on, or format, a value that contains a token.

Check `PidgeyClient.send`'s exact signature for the idempotency-key keyword and the message shape in `src/pidgey_client/_client.py` before writing the calls.

## Files to Change

- `clients/python/tests/integration/test_send.py` — new: the five library cases.
