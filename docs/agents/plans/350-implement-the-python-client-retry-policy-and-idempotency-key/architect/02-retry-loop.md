# Add the retry loop to send

In `PidgeyClient.send` (`_client.py`), replace the single attempt with the loop. `_attempt` stays a single, stateless attempt.

1. After building the body and the key (unchanged), set `overall = time.monotonic() + self._total_timeout` when `total_timeout` is set, otherwise `None`.
2. For each attempt `n` from 0:
   - The attempt's deadline is `time.monotonic() + self._timeout`, then `min(deadline, overall)` when `overall` is set.
   - Run `self._attempt(request, deadline)` with the same `_Request` object (same body bytes and key). On a result, return it.
   - Otherwise `any_ambiguous = any_ambiguous or error.possibly_sent`. Stop when `n >= self._max_retries` or `not should_retry(error, self._retry_ambiguous)`.
   - `delay = backoff_delay(self._retry_delay, n + 1)`. When `overall` is set and `overall - time.monotonic() <= delay`, stop. Otherwise `time.sleep(delay)`. Then, when `overall` is set and `overall - time.monotonic() <= 0`, stop.
3. On stop, set `error.possibly_sent = any_ambiguous` and `raise error from cause` (the last attempt's), outside any `except` block as today. Earlier errors and causes are dropped: no notes, no `ExceptionGroup`.

Keep all loop state local, so the client stays free of per-call state. Do not catch `KeyboardInterrupt` around `time.sleep`. Update the `send` docstring: it now retries.

Tests in `tests/unit/test_client.py`, or a new `tests/unit/test_client_retry.py` if that reads better:

- Fixtures: a `sleeps` spy that monkeypatches `time.sleep` (through the `time` module the client uses) to record durations without sleeping. A `fake_clock` that patches `time.monotonic` and `time.sleep` together, where `sleep(s)` advances the clock by `s`.
- A retried failure (for example a `503` `SMTP_CONNECTION_FAILED` envelope), then a `200`: two requests with identical body bytes and the same `Idempotency-Key`, and the next `send` uses a new key.
- Retries exhausted with the defaults: 3 requests, the last error raised, the sleeps recorded as `[0.5, 1.0]`, and `server.unscripted == 0`.
- The backoff cap with `max_retries=5, retry_delay=3`: sleeps `[3, 6, 8, 8, 8]`.
- A non-retried code (`SMTP_REJECTED`) gives one request and no sleep.
- With `retry_ambiguous=True`: an ambiguous `500`, then a non-ambiguous `503`. The raised error is the `503` one with `possibly_sent=True`.
- `__cause__` of the raised error comes from the last attempt (for example an `INVALID_RESPONSE` with a JSON parse cause after a retried `NETWORK_ERROR`, or the refused port).
- `max_retries=0`: one request.
- `total_timeout` with `fake_clock`: no sleep when `remaining <= delay` (the last error is raised and the request count is 1), and no new attempt when the clock reaches the overall deadline.

Update the existing tests that expect a failure and now would retry, so they keep testing one attempt: pass `max_retries=0`. This covers at least the refused-port, the untrusted-TLS (`connections == 2`), the per-attempt-timeout and stall tests in `test_client.py`, and the failure tests in `test_security.py` and `test_performance.py`. Run the suite and fix any test that counts requests or hits `unscripted`.

## Files to Change

- `clients/python/src/pidgey_client/_client.py`: the retry loop in `send`, the two deadlines, the `possibly_sent` promotion, and the docstring.
- `clients/python/tests/unit/test_client.py` (and optionally a new `test_client_retry.py`): retry tests, plus `max_retries=0` on the existing failure tests.
- `clients/python/tests/unit/conftest.py`: the `sleeps` and `fake_clock` fixtures.
- `clients/python/tests/unit/test_security.py`, `clients/python/tests/unit/test_performance.py`: `max_retries=0` where a failure is expected.
