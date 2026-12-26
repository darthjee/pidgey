# Django backend keyword
Add `integration: str | None = None` to `EmailBackend.__init__`. Raise `ImproperlyConfigured` for a value that is neither `None` nor a `str` (the message does not echo it), whatever `fail_silently` is. Keep it on the instance and pass it to every `self._client.send` call. Do not add it to `_SETTINGS` or to the client cache key, and read no setting for it. `_mapping.py` does not change. Update the class docstring.

Tests: the keyword reaches every request of a fan-out, through `get_connection(integration=...)` too; `None` sends no field; a `PIDGEY_INTEGRATION` setting is ignored; a non-`str` raises `ImproperlyConfigured`, also with `fail_silently=True`; backends with different selectors share one client; an `UNKNOWN_INTEGRATION` under `fail_silently=True` is logged without the slug; the `MAILERS` `OPTIONS` case (skipped below Django 6.1).

## Files to Change
- `clients/python/src/pidgey_client/django/_backend.py` — the keyword and its use
- `clients/python/tests/unit/django/test_backend.py` — the cases above
