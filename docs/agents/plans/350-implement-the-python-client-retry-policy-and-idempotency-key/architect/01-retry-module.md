# Add the retry decision and backoff module

Create the private `_retry.py` with the pure retry policy, as a copy of `clients/nodejs/lib/retry.js`:

- `MAX_BACKOFF = 8.0`.
- `NEVER_RETRIED = {"INVALID_RESPONSE", "CLIENT_CONFIGURATION", "SMTP_PROTOCOL_ERROR", "IDEMPOTENCY_KEY_IN_USE", "IDEMPOTENCY_KEY_REUSED", "UNKNOWN_INTEGRATION"}`. Use the constants from `_errors.py` where they exist.
- `TRANSIENT = {"NETWORK_ERROR", "SMTP_CONNECTION_FAILED", "SMTP_TEMPORARY_FAILURE"}`.
- `KNOWN_SMTP = {"SMTP_CONNECTION_FAILED", "SMTP_TEMPORARY_FAILURE", "SMTP_TIMEOUT", "SMTP_REJECTED", "SMTP_AUTH_FAILED", "SMTP_TLS_FAILED", "SMTP_PROTOCOL_ERROR"}`.
- `backoff_delay(retry_delay, retry)`: `min(retry_delay * 2.0 ** min(retry - 1, 64), MAX_BACKOFF)`. The exponent bound avoids `OverflowError` for a huge `retry`, where Node gets `Infinity` and then the cap.
- `should_retry(error, retry_ambiguous)`: in order, return False for a never-retried code; return False when `possibly_sent and not retry_ambiguous`; return True for a transient code or `SMTP_TIMEOUT`; return True for an `SMTP_*` code not in `KNOWN_SMTP` with `status_code` 503 or 504; return False otherwise. It reads only `code`, `status_code` and `possibly_sent`, never `smtp`.

Add docstrings that say why, in the style of the other modules.

Tests in a new `tests/unit/test_retry.py`, with `parametrize` (one case per row):

- `should_retry`: every never-retried code, including with `retry_ambiguous=True`; an ambiguous `NETWORK_ERROR` and an ambiguous `SMTP_TIMEOUT` (`504`) with `retry_ambiguous` off and on; each transient code; an unknown `SMTP_*` code on `502` (False), `503` (True) and `504` (gated by ambiguity); `SMTP_REJECTED` on `503` (False); a plain API code such as `VALIDATION_ERROR` (False).
- `backoff_delay`: `0.5` gives `0.5, 1, 2, 4, 8, 8`; a base of `10` gives `8` from the first retry; `0` gives `0.0`; `retry=5000` gives `8.0` without raising.

## Files to Change

- `clients/python/src/pidgey_client/_retry.py`: new, the pure policy.
- `clients/python/tests/unit/test_retry.py`: new, the decision table and backoff tests.
