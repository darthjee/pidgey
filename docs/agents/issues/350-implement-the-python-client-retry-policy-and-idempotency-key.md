# Issue: Implement the Python client retry policy and Idempotency-Key

## Description

Row 5 of the Python client breakdown (epic #271, decided in #285): retry policy and `Idempotency-Key`.

- Owner: `python`.
- Depends on: #349 (the library core).
- Specs: [errors-and-retry.md](docs/agents/specs/python-client/errors-and-retry.md) (Retry policy and Idempotency-Key), [library.md > Timeouts and redirects](docs/agents/specs/python-client/library.md#timeouts-and-redirects) (`total_timeout` across attempts).

Split with #349 (decided while enhancing #349): #349 delivers a complete single-attempt client, including the full failure classification with the `possibly_sent` phase rule, the `Idempotency-Key` header (caller's key or one `uuid4` per `send`), and the validation of `max_retries`, `retry_delay` and `retry_ambiguous`. This issue adds the retry loop on top.

## Expected Behavior

- The retry loop: decision order from `code`, `status_code` and `possibly_sent` as the spec states (including an unknown `SMTP_*` on `502`, `503` and `504`), `retry_ambiguous` gating, `max_retries`.
- Backoff `min(retry_delay * 2**(n-1), 8.0)`, no jitter, via `time.sleep` called through the `time` module.
- The same body and `Idempotency-Key` (from #349) on every attempt of one `send`.
- Outcome: the last error is raised, with `possibly_sent=True` if any attempt was ambiguous.
- `total_timeout`: no backoff wait or new attempt starts when the time left cannot cover it.
- Tests: the retry decision order, the backoff cap (sleep spy), `total_timeout` before a backoff or attempt (fake clock) — testing.md > Fast backoff and timeouts.
- Existing #349 tests that expect a failure build their client with `max_retries=0`, so they keep testing a single attempt.
- README: the retry section and the worst-case duration paragraph (about 91.5 s with the defaults; the `timeout=10, total_timeout=25` example).
- As-built docs updated in the same change set.

## Solution

### Scope boundaries

In scope: the retry loop in `PidgeyClient.send`, the backoff, `total_timeout` across attempts, the unit tests, the README retry section and the as-built doc (`docs/agents/clients/python.md`, which today says there are no retries until #350).

Out of scope:

- The Django backend and its `PIDGEY_TOTAL_TIMEOUT` (#351).
- Integration tests against a real Pidgey (#352).
- The changelog (#353): the package is still `0.0.0` and unreleased.
- Jitter and `Retry-After` (rejected by the spec; `/v1` sends no `Retry-After`).
- A way for the caller to cancel a `send` mid-backoff: `KeyboardInterrupt` during `time.sleep` simply propagates, as anywhere else in sync Python. There is no `ABORTED` code in the Python client.

### Design

A private `_retry.py` module mirroring Node's `clients/nodejs/lib/retry.js`, with two pure functions, plus the loop in the client:

- `backoff_delay(retry_delay, retry) -> float`: `min(retry_delay * 2**(retry - 1), 8.0)`, `retry` 1-based. The exponent is bounded (e.g. `2.0 ** min(retry - 1, 64)`), because Python's `float * 2**n` raises `OverflowError` for a large `n` (a huge `max_retries` would otherwise crash where Node gets `Infinity` and then `8000`). `retry_delay=0` always gives `0.0`.
- `should_retry(error, retry_ambiguous) -> bool`: the spec's decision order, looking only at `code`, `status_code` and `possibly_sent`, never at `smtp`:
  1. `NEVER_RETRIED`: `INVALID_RESPONSE`, `CLIENT_CONFIGURATION`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, `IDEMPOTENCY_KEY_REUSED`, plus `UNKNOWN_INTEGRATION` (in Node's set; not retried by the later steps anyway, so listing it keeps exact parity).
  2. `possibly_sent and not retry_ambiguous` → not retried.
  3. `NETWORK_ERROR`, `SMTP_CONNECTION_FAILED`, `SMTP_TEMPORARY_FAILURE`, `SMTP_TIMEOUT` → retried.
  4. An **unknown** `SMTP_*` code, meaning not in Node's `KNOWN_SMTP` set (`SMTP_CONNECTION_FAILED`, `SMTP_TEMPORARY_FAILURE`, `SMTP_TIMEOUT`, `SMTP_REJECTED`, `SMTP_AUTH_FAILED`, `SMTP_TLS_FAILED`, `SMTP_PROTOCOL_ERROR`), on a `503` or `504` → retried. So `SMTP_REJECTED` on a `503` is **not** retried.
  5. Anything else → not retried.
- The loop lives in `PidgeyClient.send`, around the existing `_attempt` (which stays a single, stateless attempt). The loop state (attempt counter, `any_ambiguous`, deadlines) is local to the call, so the client keeps no per-call state and stays thread-safe.

Rejected: a public or configurable retry-policy object (no such hook in Node; it can be added later without a breaking change), and putting the decision logic inline in `send` (the pure functions make the decision table a plain `parametrize`).

### Deadlines

- Once per `send`: `overall = time.monotonic() + total_timeout`, or `None` when `total_timeout` is `None`.
- For each attempt: `deadline = time.monotonic() + timeout`, then `min(deadline, overall)` when `overall` is set (the current single `deadline` computation in `send` moves inside the loop).
- Before a backoff of `delay` seconds, when `overall` is set: if `overall - time.monotonic() <= delay`, stop and raise the last error. Equal counts as "cannot cover": the attempt after the wait would have no time left.
- Before each retry attempt (also covers `retry_delay=0`): if `overall - time.monotonic() <= 0`, stop and raise the last error.
- `time.monotonic()` and `time.sleep()` are always called through the `time` module, so tests can patch them.

### Error outcome

- Each failed attempt's error is classified as today (`_attempt` already clears and redacts its cause chain). `any_ambiguous |= error.possibly_sent`.
- When the loop stops (retries exhausted, `should_retry` false, or `total_timeout`), the **last** error is raised with `error.possibly_sent = any_ambiguous` (the attribute is set on the error, as Node does), `from` the last attempt's cause. This happens outside any `except` block, as today, so no `__context__` of this library is attached.
- Earlier attempts' errors and causes are dropped: not chained, not attached as notes or an `ExceptionGroup` (parity with Node; it keeps the token-redaction surface to the one chain already cleared).
- A success after failed attempts returns the result as usual. When an earlier attempt had reached the server, the reply is a replay and `replayed` is `True`.
- `IDEMPOTENCY_KEY_IN_USE` on a retry (the earlier attempt is still running on the server) is not retried, and it stays `possibly_sent=True`.

### Edge cases

- `max_retries=0`: exactly one attempt, identical to #349's behaviour.
- `retry_delay` above `8.0`: every wait is `8.0`, from the first retry (Node parity).
- A huge `max_retries`: no `OverflowError` (see `backoff_delay`).
- A failed attempt leaves no connection in the pool that could poison the retry: `attempt` already closes any non-reusable connection, and the retry takes a fresh one or a probed idle one.
- The stale keep-alive race that slips past the probe is ambiguous by the phase rule, so the default client does not retry it (spec; accepted).

### Backward compatibility

No released version exists (`0.0.0`), so nothing breaks for consumers. The default changes from one attempt to up to three, as the spec says; the README drops its "validated but have no effect yet" note.

Inside the repo, the existing #349 tests change: with the defaults they would now retry, sleep for real (0.5 s + 1 s) and hit the test server's "unscripted request → 500" guard. For example, the refused-port test, and the untrusted-TLS test asserting `tls_server.connections == 2`. Every existing single-attempt test that expects a failure builds its client with `max_retries=0`, so it keeps testing classification only.

### Testing strategy

Unit tests (no real sleeping beyond the existing sub-second socket-timeout tests):

- `should_retry`: one `parametrize` case per row of the decision order, with `retry_ambiguous` on and off, including an unknown `SMTP_*` code on `502`, `503` and `504`, a known `SMTP_*` code (`SMTP_REJECTED`) on `503`, and `UNKNOWN_INTEGRATION`.
- `backoff_delay`: the sequence for `0.5` (`0.5, 1, 2, 4, 8, 8`), a base above `8`, `0`, and a huge `retry` (no overflow).
- Client against the local test server, with a sleep spy (records durations, does not sleep):
  - a retried failure then a success: the same body bytes and the same `Idempotency-Key` on every request, a new key on the next `send`;
  - retries exhausted: `max_retries + 1` requests, the last error raised, its `__cause__` from the last attempt;
  - an ambiguous attempt, then a non-ambiguous final one with `retry_ambiguous=True`: the raised error has `possibly_sent=True`;
  - a non-retried code stops after one request;
  - the recorded sleeps equal the capped backoff.
- `total_timeout` with the fake-clock fixture (`sleep(s)` advances `monotonic()`): no backoff starts when the remaining time is `<=` the delay, and no attempt starts when nothing is left. In both cases the last error is raised and the request count is checked.
- Existing tests that expect a failure: `max_retries=0` (see Backward compatibility).

### Performance and security

- Worst case with the defaults: about 91.5 s (3 × 30 s + 0.5 s + 1 s). This is documented in the README with the `timeout=10, total_timeout=25` example, which fits under gunicorn's 30 s worker timeout.
- No new state on the client and no new lock: concurrency and fork safety are unchanged.
- Token exposure: only the last attempt's cause is chained, and it is already cleared and redacted by `_attempt`. Earlier errors are discarded. The retry adds no logging and no printing.
