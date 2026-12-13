# Extra, dev dependencies and lazy package

Declare the extra and the development dependencies, and create the `pidgey_client.django` package with its lazy-import guard.

- `pyproject.toml`:
  - `[project.optional-dependencies]` `django = ["django>=5.2"]`: a floor only, no cap. It is the only extra.
  - In the dev group, `django` and `django-stubs`, each with multiple constraints split on the Python version (`>=5.2,<6` below 3.12, `>=6` from 3.12), as [testing.md > Django per Python version](../../../specs/python-client/testing.md#django-per-python-version) shows. Pin them exactly (`==`) the way the other dev tools are pinned, one version per Python range.
  - Regenerate `poetry.lock` in the container.
- `src/pidgey_client/django/__init__.py`:
  - Before anything else, `try: import django` / `except ImportError as error: raise ImportError('pidgey_client.django needs Django: install "pidgey-client[django]"') from error`.
  - Then re-export `EmailBackend` and `UnsupportedMessageError`, filled in by later steps, with `__all__`.
- `src/pidgey_client/__init__.py` stays unchanged and must never import `pidgey_client.django`.
- Tests in `tests/unit/test_django_import.py` (outside `tests/unit/django/`, so they need no configured Django):
  - With `monkeypatch.setitem(sys.modules, "django", None)` and `pidgey_client.django` (and its submodules) removed from `sys.modules`, `importlib.import_module("pidgey_client.django")` raises `ImportError` whose message holds `install "pidgey-client[django]"` and whose `__cause__` is an `ImportError`. Restore `sys.modules` afterwards.
  - Importing `pidgey_client` alone does not add `pidgey_client.django` to `sys.modules` (checked in a subprocess with `sys.executable -c`, so earlier tests do not pollute it).

Relies on: [django.md > Packaging and versions](../../../specs/python-client/django.md#packaging-and-versions).

## Files to Change
- `clients/python/pyproject.toml` — the `django` extra and the split dev dependencies.
- `clients/python/poetry.lock` — regenerated.
- `clients/python/src/pidgey_client/django/__init__.py` — new: the import guard and re-exports.
- `clients/python/tests/unit/test_django_import.py` — new: the lazy-import tests.
