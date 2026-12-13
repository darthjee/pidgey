"""Configures Django once per process, for the tests of the backend only."""

from collections.abc import Iterator

import django
import pytest
from django.conf import settings

from pidgey_client.django._cache import _CACHE, _State

# No apps and no database: each test sets its Pidgey settings with ``override_settings``.
if not settings.configured:
    # ``SECRET_KEY`` only because Django's report of the settings refuses to read an empty one.
    settings.configure(EMAIL_BACKEND="pidgey_client.django.EmailBackend", SECRET_KEY="example")
    django.setup()


@pytest.fixture(autouse=True)
def fresh_cache() -> Iterator[None]:
    """Each test starts with no shared client, and leaves no connection behind."""
    _CACHE._state = _State()
    yield
    for client in _CACHE._state.entries.values():
        client.close()
