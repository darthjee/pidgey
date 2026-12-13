# Product-Owner Plan: Implement the Python client retry policy and Idempotency-Key

Main plan: [plan.md](plan.md)

## Shared contracts

The product-owner **relies on** the architect's `_retry.py` and the retry behaviour of `send`, as in [plan.md](plan.md#shared-contracts). It documents them as built; it does not change the spec.

## Implementation Steps

### Step 1 — Update the as-built docs for retries

Run this after the architect's code lands, so the docs describe what was built.

- `docs/agents/clients/python.md`:
  - Update the **Status** paragraph: `send` now retries per the spec (`max_retries`, `retry_delay`, `retry_ambiguous` and `total_timeout` across attempts). Drop "one attempt" and "no retries until #350". Keep the not-yet-built list (#351–#353).
  - Add `_retry.py` to the Modules table.
  - Extend the `_client.py` row or the as-built details with the loop, the deadline rules (`remaining <= delay` stops a wait, `remaining <= 0` stops an attempt), the `possibly_sent` promotion and the last-attempt `__cause__`.
  - Record the deviations from a literal reading of Node: the exponent bound against `OverflowError`, and `UNKNOWN_INTEGRATION` in the never-retried set.
- `docs/agents/clients.md`: replace "library core (no retries yet)" in both rows with "library core with retries" (or equivalent).
- `docs/agents/specs.md`: adjust the python-client row's "Library core built" if its wording would now mislead. Keep it short.

## Files to Change

- `docs/agents/clients/python.md`: status, modules, as-built retry details.
- `docs/agents/clients.md`: the status in the index and the folder table.
- `docs/agents/specs.md`: the python-client row, only if needed.

## Notes

- Do not edit `docs/agents/specs/python-client/*`: the spec already describes the decided behaviour.
