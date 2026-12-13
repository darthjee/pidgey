# Architect Plan: Implement the Python client retry policy and Idempotency-Key

Main plan: [plan.md](plan.md)

## Shared contracts

The architect **produces** `_retry.py` and the retry behaviour of `send` exactly as in [plan.md](plan.md#shared-contracts). The product-owner documents them.

## Steps

- [01 — Add the retry decision and backoff module](architect/01-retry-module.md)
- [02 — Add the retry loop to send](architect/02-retry-loop.md)
- [03 — Document retries in the README](architect/03-readme.md)

## CI Checks

- `clients/python`: `make clients-python-checks` (runs `clients/scripts/python_checks.sh`: poetry check, ruff format/check, mypy, pytest under coverage with `fail_under = 100`, branch coverage). CI job: `clients_python_checks` on Python 3.11, 3.12 and 3.15.

## Notes

- Coverage is 100% with branches, so every branch of the loop needs a test: success on the first try, success after a retry, retries exhausted, `should_retry` false, and the stops with `total_timeout` before a wait and before an attempt.
- Call `time.sleep` and `time.monotonic` only through the `time` module (testing.md > Fast backoff and timeouts). Use no fake-time library.
- The test server answers an unscripted request with `500` and counts it in `unscripted`. A retry test therefore scripts one behaviour per expected attempt, and the extra attempts of an unexpected retry show up there.
- Commit with "Done by architect: the python agent (#346) does not exist yet.", as #349 did.
