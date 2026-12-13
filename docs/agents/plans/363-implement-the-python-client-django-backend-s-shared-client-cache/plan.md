# Plan: Implement the Python client Django backend's shared client cache

Issue: [363-implement-the-python-client-django-backend-s-shared-client-cache.md](../../issues/363-implement-the-python-client-django-backend-s-shared-client-cache.md)

## Overview

Replace #351's client per backend instance with a process-wide, fork-safe LRU cache of `PidgeyClient`s (8 entries), keyed by every resolved option and `HMAC-SHA-256(salt, token)`. Hide the token-reading helper from Django's debug reports with `@sensitive_variables()`, drop the interim `finally` that closed connections after each `send_messages`, and cover it all with tests. The as-built docs follow in the same PR.

## Agents involved

- [python](python.md)
- [product-owner](product-owner.md)

## Shared contracts

As-built facts `python` produces and `product-owner` documents in `docs/agents/clients/python.md`:

- Module `pidgey_client/django/_cache.py`: a module-level `_ClientCache` instance whose `_state` is a `_State(lock: threading.Lock, entries: OrderedDict[tuple, PidgeyClient], pid: int)`. API: `get(key) -> PidgeyClient | None` (moves a hit to the most recent end; an unhashable key is a miss), `add(key, client) -> PidgeyClient` (put-if-absent; returns the client kept; closes a redundant or evicted client after releasing the lock). Capacity: 8.
- Key: a tuple of the resolved option values in `_SETTINGS` order (an absent setting as a sentinel) plus the token digest `hmac.new(_SALT, token.encode(), "sha256").digest()`, with `_SALT = secrets.token_bytes(32)` at import.
- `_settings._client_for` is decorated with bare `@sensitive_variables()` and is the only place that reads `settings.PIDGEY_TOKEN`; on a miss it builds the client itself and calls `add`.
- `send_messages` no longer closes the client: connections are reused across `send_mail` calls (one TCP connection for two calls with the same settings).
- A refused configuration never creates an entry.

## Coordination (architect)

After both agents are done, `architect` updates the #363 status lines in `docs/agents/specs.md` (the python-client row) and `docs/agents/specs/python-client.md` (the opening paragraph) to say the shared client cache and token hygiene are built. The release-gate mentions in `docs/agents/specs/python-client/packaging.md` and `docs/agents/deployment/operations.md` stay unchanged (ticked by #355).
