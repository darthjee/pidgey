# Python Plan: Implement the Python client Django email backend

Issue: [351-implement-the-python-client-django-email-backend.md](../../issues/351-implement-the-python-client-django-email-backend.md)

## Overview
Build the optional Django email backend in `clients/python/` as [django.md](../../specs/python-client/django.md) decides, except the shared client cache and token hygiene (#363) and the "without Django" install check (#353).

## Context
- The library core (#349) and the retry policy (#350) are merged: `PidgeyClient(*, token, base_url, allow_insecure_http, max_retries, retry_delay, retry_ambiguous, timeout, total_timeout)`, `send(*, to, subject, text, html)`, `close()` (the client stays usable afterwards), and `PidgeyError` with `code`, `status_code` and `possibly_sent`. Invalid options raise `PidgeyError(code=CLIENT_CONFIGURATION)`.
- The CI matrix already runs `clients/scripts/python_checks.sh` on Python 3.11, 3.12 and 3.15. Nothing Django-related exists yet in `pyproject.toml`.
- Tests run against the real local `ScriptedServer` (`tests/support/server.py`) through the `server` fixture in `tests/unit/conftest.py`. It records every request (`server.requests`) and fails on any request beyond its script.
- The issue decides the stopgap: the backend builds its `PidgeyClient` in `__init__` through one options helper, `open()` returns `False`, `close()` does nothing, and `send_messages` closes the client's kept connections in a `finally`. #363 replaces the helper's body with the shared cache and removes that `finally`.

## Steps

- [01 — Extra, dev dependencies and lazy package](python/01-extra-and-lazy-package.md)
- [02 — Settings and the options helper](python/02-settings-and-options-helper.md)
- [03 — Message mapping and refusals](python/03-message-mapping.md)
- [04 — The backend: sending, fail_silently and logging](python/04-backend-sending.md)
- [05 — README and as-built docs](python/05-docs.md)

## CI Checks
- `clients/python`: `make clients-python-checks` (or `docker compose run --rm clients_python clients/scripts/python_checks.sh`) (CI job: `clients_python_checks`, Python 3.11 / 3.12 / 3.15). It covers the lock check, ruff, strict mypy, pytest and 100 % line and branch coverage. The 3.11 job runs Django 5.2 and the others the newest Django in the lock.

## Notes
- **Name shadowing:** the test folder `tests/unit/django/` must have an `__init__.py`, so it imports as `tests.unit.django` and never shadows the real `django` package. In the source, `pidgey_client/django/` uses absolute imports only (`import django`, `from django.core.mail...`).
- The lock must be regenerated in the container (`poetry lock`, see `docs/agents/clients/python.md > Commands`), because `poetry check --lock` fails on a stale lock.
- `django-stubs` without its mypy plugin: the tests have no settings module, only `settings.configure()`. Settings are read with `getattr(settings, name, default)`.
- Keep the options helper (step 02) a single function, `_client_for(overrides) -> PidgeyClient`. #363 swaps its body for the cache lookup and adds `@sensitive_variables()` on it. Do not add `@sensitive_variables` here.
- Do not touch `clients/scripts/python_smoke_test.sh` or the wheel/sdist file lists: they belong to #353.
