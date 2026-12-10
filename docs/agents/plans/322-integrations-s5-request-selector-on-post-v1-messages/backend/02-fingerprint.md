# Add the selector to the idempotency fingerprint

In `IdempotencyKeys::requestHash()`, build the array as today (`to`, `subject`, `text`, `html`). When `$message->integration !== null`, append `'integration' => $message->integration` after `html`. Update the docblock to say the field is appended only when present.

That keeps every key stored before S5 valid: a request without the field produces exactly the same JSON, and so the same hash.

Tests (`source/tests/integration/Email/IdempotencyKeysTest.php`, or a unit test if `requestHash` is tested in isolation there):

- **pin:** a fixed message without the selector hashes to a hard-coded SHA-256 value computed from today's code before the change;
- with the selector, the hash differs from the one without it;
- two different slugs give two different hashes.

`SendMessageIdempotencyTest` (end to end):

- replaying with the same selector and the same key returns the stored answer;
- the same key with a different selector, or with the selector added or removed, gives `422 IDEMPOTENCY_KEY_REUSED`.

## Files to Change

- `source/lib/Email/IdempotencyKeys.php`: `requestHash()`.
- `source/tests/integration/Email/IdempotencyKeysTest.php`: the pinned hash and the new hash cases.
- `source/tests/integration/Http/Handler/SendMessageIdempotencyTest.php`: replay and reuse with a selector.
