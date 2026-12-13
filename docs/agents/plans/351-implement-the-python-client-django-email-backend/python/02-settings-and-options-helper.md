# Settings and the options helper

Resolve the backend's options from `django.conf.settings` and the keyword overrides, and build the client through one helper.

- `src/pidgey_client/django/_settings.py`:
  - The table of flat settings and their library options: `PIDGEY_BASE_URL` → `base_url` (required), `PIDGEY_TOKEN` → `token` (required), `PIDGEY_TIMEOUT` → `timeout`, `PIDGEY_TOTAL_TIMEOUT` → `total_timeout`, `PIDGEY_MAX_RETRIES` → `max_retries`, `PIDGEY_RETRY_DELAY` → `retry_delay`, `PIDGEY_RETRY_AMBIGUOUS` → `retry_ambiguous`, `PIDGEY_ALLOW_INSECURE_HTTP` → `allow_insecure_http`. Settings are read when the backend is constructed. An absent setting falls back to the library default, by omitting the keyword, so the defaults live in one place.
  - Keyword overrides for every option except `token`. A keyword that is not `None` wins over the setting. `EmailBackend.__init__` has no `token` parameter and no `**kwargs`, so `get_connection(token=...)` is Python's own `TypeError`.
  - Django's `EMAIL_*` settings are never read.
  - `_client_for(overrides) -> PidgeyClient`, the single helper that reads `settings.PIDGEY_TOKEN`, resolves the options and builds the client:
    - A missing (absent, `None` or empty) `PIDGEY_BASE_URL` or `PIDGEY_TOKEN` raises `django.core.exceptions.ImproperlyConfigured` naming the setting.
    - A `PidgeyError` with `code == CLIENT_CONFIGURATION` from `PidgeyClient(...)` is re-raised as `ImproperlyConfigured`, chained (`from error`). Its message is generic plus the library message, and never includes the token or the URL (the library message already redacts the token, so check it carries no URL).
  - It keeps no raw token: it passes the value straight to `PidgeyClient`.
- These errors are raised whatever `fail_silently` is, since construction is not a send.
- Tests in `tests/unit/django/test_settings.py`, using `override_settings`, against the `server` fixture's `base_url` with `PIDGEY_ALLOW_INSECURE_HTTP=True`:
  - each setting reaches the client (observe it through behaviour: the URL hit, the retries done on a scripted 503, and the timeout; or through the client's attributes where behaviour is impractical);
  - each keyword override wins over its setting;
  - `ImproperlyConfigured` for a missing base URL, a missing token, and an invalid value (a bad URL, a wrong type), also with `fail_silently=True`, with the cause chained and no token or URL in the message;
  - `get_connection(token="...")` raises `TypeError`.

Relies on: [django.md > Settings](../../../specs/python-client/django.md#settings), [django.md > Security and performance](../../../specs/python-client/django.md#security-and-performance) (token source only).

## Files to Change
- `clients/python/src/pidgey_client/django/_settings.py` — new: the settings table, the override resolution, `_client_for`.
- `clients/python/tests/unit/django/__init__.py` — new, empty (see the plan's Notes on shadowing).
- `clients/python/tests/unit/django/conftest.py` — new: `settings.configure()` once per session (no apps, no database, `EMAIL_BACKEND = "pidgey_client.django.EmailBackend"`), then `django.setup()`, guarded so it runs once per process.
- `clients/python/tests/unit/django/test_settings.py` — new.
