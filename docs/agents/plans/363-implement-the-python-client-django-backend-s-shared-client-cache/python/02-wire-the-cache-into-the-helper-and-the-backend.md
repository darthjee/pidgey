# Wire the cache into the helper and the backend

- In `_settings._client_for`:
  - Decorate it with bare `@sensitive_variables()` (from `django.views.decorators.debug`).
  - After resolving `options` and checking `PIDGEY_BASE_URL` / `PIDGEY_TOKEN` as today, build the key: `tuple(options.get(option, _ABSENT) for option in _SETTINGS) + (token_digest(settings.PIDGEY_TOKEN),)`.
  - `client = _CACHE.get(key)`; on a hit return it. On a miss build `PidgeyClient(token=settings.PIDGEY_TOKEN, **options)` exactly as today (the `PidgeyError` → `ImproperlyConfigured` translation stays, and runs before any `add`, so a refused configuration never creates an entry), then `return _CACHE.add(key, client)`.
  - Keep the token unbound to any other name and out of every other frame.
- In `_backend.EmailBackend.send_messages`: remove the interim `try/finally` that calls `self._client.close()`, and its "Until the shared client of #363" comment.
- Keep `open()` returning `False` and `close()` doing nothing; update their docstrings if needed to say the client is shared.
- Check that `repr(backend)` (the default `object` repr) shows no option value; add nothing that stores the raw token on the backend.

## Files to Change

- `clients/python/src/pidgey_client/django/_settings.py` — `@sensitive_variables()`, key and digest, cache lookup and `add`.
- `clients/python/src/pidgey_client/django/_backend.py` — drop the interim `finally`; docstrings.
