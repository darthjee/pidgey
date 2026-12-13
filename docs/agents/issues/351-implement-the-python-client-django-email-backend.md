# Issue: Implement the Python client Django email backend

## Description

Row 6 of the Python client breakdown (epic #271, decided in #285): the optional Django email backend.

- Owner: `python`.
- Depends on: #349 and #350.
- Specs: [django.md](docs/agents/specs/python-client/django.md) (all sections, except the client cache and token hygiene moved to #363), [testing.md > Django test setup](docs/agents/specs/python-client/testing.md#django-test-setup).

## Expected Behavior

- `pidgey_client.django.EmailBackend`, a `BaseEmailBackend` subclass, imported lazily: `pidgey_client/__init__.py` never imports it, and without Django the import raises `ImportError` with the install hint.
- `django` extra declaring `django>=5.2`, with no cap.
- Settings: flat `PIDGEY_*` with keyword overrides and no `token` keyword. `ImproperlyConfigured` is raised even with `fail_silently=True`.
- Message mapping (several recipients fanned out, `from_email` ignored, `reply_to`/headers/attachments refused), `UnsupportedMessageError`, a whole-batch check before any request, `send_messages` counting, `fail_silently` and logging, as django.md states.
- The client is built through one helper that resolves the options. It has no cache here: #363 turns it into the shared, LRU, fork-safe cache and adds token hygiene.
- Tests counted in the 100 % coverage.
- As-built docs updated in the same change set.

## Solution

### Scope

Split into two (decided in enhance-issue):

- **In scope:** the extra, lazy import, settings, message mapping, refusals, sending semantics and logging, with their django.md test cases.
- **Moved to #363:** the process-wide client cache (LRU of 8, HMAC-keyed, fork-safe), `@sensitive_variables` and the token/debug-report hygiene, with their tests (client sharing, eviction, fork, `SafeExceptionReporterFilter`).
- **Out of scope:** the "without Django" checks (no `django` in `sys.modules`, the `ImportError` hint from an install without the extra). They belong to the build smoke check, owned by #353.

### Client lifetime before #363

- The backend builds its `PidgeyClient` in `__init__`, through the options helper, so configuration errors raise `ImproperlyConfigured` at construction as django.md states. It passes the settings value straight to `PidgeyClient` and keeps no raw token.
- `open()` returns `False` and `close()` does nothing, which are already their final semantics.
- **Interim:** `send_messages` closes its client's kept connections in a `finally`, so a per-`send_mail` backend leaves no idle sockets behind. The client stays usable after `close()`, so `connection=` reuse still works. #363 removes this `finally` when the shared cache takes over.
- No release ships without #363.

### Testing strategy

- **Development dependencies:** `django` and `django-stubs` in the dev group, each split by Python version (`>=5.2,<6` below 3.12, `>=6` from 3.12), as [testing.md > Django per Python version](docs/agents/specs/python-client/testing.md#django-per-python-version) states. The CI matrix (3.11 / 3.12 / 3.15) already exists.
- **mypy:** `django-stubs` without its mypy plugin, since there is no settings module (`settings.configure()` only).
- **Setup:** `tests/unit/django/conftest.py` with `settings.configure()` plus `django.setup()` once per session, and `override_settings` per test pointing at the existing local test server (`tests/support/server.py`). The core unit tests never load that conftest.
- **Cases:** every django.md Testing case except those moved to #363: the mapping rows, address forms and refusals, the alternative with parameters, fan-out order and deduplication, the batch check before any request, the return count (full, partial, empty), `fail_silently` both ways with the log checked through `caplog` (no address), `ImproperlyConfigured` for missing or invalid settings, also with `fail_silently=True`, each setting and its keyword override, and `get_connection(token=...)` raising `TypeError`.
- **Lazy import, for the 100 % coverage:** a unit test hides Django (`sys.modules["django"] = None`, then re-imports `pidgey_client.django`) and checks the `ImportError` hint and its chaining. The real install without the extra stays in #353's smoke check.

### Edge cases

All are listed in [django.md > Sending > Edge cases](docs/agents/specs/python-client/django.md#sending) and the mapping table, and each one is a test case. None are added here.

### Backward compatibility

The extra is new and optional, with no change to the core library or the server. The README gets the "switching from `smtp.EmailBackend`" list from [django.md > Compatibility](docs/agents/specs/python-client/django.md#compatibility): `From:` comes from the server, display names are dropped, recipients become separate copies, attachments, `reply_to` and headers are refused, the exceptions are `PidgeyError`, and IDN domains are refused.

### Performance and security

- Logging is in scope here: logger `pidgey_client.django`, one `WARNING` per failed request with `code`, `status_code`, `possibly_sent`, and the message and recipient indexes. It never logs an address, the subject, the body or the token.
- `ImproperlyConfigured` and `UnsupportedMessageError` messages never include the token, the URL, an address or the content.
- The README states the fan-out cost: *n* recipients mean *n* sequential requests, each bounded by `PIDGEY_TOTAL_TIMEOUT`.
- Client reuse, the cache, `@sensitive_variables` and the debug-report checks are in #363.
