# Plan: Implement the Python client retry policy and Idempotency-Key

Issue: [350-implement-the-python-client-retry-policy-and-idempotency-key.md](../../issues/350-implement-the-python-client-retry-policy-and-idempotency-key.md)

## Overview

Add the retry loop on top of #349's single-attempt `PidgeyClient.send`. A private `_retry.py` module copies Node's `retry.js` as two pure functions (`should_retry`, `backoff_delay`). `send` loops around the existing `_attempt`, with one overall `total_timeout` deadline and one per-attempt deadline. It raises the last error with `possibly_sent` promoted when any attempt was ambiguous. The README and the as-built docs then describe the retries.

## Agents involved

- [architect](architect.md): the Python code, tests and README. The `python` agent (#346) does not exist yet, so the architect stands in for it, as in #349.
- [product-owner](product-owner.md): the as-built docs under `docs/agents/`.

## Shared contracts

- New private module `clients/python/src/pidgey_client/_retry.py`:
  - `MAX_BACKOFF = 8.0` (seconds).
  - `backoff_delay(retry_delay: float, retry: int) -> float`: `retry` is 1-based, `min(retry_delay * 2.0 ** min(retry - 1, 64), MAX_BACKOFF)`, no `OverflowError` for any `retry`.
  - `should_retry(error: PidgeyError, retry_ambiguous: bool) -> bool`: Node's order, with the `NEVER_RETRIED`, `TRANSIENT` and `KNOWN_SMTP` sets of `clients/nodejs/lib/retry.js`, minus `ABORTED`.
- Behaviour after this change: a `send` makes at most `max_retries + 1` attempts with the same body bytes and `Idempotency-Key`. The waits are `backoff_delay` seconds through `time.sleep`. `total_timeout` stops a wait when `remaining <= delay` and an attempt when `remaining <= 0`. The raised error is the last one, `possibly_sent` is the OR over all attempts, and `__cause__` comes from the last attempt.
- Worst case with the defaults: about 91.5 s. README example: `timeout=10, total_timeout=25`.
