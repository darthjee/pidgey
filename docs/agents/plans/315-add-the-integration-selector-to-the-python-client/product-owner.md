# Product Owner Plan: Add the integration selector to the Python client

Main plan: [plan.md](plan.md)

## Shared contracts

Document the contract in [plan.md](plan.md#shared-contracts) as `python` builds it.

## Implementation Steps

### Step 1 — As-built doc
In `docs/agents/clients/python.md`, replace the note saying `send` has no `integration` argument with the behaviour, add the backend keyword (no setting, not in the cache key) and the minimum server version, and update the integration-test seed description.

### Step 2 — Specs, if still present
Only if #286 has not folded them: in `docs/agents/specs/python-client/`, add `integration` to the `send` signature and deviations in `library.md`, to the backend keywords and message mapping in `django.md`, and `UNKNOWN_INTEGRATION` to the never-retried list in `errors-and-retry.md`.

## Files to Change
- `docs/agents/clients/python.md` — as-built behaviour
- `docs/agents/specs/python-client/library.md`, `django.md`, `errors-and-retry.md` — only if they still exist

## Notes
- The consumer guide (#361) does not exist yet; it covers the selector when written.
