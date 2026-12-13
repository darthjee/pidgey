# Product Owner Plan: Implement the Python client Django backend's shared client cache

Main plan: [plan.md](plan.md)

## Shared contracts

Document, as built, what `python` produces: see [plan.md > Shared contracts](plan.md#shared-contracts). Check the final code before writing, and report a difference to `architect`.

## Implementation Steps

### Step 1 — Update the as-built Python client doc

In `docs/agents/clients/python.md`:

- Replace the "Client lifetime (until #363)" section with the as-built shared client: the process-wide LRU cache of 8 clients in `django/_cache.py`, its key (every resolved option plus the keyed token digest), put-if-absent with the build outside the lock, closing of evicted or redundant clients outside the lock, fork safety (state replaced in a new PID, inherited clients dropped without `close()`), a refused configuration never cached, connections reused across `send_mail` calls, `open()` returning `False` and `close()` doing nothing.
- Add the token hygiene: `_client_for` is the only reader of `settings.PIDGEY_TOKEN` and carries bare `@sensitive_variables()`; `PIDGEY_TOKEN` is cleansed by Django's filter; `repr(backend)` shows no option values.
- Note the deliberate non-normalization of equivalent options.
- Update the status lines at the top of the file (lines about #363 not being built yet), keeping the mention that #355 is the first release.

## Files to Change

- `docs/agents/clients/python.md` — the as-built shared client and token hygiene; status lines.

## Notes

- Do not edit `docs/agents/specs/python-client/django.md`: the spec already holds the decision.
